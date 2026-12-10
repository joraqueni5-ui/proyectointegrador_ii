<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/**
 * Sugerencia de tratamiento para la venta (alertas abiertas del productor), resumen de
 * cotizaciones y ticket promedio del mes. Todo de solo lectura y con permisos por rol.
 */
class VentasCotizacionesTest extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    private int $idProducto;
    private int $idEnfermedad;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEscenarioAgricola();

        $this->idProducto = DB::table('productos')->insertGetId([
            'codigo_producto' => 'FUN-01', 'nombre_producto' => 'Fungicida de prueba', 'categoria' => 'Agroquimico', 'unidad_medida' => 'L',
            'precio_unitario' => 85.5, 'stock_minimo' => 1, 'activo' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->idEnfermedad = DB::table('enfermedades')->insertGetId([
            'nombre_comun' => 'Tizón tardío', 'codigo_enfermedad' => 'TT-VTA', 'tipo' => 'Hongo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('enfermedad_producto_recomendados')->insert([
            'id_enfermedad' => $this->idEnfermedad, 'id_producto' => $this->idProducto, 'dosis_recomendada' => '2 L/ha',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function alerta(string $seguimiento): int
    {
        $diag = DB::table('diagnosticos_cnn')->insertGetId([
            'id_inspeccion' => $this->idInspeccion, 'id_enfermedad' => $this->idEnfermedad, 'ruta_fotografia' => 'x.jpg',
            'porcentaje_confianza' => 90, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('alertas')->insertGetId([
            'id_diagnostico' => $diag, 'nivel_riesgo' => 'Alto', 'titulo' => 'A', 'mensaje' => 'M', 'fecha_emision' => now()->toDateString(),
            'estado_seguimiento' => $seguimiento, 'puntaje_prioridad' => 70, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_sugerencia_con_alertas_abiertas_del_productor(): void
    {
        $abierta = $this->alerta('Nueva');
        $this->alerta('Resuelta');
        $this->alerta('Descartada');

        Sanctum::actingAs($this->usuarios['Comercial']);
        $r = $this->getJson('/api/ventas/sugerencias?id_productor='.$this->idProductor)->assertOk()->json();

        $this->assertCount(1, $r);
        $this->assertSame($abierta, $r[0]['id_alerta']);
        $this->assertSame('Tizón tardío', $r[0]['enfermedad']['nombre_comun']);
        $this->assertSame('Parcela de prueba', $r[0]['parcela']['nombre']);
        $this->assertSame($this->idProducto, $r[0]['productos'][0]['id']);
        $this->assertSame('2 L/ha', $r[0]['productos'][0]['dosis_recomendada']);
        $this->assertArrayNotHasKey('mensaje', $r[0]);
    }

    public function test_sugerencia_de_otro_productor_viene_vacia_y_valida_el_productor(): void
    {
        $this->alerta('Nueva');
        $otro = DB::table('productores')->insertGetId([
            'nombre_completo' => 'Otro Productor', 'carnet_identidad' => '9999999', 'id_comunidad' => $this->idComunidad, 'created_at' => now(), 'updated_at' => now(),
        ]);

        Sanctum::actingAs($this->usuarios['Comercial']);
        $this->getJson('/api/ventas/sugerencias?id_productor='.$otro)->assertOk()->assertExactJson([]);
        $this->getJson('/api/ventas/sugerencias')->assertStatus(422)->assertJsonValidationErrors('id_productor');
        $this->getJson('/api/ventas/sugerencias?id_productor=999999')->assertStatus(422);
    }

    public function test_sugerencia_y_resumen_respetan_permisos(): void
    {
        foreach (['Agricultor', 'Técnico'] as $rol) {
            Sanctum::actingAs($this->usuarios[$rol]);
            $this->getJson('/api/ventas/sugerencias?id_productor='.$this->idProductor)->assertForbidden();
            $this->getJson('/api/cotizaciones/resumen')->assertForbidden();
        }

        Sanctum::actingAs($this->usuarios['Administrador']);
        $this->getJson('/api/ventas/sugerencias?id_productor='.$this->idProductor)->assertOk();
    }

    public function test_resumen_de_cotizaciones(): void
    {
        $hoy = \App\Support\Fecha::ahora();
        $base = [
            'id_productor' => $this->idProductor, 'id_usuario' => $this->usuarios['Comercial']->id, 'fecha_emision' => $hoy->toDateString(),
            'subtotal' => 10, 'descuento' => 0, 'monto_total' => 10, 'metodo_pago' => 'Efectivo', 'created_at' => now(), 'updated_at' => now(),
        ];
        $n = 0;
        $crear = function (array $cambios) use ($base, &$n) {
            $n++;
            DB::table('cotizaciones')->insert($cambios + ['nro_cotizacion' => "COT-T{$n}"] + $base);
        };

        $crear(['estado' => 'Pendiente', 'fecha_vencimiento' => $hoy->copy()->addDays(3)->toDateString()]);   // por aprobar y por vencer
        $crear(['estado' => 'Pendiente', 'fecha_vencimiento' => $hoy->copy()->addDays(20)->toDateString()]);  // por aprobar
        $crear(['estado' => 'Aprobada', 'fecha_vencimiento' => $hoy->copy()->subDay()->toDateString()]);       // vencida
        $crear(['estado' => 'Convertida', 'convertida_at' => $hoy->copy()->startOfMonth()->addHour()]);
        $crear(['estado' => 'Rechazada']);

        Sanctum::actingAs($this->usuarios['Comercial']);
        $r = $this->getJson('/api/cotizaciones/resumen')->assertOk()->json();

        $this->assertSame(2, $r['por_aprobar']);
        $this->assertSame(1, $r['por_vencer']);
        $this->assertSame(1, $r['vencidas']);
        $this->assertSame(1, $r['convertidas']);
        $this->assertSame(1, $r['convertidas_mes']);
        $this->assertSame(15, $r['dias_validez']);
    }

    public function test_ticket_promedio_del_mes_sin_anuladas(): void
    {
        $base = [
            'id_productor' => $this->idProductor, 'id_usuario' => $this->usuarios['Comercial']->id, 'tipo' => 'Venta',
            'fecha_emision' => \App\Support\Fecha::hoy(), 'subtotal' => 0, 'descuento' => 0, 'metodo_pago' => 'Efectivo',
            'created_at' => now(), 'updated_at' => now(),
        ];
        DB::table('facturas')->insert(['nro_factura' => 'T-1', 'monto_total' => 100, 'estado' => 'Pagada'] + $base);
        DB::table('facturas')->insert(['nro_factura' => 'T-2', 'monto_total' => 50, 'estado' => 'Pendiente'] + $base);
        DB::table('facturas')->insert(['nro_factura' => 'T-3', 'monto_total' => 999, 'estado' => 'Anulada'] + $base);

        Sanctum::actingAs($this->usuarios['Comercial']);
        $r = $this->getJson('/api/ventas/dashboard')->assertOk()->json();

        $this->assertEquals(150, $r['ventas_mes']);
        $this->assertSame(2, $r['facturas_emitidas']);
        $this->assertEquals(75, $r['ticket_promedio']);
    }
}
