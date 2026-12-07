<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/**
 * Cultivos (B3): el listado trae superficie, comunidad y producción por cultivo sin consultas por
 * fila, y el catálogo de etapas trae los días desde la siembra para la barra de etapas.
 */
class CultivosListadoTest extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    private int $conteo = 0;

    private bool $contando = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearEscenarioAgricola();
        Sanctum::actingAs($this->usuarios['Administrador']);

        DB::listen(function () {
            if ($this->contando) {
                $this->conteo++;
            }
        });
    }

    private function cultivoCosechado(string $codigo, array $toneladas): int
    {
        $parcela = DB::table('parcelas')->insertGetId([
            'id_productor' => $this->idProductor, 'codigo_parcela' => $codigo, 'nombre_referencial' => "Lote {$codigo}",
            'latitud' => -16.3, 'longitud' => -68.5, 'superficie_ha' => 0.75, 'sistema_riego' => 'Secano', 'estado' => 'Activa',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $cultivo = DB::table('cultivo_variedades')->insertGetId([
            'id_parcela' => $parcela, 'variedad_papa' => 'Desiree', 'fecha_siembra' => now()->subDays(200)->toDateString(),
            'estado' => 'Cosechado', 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($toneladas as $i => $t) {
            DB::table('cosechas')->insert([
                'id_parcela' => $parcela, 'id_cultivo' => $cultivo, 'id_usuario' => $this->usuarios['Administrador']->id,
                'fecha_cosecha' => now()->subDays(30 - $i)->toDateString(), 'cantidad_toneladas' => $t, 'rendimiento_t_ha' => $t / 0.75,
                'calidad' => 'Primera', 'destino' => 'Venta', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $cultivo;
    }

    private function listar(): array
    {
        $this->conteo = 0;
        $this->contando = true;
        $filas = $this->getJson('/api/cultivo-variedades?todos=1')->assertOk()->json();
        $this->contando = false;

        return $filas;
    }

    public function test_trae_superficie_comunidad_y_produccion_por_cultivo(): void
    {
        $cosechado = $this->cultivoCosechado('COS-01', [1.5, 2.25]);

        $filas = collect($this->listar())->keyBy('id');

        $activo = $filas[$this->idCultivo];
        $this->assertEquals(1.5, $activo['parcela']['superficie_ha']);
        $this->assertSame('Comunidad de prueba', $activo['parcela']['productor']['comunidad']['nombre_comunidad']);
        $this->assertSame(0, $activo['cosechas_count']);
        $this->assertNull($activo['produccion_toneladas']);

        $fila = $filas[$cosechado];
        $this->assertSame(2, $fila['cosechas_count']);
        $this->assertEquals(3.75, $fila['produccion_toneladas']);
        $this->assertSame(now()->subDays(29)->toDateString(), substr($fila['ultima_cosecha'], 0, 10));
    }

    public function test_una_cosecha_en_la_papelera_no_cuenta(): void
    {
        $cultivo = $this->cultivoCosechado('COS-02', [1.0, 2.0]);
        DB::table('cosechas')->where('id_cultivo', $cultivo)->orderBy('id')->limit(1)->update(['deleted_at' => now()]);

        $fila = collect($this->listar())->firstWhere('id', $cultivo);

        $this->assertSame(1, $fila['cosechas_count']);
        $this->assertEquals(2.0, $fila['produccion_toneladas']);
    }

    public function test_hace_las_mismas_consultas_con_pocos_o_muchos_cultivos(): void
    {
        // Con etapa en ambos casos: sin ninguna etapa Laravel omite esa consulta y el conteo no sería comparable.
        $etapa = DB::table('etapas_fenologicas')->orderBy('orden')->value('id');
        DB::table('cultivo_variedades')->update(['id_etapa_fenologica' => $etapa]);

        $this->listar(); // la primera petición además carga el rol del usuario
        $this->listar();
        $pocos = $this->conteo;

        foreach (range(1, 6) as $n) {
            $this->cultivoCosechado("MUCHOS-{$n}", [1.0]);
        }

        DB::table('cultivo_variedades')->update(['id_etapa_fenologica' => $etapa]);

        $this->listar();

        $this->assertSame($pocos, $this->conteo);
    }

    public function test_las_etapas_traen_los_dias_desde_la_siembra_en_orden(): void
    {
        $etapas = $this->getJson('/api/etapas-fenologicas')->assertOk()->json();

        $this->assertNotEmpty($etapas);
        $this->assertArrayHasKey('dias_desde_siembra_min', $etapas[0]);
        $this->assertArrayHasKey('dias_desde_siembra_max', $etapas[0]);
        $this->assertSame(collect($etapas)->pluck('orden')->sort()->values()->all(), collect($etapas)->pluck('orden')->all());
    }

    public function test_sin_permiso_de_parcelas_no_se_listan(): void
    {
        Sanctum::actingAs($this->usuarios['Comercial']);

        $this->getJson('/api/cultivo-variedades?todos=1')->assertForbidden();
    }
}
