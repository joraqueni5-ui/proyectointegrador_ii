<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/** Enfermedades (B5): el listado trae los productos recomendados activos con consultas fijas. */
class EnfermedadesListadoTest extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    private int $conteo = 0;

    private bool $contando = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearEscenarioAgricola();
        Sanctum::actingAs($this->usuarios['Agrónomo']);
        DB::listen(function () {
            if ($this->contando) {
                $this->conteo++;
            }
        });
    }

    private function producto(string $codigo): int
    {
        return DB::table('productos')->insertGetId([
            'codigo_producto' => $codigo, 'nombre_producto' => "Fungicida {$codigo}", 'categoria' => 'Agroquimico', 'unidad_medida' => 'L', 'precio_unitario' => 10, 'stock_minimo' => 0,
            'activo' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function recomendar(string $codigoEnfermedad, int $idProducto, bool $activo = true): void
    {
        DB::table('enfermedad_producto_recomendados')->insert([
            'id_enfermedad' => DB::table('enfermedades')->where('codigo_enfermedad', $codigoEnfermedad)->value('id'), 'id_producto' => $idProducto,
            'tipo_recomendacion' => 'Control', 'prioridad' => 'Alta', 'activo' => $activo, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function listar(): array
    {
        $this->conteo = 0;
        $this->contando = true;
        $r = $this->getJson('/api/enfermedades')->assertOk()->json();
        $this->contando = false;

        return $r;
    }

    public function test_trae_solo_los_productos_activos_de_cada_enfermedad(): void
    {
        $a = $this->producto('P-1');
        $b = $this->producto('P-2');
        $this->recomendar('CNN-TT', $a);
        $this->recomendar('CNN-TT', $b, false);

        $tt = collect($this->listar())->firstWhere('codigo_enfermedad', 'CNN-TT');

        $this->assertSame(['Fungicida P-1'], array_column($tt['productos_recomendados'], 'nombre_producto'));
    }

    public function test_hace_las_mismas_consultas_con_pocos_o_muchos_productos(): void
    {
        $this->recomendar('CNN-TT', $this->producto('P-1'));
        $this->listar();
        $this->listar();
        $pocas = $this->conteo;

        foreach (range(2, 7) as $n) {
            $this->recomendar($n % 2 ? 'CNN-TT' : 'CNN-TTP', $this->producto("P-{$n}"));
        }

        $this->listar();
        $this->assertSame($pocas, $this->conteo);
    }

    public function test_productos_disponibles_para_vincular_sin_permiso_de_inventario(): void
    {
        $a = $this->producto('P-1');
        $b = $this->producto('P-2');
        $inactivo = $this->producto('P-3');
        DB::table('productos')->where('id', $inactivo)->update(['activo' => false]);
        $this->recomendar('CNN-TT', $a);
        $tt = DB::table('enfermedades')->where('codigo_enfermedad', 'CNN-TT')->value('id');

        // El Agrónomo gestiona enfermedades pero no ve el inventario.
        $this->getJson('/api/inventario/productos')->assertForbidden();

        $ids = array_column($this->getJson("/api/enfermedades/{$tt}/productos-recomendados/disponibles")->assertOk()->json(), 'id');
        $this->assertContains($b, $ids);
        $this->assertNotContains($a, $ids);        // ya vinculado
        $this->assertNotContains($inactivo, $ids); // inactivo

        Sanctum::actingAs($this->usuarios['Técnico']);
        $this->getJson("/api/enfermedades/{$tt}/productos-recomendados/disponibles")->assertForbidden();
    }
}
