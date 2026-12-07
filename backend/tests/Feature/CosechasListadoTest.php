<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/**
 * Cosechas (B3): el listado trae la comunidad sin consultas por fila; editar aplica los mismos
 * límites que crear (10.000 t, 3 decimales) y precio/ingreso no pueden pasar el tamaño de su columna.
 */
class CosechasListadoTest extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    private int $conteo = 0;

    private bool $contando = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearEscenarioAgricola();
        Sanctum::actingAs($this->usuarios['Técnico']);

        DB::listen(function () {
            if ($this->contando) {
                $this->conteo++;
            }
        });
    }

    private function datos(array $cambios = []): array
    {
        return array_merge([
            'id_parcela' => $this->idParcela, 'id_cultivo' => $this->idCultivo, 'fecha_cosecha' => now()->toDateString(),
            'cantidad_toneladas' => 12.5, 'calidad' => 'Primera', 'destino' => 'Venta', 'precio_unitario_bs' => 120,
        ], $cambios);
    }

    private function cosecha(string $codigo): void
    {
        $parcela = DB::table('parcelas')->insertGetId([
            'id_productor' => $this->idProductor, 'codigo_parcela' => $codigo, 'nombre_referencial' => "Lote {$codigo}",
            'latitud' => -16.3, 'longitud' => -68.5, 'superficie_ha' => 1, 'sistema_riego' => 'Secano', 'estado' => 'Activa',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $cultivo = DB::table('cultivo_variedades')->insertGetId([
            'id_parcela' => $parcela, 'variedad_papa' => 'Waycha', 'fecha_siembra' => now()->subDays(150)->toDateString(),
            'estado' => 'Cosechado', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('cosechas')->insert([
            'id_parcela' => $parcela, 'id_cultivo' => $cultivo, 'id_usuario' => $this->usuarios['Técnico']->id,
            'fecha_cosecha' => now()->subDays(5)->toDateString(), 'cantidad_toneladas' => 3, 'rendimiento_t_ha' => 3,
            'calidad' => 'Segunda', 'destino' => 'Semilla', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function listar(): array
    {
        $this->conteo = 0;
        $this->contando = true;
        $filas = $this->getJson('/api/cosechas?todos=1')->assertOk()->json();
        $this->contando = false;

        return $filas;
    }

    public function test_el_listado_trae_la_comunidad_con_consultas_fijas(): void
    {
        $this->cosecha('C-01');
        $this->listar(); // la primera petición además carga el rol del usuario
        $filas = $this->listar();
        $pocas = $this->conteo;

        $this->assertSame('Comunidad de prueba', $filas[0]['parcela']['productor']['comunidad']['nombre_comunidad']);

        foreach (range(2, 7) as $n) {
            $this->cosecha("C-0{$n}");
        }

        $this->assertCount(7, $this->listar());
        $this->assertSame($pocas, $this->conteo);
    }

    public function test_crear_calcula_rendimiento_e_ingreso_y_cierra_el_cultivo(): void
    {
        $r = $this->postJson('/api/cosechas', $this->datos())->assertCreated()->json();

        $this->assertEquals(8.333, $r['rendimiento_t_ha']); // 12,5 t / 1,5 ha
        $this->assertEquals(15000, $r['ingreso_estimado_bs']); // 125 qq × Bs 120
        $this->assertSame('Cosechado', DB::table('cultivo_variedades')->where('id', $this->idCultivo)->value('estado'));
    }

    public function test_editar_aplica_los_mismos_limites_de_cantidad_que_crear(): void
    {
        $id = $this->postJson('/api/cosechas', $this->datos())->assertCreated()->json('id');

        $this->putJson("/api/cosechas/{$id}", ['cantidad_toneladas' => 10000.5])
            ->assertUnprocessable()
            ->assertJsonPath('errors.cantidad_toneladas.0', 'La cantidad cosechada no puede superar las 10.000 toneladas.');

        $this->putJson("/api/cosechas/{$id}", ['cantidad_toneladas' => 1.2345])
            ->assertUnprocessable()
            ->assertJsonPath('errors.cantidad_toneladas.0', 'La cantidad cosechada admite como máximo 3 decimales.');

        $this->putJson("/api/cosechas/{$id}", ['cantidad_toneladas' => 9.875])->assertOk();
    }

    public function test_precio_e_ingreso_no_superan_el_tamano_de_su_columna(): void
    {
        $this->postJson('/api/cosechas', $this->datos(['precio_unitario_bs' => 1000000]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.precio_unitario_bs.0', 'El precio unitario no puede superar Bs 999.999,99 por quintal.');

        $this->postJson('/api/cosechas', $this->datos(['precio_unitario_bs' => 12.345]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.precio_unitario_bs.0', 'El precio unitario admite como máximo 2 decimales.');

        $this->postJson('/api/cosechas', $this->datos(['ingreso_estimado_bs' => 100000000]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.ingreso_estimado_bs.0', 'El ingreso estimado no puede superar Bs 99.999.999,99.');

        // 9.000 t × 10 qq × Bs 2.000 = Bs 180.000.000 calculados por el servidor: no cabe.
        $this->postJson('/api/cosechas', $this->datos(['cantidad_toneladas' => 9000, 'precio_unitario_bs' => 2000]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('precio_unitario_bs');
    }

    public function test_sin_permiso_de_cosechas_no_se_listan(): void
    {
        Sanctum::actingAs($this->usuarios['Comercial']);

        $this->getJson('/api/cosechas?todos=1')->assertForbidden();
        $this->getJson('/api/cosechas/papelera?todos=1')->assertForbidden();
    }
}
