<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/**
 * Historial fitosanitario (B3): GET /api/historial-fitosanitario por parcela, productor o comunidad,
 * con rango de fechas, época y tipos; consultas fijas y permisos.
 */
class HistorialAgregadoTest extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    private int $conteo = 0;

    private bool $contando = false;

    private int $otraParcela;

    private int $parcelaAjena;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearEscenarioAgricola();
        Sanctum::actingAs($this->usuarios['Técnico']);

        // Segunda parcela del mismo productor y una de otro productor en otra comunidad.
        $this->otraParcela = $this->parcela('TEST-02', $this->idProductor);
        $otraComunidad = DB::table('comunidades')->insertGetId([
            'nombre_comunidad' => 'Otra comunidad', 'municipio' => 'Achacachi', 'departamento' => 'La Paz', 'activo' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $otroProductor = DB::table('productores')->insertGetId([
            'id_comunidad' => $otraComunidad, 'nombre_completo' => 'Rosa Apaza', 'nombres' => 'Rosa', 'apellido_paterno' => 'Apaza',
            'carnet_identidad' => '7654321', 'ci_extension' => 'LP', 'activo' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->parcelaAjena = $this->parcela('AJENA-01', $otroProductor);

        DB::listen(function () {
            if ($this->contando) {
                $this->conteo++;
            }
        });
    }

    private function parcela(string $codigo, int $idProductor): int
    {
        return DB::table('parcelas')->insertGetId([
            'id_productor' => $idProductor, 'codigo_parcela' => $codigo, 'nombre_referencial' => "Lote {$codigo}",
            'latitud' => -16.3, 'longitud' => -68.5, 'superficie_ha' => 1, 'sistema_riego' => 'Secano', 'estado' => 'Activa',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function visita(int $idParcela, string $fecha): int
    {
        return DB::table('inspecciones')->insertGetId([
            'id_usuario' => $this->usuarios['Técnico']->id, 'id_parcela' => $idParcela, 'fecha_visita' => $fecha, 'hora_visita' => '10:00:00',
            'estado' => 'Completada', 'tipo_inspeccion' => 'Cultivo', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function diagnosticoConAlerta(int $idInspeccion, string $fecha): void
    {
        $d = DB::table('diagnosticos_cnn')->insertGetId([
            'id_inspeccion' => $idInspeccion, 'id_enfermedad' => DB::table('enfermedades')->where('codigo_enfermedad', 'CNN-TT')->value('id'),
            'ruta_fotografia' => 'x.jpg', 'porcentaje_confianza' => 91, 'estado_validacion' => 'Confirmado', 'recomendacion' => 'Aplicar fungicida sistémico.',
            'created_at' => $fecha.' 10:00:00', 'updated_at' => now(),
        ]);
        DB::table('alertas')->insert([
            'id_diagnostico' => $d, 'nivel_riesgo' => 'Alto', 'titulo' => 'Tizón', 'mensaje' => 'M', 'fecha_emision' => $fecha,
            'estado' => 'Activa', 'puntaje_prioridad' => 80, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function historial(string $query): array
    {
        return $this->getJson('/api/historial-fitosanitario?'.$query)->assertOk()->json();
    }

    public function test_por_parcela_solo_trae_esa_parcela_con_sus_datos(): void
    {
        $this->diagnosticoConAlerta($this->visita($this->idParcela, '2026-03-10'), '2026-03-10');
        $this->visita($this->otraParcela, '2026-03-12');

        $r = $this->historial("id_parcela={$this->idParcela}");

        $this->assertSame([$this->idParcela], array_values(array_unique(array_column($r['eventos'], 'id_parcela'))));
        $this->assertCount(1, $r['parcelas']);
        $this->assertSame('Parcela de prueba', $r['parcelas'][0]['nombre_visible']);

        $diag = collect($r['eventos'])->firstWhere('tipo', 'diagnostico');
        $this->assertSame('Aplicar fungicida sistémico.', $diag['recomendacion']);
        $this->assertNotEmpty($diag['enfermedad']);
        $this->assertSame('Alto', collect($r['eventos'])->firstWhere('tipo', 'alerta')['nivel_riesgo']);
        $this->assertFalse($r['truncado']);
    }

    public function test_por_productor_y_por_comunidad_agrupan_sus_parcelas(): void
    {
        $this->visita($this->idParcela, '2026-03-10');
        $this->visita($this->otraParcela, '2026-03-12');
        $this->visita($this->parcelaAjena, '2026-03-14');

        $porProductor = $this->historial("id_productor={$this->idProductor}&tipos[]=inspeccion&hasta=2026-09-30");
        $this->assertEqualsCanonicalizing([$this->idParcela, $this->otraParcela], array_unique(array_column($porProductor['eventos'], 'id_parcela')));
        $this->assertCount(2, $porProductor['parcelas']);

        $porComunidad = $this->historial("id_comunidad={$this->idComunidad}&tipos[]=inspeccion&hasta=2026-09-30");
        $this->assertNotContains($this->parcelaAjena, array_column($porComunidad['eventos'], 'id_parcela'));
        $this->assertCount(2, $porComunidad['eventos']);
    }

    public function test_rango_de_fechas_y_epoca(): void
    {
        $this->visita($this->idParcela, '2026-03-10'); // primera época
        $this->visita($this->idParcela, '2026-08-20'); // segunda época
        $this->visita($this->idParcela, '2025-11-05');

        $q = "id_parcela={$this->idParcela}&tipos[]=inspeccion&hasta=2026-09-30"; // sin la visita del escenario (hoy)

        $this->assertSame(['2026-03-10'], array_column($this->historial("{$q}&epoca=primera&desde=2026-01-01")['eventos'], 'fecha'));
        $this->assertSame(['2026-08-20', '2025-11-05'], array_column($this->historial("{$q}&epoca=segunda")['eventos'], 'fecha'));
        // campaña 2025–2026 (1-jul-2025 a 30-jun-2026)
        $this->assertSame(['2026-03-10', '2025-11-05'], array_column($this->historial("id_parcela={$this->idParcela}&tipos[]=inspeccion&desde=2025-07-01&hasta=2026-06-30")['eventos'], 'fecha'));
    }

    public function test_validaciones_con_mensajes_claros(): void
    {
        $this->getJson('/api/historial-fitosanitario')->assertUnprocessable()
            ->assertJsonPath('errors.id_parcela.0', 'Elige una parcela, un productor o una comunidad.');
        $this->getJson("/api/historial-fitosanitario?id_parcela={$this->idParcela}&id_productor={$this->idProductor}")->assertUnprocessable()
            ->assertJsonPath('errors.id_parcela.0', 'Elige solo una parcela, un productor o una comunidad.');
        $this->getJson("/api/historial-fitosanitario?id_parcela={$this->idParcela}&desde=2026-05-01&hasta=2026-01-01")->assertUnprocessable()
            ->assertJsonPath('errors.hasta.0', 'La fecha final no puede ser anterior a la inicial.');
        $this->getJson("/api/historial-fitosanitario?id_parcela={$this->idParcela}&desde=2020-01-01&hasta=2026-01-01")->assertUnprocessable()
            ->assertJsonPath('errors.hasta.0', 'El rango de fechas no puede superar 3 años.');
        $this->getJson("/api/historial-fitosanitario?id_parcela={$this->idParcela}&epoca=tercera")->assertUnprocessable()->assertJsonValidationErrors('epoca');
        $this->getJson("/api/historial-fitosanitario?id_parcela={$this->idParcela}&tipos[]=otro")->assertUnprocessable()->assertJsonValidationErrors('tipos.0');
        $this->getJson('/api/historial-fitosanitario?id_productor=999999')->assertUnprocessable()
            ->assertJsonPath('errors.id_productor.0', 'El productor elegido no existe.');
    }

    public function test_hace_las_mismas_consultas_con_pocos_o_muchos_eventos(): void
    {
        $ruta = "/api/historial-fitosanitario?id_comunidad={$this->idComunidad}";
        $this->diagnosticoConAlerta($this->visita($this->idParcela, '2026-03-10'), '2026-03-10');
        DB::table('cosechas')->insert([
            'id_parcela' => $this->idParcela, 'id_cultivo' => $this->idCultivo, 'id_usuario' => $this->usuarios['Técnico']->id, 'fecha_cosecha' => '2026-04-01',
            'cantidad_toneladas' => 2, 'calidad' => 'Primera', 'destino' => 'Venta', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->getJson($ruta);
        $this->conteo = 0;
        $this->contando = true;
        $this->getJson($ruta)->assertOk();
        $pocas = $this->conteo;

        for ($i = 1; $i <= 8; $i++) {
            $this->diagnosticoConAlerta($this->visita($i % 2 ? $this->idParcela : $this->otraParcela, "2026-02-0{$i}"), "2026-02-0{$i}");
        }

        $this->conteo = 0;
        $this->getJson($ruta)->assertOk();
        $this->contando = false;

        $this->assertSame($pocas, $this->conteo);
    }

    public function test_permisos(): void
    {
        Sanctum::actingAs($this->usuarios['Comercial']);
        $this->getJson("/api/historial-fitosanitario?id_parcela={$this->idParcela}")->assertForbidden();

        Sanctum::actingAs($this->usuarios['Agricultor']); // tiene ver_diagnosticos y ver_alertas
        $this->getJson("/api/historial-fitosanitario?id_parcela={$this->idParcela}")->assertOk();
    }
}
