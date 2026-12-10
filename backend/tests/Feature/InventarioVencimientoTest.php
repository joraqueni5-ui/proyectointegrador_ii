<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/** Vencimiento más próximo por almacén, ajuste por vencimiento y resumen de stock. */
class InventarioVencimientoTest extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    private int $idProducto;
    private int $idAlmacen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEscenarioAgricola();
        Sanctum::actingAs($this->usuarios['Administrador']);

        $this->idProducto = DB::table('productos')->insertGetId([
            'codigo_producto' => 'FUN-001', 'nombre_producto' => 'Mancozeb', 'categoria' => 'Agroquimico', 'unidad_medida' => 'kg',
            'precio_unitario' => 50, 'stock_minimo' => 20, 'activo' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->idAlmacen = DB::table('almacenes')->insertGetId([
            'nombre_almacen' => 'Central', 'estado' => 'Activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function mov(array $datos)
    {
        return $this->postJson('/api/inventario/movimientos', $datos + [
            'id_producto' => $this->idProducto, 'id_almacen' => $this->idAlmacen, 'tipo' => 'Entrada', 'cantidad' => 10, 'motivo' => 'Compra',
        ]);
    }

    private function vence(): ?string
    {
        return DB::table('inventarios')->where('id_producto', $this->idProducto)->value('fecha_vencimiento');
    }

    private function dia(int $dias): string
    {
        return now('America/La_Paz')->addDays($dias)->toDateString();
    }

    public function test_la_entrada_guarda_el_vencimiento_mas_proximo(): void
    {
        $this->mov(['fecha_vencimiento' => $this->dia(90)])->assertCreated();
        $this->assertSame($this->dia(90), $this->vence());

        $this->mov(['fecha_vencimiento' => $this->dia(200)])->assertCreated(); // más lejana: no cambia
        $this->assertSame($this->dia(90), $this->vence());

        $this->mov(['fecha_vencimiento' => $this->dia(30)])->assertCreated(); // anterior: se actualiza
        $this->assertSame($this->dia(30), $this->vence());

        $this->mov([])->assertCreated(); // sin fecha: se conserva
        $this->assertSame($this->dia(30), $this->vence());
    }

    public function test_validaciones_de_la_fecha_de_vencimiento(): void
    {
        $this->mov(['fecha_vencimiento' => $this->dia(-1)])->assertStatus(422)->assertJsonValidationErrors('fecha_vencimiento');
        $this->mov(['fecha_vencimiento' => '31/12/2027'])->assertStatus(422)->assertJsonValidationErrors('fecha_vencimiento');
        $this->mov(['fecha_vencimiento' => $this->dia(0)])->assertCreated(); // vence hoy: válido

        $this->mov(['tipo' => 'Salida', 'motivo' => 'Venta', 'cantidad' => 1, 'fecha_vencimiento' => $this->dia(10)])
            ->assertStatus(422)->assertJsonValidationErrors('fecha_vencimiento');
        $this->mov(['por_vencimiento' => true])->assertStatus(422)->assertJsonValidationErrors('por_vencimiento');
        $this->mov(['tipo' => 'Salida', 'motivo' => 'Venta', 'cantidad' => 1, 'por_vencimiento' => true])
            ->assertStatus(422)->assertJsonValidationErrors('por_vencimiento');
    }

    public function test_ajuste_por_vencimiento_pide_la_fecha_del_siguiente_lote(): void
    {
        $this->mov(['cantidad' => 30, 'fecha_vencimiento' => $this->dia(5)])->assertCreated();
        $ajuste = ['tipo' => 'Salida', 'motivo' => 'Ajuste_salida', 'cantidad' => 10, 'por_vencimiento' => true];

        $r = $this->mov($ajuste)->assertStatus(422)->assertJsonValidationErrors('fecha_vencimiento_siguiente');
        $this->assertStringContainsString('Quedan 20', $r->json('errors.fecha_vencimiento_siguiente.0'));
        $this->assertSame(30.0, (float) DB::table('inventarios')->where('id_producto', $this->idProducto)->value('stock_actual')); // no se guardó a medias

        $this->mov($ajuste + ['fecha_vencimiento_siguiente' => $this->dia(0)])->assertStatus(422); // debe ser después de hoy
        $this->mov($ajuste + ['fecha_vencimiento_siguiente' => $this->dia(120)])->assertCreated();
        $this->assertSame($this->dia(120), $this->vence());
        $this->assertStringStartsWith('Ajuste por vencimiento.', DB::table('movimientos')->orderByDesc('id')->value('observaciones'));

        $this->mov(['cantidad' => 20] + $ajuste)->assertCreated(); // se retira todo: sin fecha
        $this->assertNull($this->vence());
    }

    public function test_resumen_de_stock_con_indicadores_y_permisos(): void
    {
        $this->mov(['cantidad' => 10, 'fecha_vencimiento' => $this->dia(20)])->assertCreated(); // bajo el mínimo (20) y por vencer

        $enfermedad = DB::table('enfermedades')->insertGetId(['nombre_comun' => 'Tizón Tardío (prueba)', 'codigo_enfermedad' => 'TT-INV', 'tipo' => 'Hongo', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('enfermedad_producto_recomendados')->insert(['id_enfermedad' => $enfermedad, 'id_producto' => $this->idProducto, 'created_at' => now(), 'updated_at' => now()]);
        $diag = DB::table('diagnosticos_cnn')->insertGetId(['id_inspeccion' => $this->idInspeccion, 'id_enfermedad' => $enfermedad, 'ruta_fotografia' => 'x.jpg', 'porcentaje_confianza' => 90, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('alertas')->insert(['id_diagnostico' => $diag, 'nivel_riesgo' => 'Alto', 'titulo' => 'A', 'mensaje' => 'M', 'fecha_emision' => now()->toDateString(), 'estado_seguimiento' => 'Nueva', 'created_at' => now(), 'updated_at' => now()]);

        Sanctum::actingAs($this->usuarios['Comercial']);
        $r = $this->getJson('/api/inventario/resumen')->assertOk()->json();

        $this->assertSame(1, $r['kpis']['bajo_minimo']['total']);
        $this->assertSame(['Mancozeb'], $r['kpis']['bajo_minimo']['productos']);
        $this->assertSame(1, $r['kpis']['por_vencer']['total']);
        $this->assertSame(1, $r['kpis']['recomendados']['total']);
        $this->assertSame(['Tizón Tardío (prueba)'], $r['kpis']['recomendados']['productos'][0]['enfermedades']);
        $this->assertSame('por_vencer', $r['filas'][0]['vencimiento']);
        $this->assertSame($this->dia(20), $r['filas'][0]['fecha_vencimiento']);

        Sanctum::actingAs($this->usuarios['Agricultor']);
        $this->getJson('/api/inventario/resumen')->assertForbidden();
    }

    public function test_alertas_de_stock_incluyen_lotes_vencidos(): void
    {
        $this->mov(['cantidad' => 500])->assertCreated(); // muy por encima del mínimo
        DB::table('inventarios')->update(['fecha_vencimiento' => $this->dia(-3)]);

        $alertas = $this->getJson('/api/inventario/alertas')->assertOk()->json();
        $fila = collect($alertas)->firstWhere('producto.id', $this->idProducto);
        $this->assertSame('vencido', $fila['vencimiento']);
    }
}
