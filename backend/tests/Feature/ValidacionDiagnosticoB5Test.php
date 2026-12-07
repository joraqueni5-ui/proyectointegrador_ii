<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/**
 * B5 Validación: vista previa de la alerta (no guarda nada y coincide con la alerta real),
 * motivo obligatorio al rechazar y filtro «Con duda».
 */
class ValidacionDiagnosticoB5Test extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['services.cnn.url' => 'http://cnn.test']);
        $this->crearEscenarioAgricola();
    }

    private function pendiente(float $confianza = 91.2, ?int $inspeccion = null): int
    {
        Http::fake(['cnn.test/*' => Http::response($this->prediccionFalsa('CNN-TT', $confianza), 200)]);
        Sanctum::actingAs($this->usuarios['Técnico']);

        return (int) $this->postJson('/api/diagnosticos', [
            'id_inspeccion' => $inspeccion ?? $this->idInspeccion,
            'fotografia' => UploadedFile::fake()->image('hoja.jpg', 640, 480),
        ])->assertCreated()->json('id');
    }

    private function foto(): array
    {
        return [
            'alertas' => DB::table('alertas')->count(),
            'diagnosticos' => DB::table('diagnosticos_cnn')->get()->map(fn ($d) => (array) $d)->all(),
            'inspecciones' => DB::table('inspecciones')->get()->map(fn ($i) => (array) $i)->all(),
        ];
    }

    public function test_la_vista_previa_no_guarda_nada_y_coincide_con_la_alerta_real(): void
    {
        $id = $this->pendiente();
        Sanctum::actingAs($this->usuarios['Agrónomo']);
        $datos = ['estado_validacion' => 'Confirmado', 'nivel_severidad' => 'Severa', 'pct_plantas_afectadas' => 40];

        $antes = $this->foto();
        $previa = $this->getJson("/api/diagnosticos/{$id}/vista-previa-alerta?".http_build_query($datos))->assertOk()->json();
        $this->assertEquals($antes, $this->foto(), 'La vista previa no debe modificar la base.');

        $this->assertTrue($previa['genera_alerta']);
        $this->assertNotEmpty($previa['motivos']);

        $this->patchJson("/api/diagnosticos/{$id}/validar", $datos)->assertOk();
        $alerta = DB::table('alertas')->where('id_diagnostico', $id)->first();

        $this->assertSame((int) $alerta->puntaje_prioridad, $previa['puntaje']);
        $this->assertSame($alerta->nivel_riesgo, $previa['nivel']);
    }

    public function test_corregir_a_sana_o_rechazar_no_genera_alerta(): void
    {
        $id = $this->pendiente();
        Sanctum::actingAs($this->usuarios['Agrónomo']);
        $sana = DB::table('enfermedades')->where('codigo_enfermedad', 'CNN-SANA')->value('id');

        $this->getJson("/api/diagnosticos/{$id}/vista-previa-alerta?estado_validacion=Corregido&id_enfermedad={$sana}")
            ->assertOk()->assertJsonPath('genera_alerta', false)->assertJsonPath('motivo', 'Una planta sana no genera alerta.');
        $this->getJson("/api/diagnosticos/{$id}/vista-previa-alerta?estado_validacion=Rechazado")
            ->assertOk()->assertJsonPath('genera_alerta', false);
    }

    public function test_la_vista_previa_valida_y_exige_permiso_de_validar(): void
    {
        $id = $this->pendiente();

        Sanctum::actingAs($this->usuarios['Técnico']);
        $this->getJson("/api/diagnosticos/{$id}/vista-previa-alerta?estado_validacion=Confirmado")->assertForbidden();

        Sanctum::actingAs($this->usuarios['Agrónomo']);
        $this->getJson("/api/diagnosticos/{$id}/vista-previa-alerta")->assertUnprocessable()->assertJsonValidationErrors('estado_validacion');
        $this->getJson("/api/diagnosticos/{$id}/vista-previa-alerta?estado_validacion=Corregido")
            ->assertUnprocessable()->assertJsonPath('errors.id_enfermedad.0', 'Elige la enfermedad correcta para ver la alerta que se crearía.');
        $this->getJson("/api/diagnosticos/{$id}/vista-previa-alerta?estado_validacion=Confirmado&pct_plantas_afectadas=150")
            ->assertUnprocessable()->assertJsonValidationErrors('pct_plantas_afectadas');
    }

    public function test_rechazar_exige_un_motivo_de_al_menos_10_caracteres(): void
    {
        $id = $this->pendiente();
        Sanctum::actingAs($this->usuarios['Agrónomo']);

        $this->patchJson("/api/diagnosticos/{$id}/validar", ['estado_validacion' => 'Rechazado'])
            ->assertUnprocessable()->assertJsonPath('errors.observaciones_validacion.0', 'Escribe el motivo del rechazo (por ejemplo «foto desenfocada» o «no es una hoja de papa»).');
        $this->patchJson("/api/diagnosticos/{$id}/validar", ['estado_validacion' => 'Rechazado', 'observaciones_validacion' => '   corta  '])
            ->assertUnprocessable()->assertJsonValidationErrors('observaciones_validacion');
        $this->patchJson("/api/diagnosticos/{$id}/validar", ['estado_validacion' => 'Rechazado', 'observaciones_validacion' => 'No es una hoja de papa'])
            ->assertOk();

        $this->assertSame('No es una hoja de papa', DB::table('diagnosticos_cnn')->where('id', $id)->value('observaciones_validacion'));
    }

    public function test_el_filtro_con_duda_trae_pendientes_de_baja_confianza_o_poco_margen(): void
    {
        $seguro = $this->pendiente(91.2);
        $dudoso = $this->pendiente(91.2, $this->crearInspeccion());
        DB::table('diagnosticos_cnn')->where('id', $dudoso)->update(['porcentaje_confianza' => 62]); // Http::fake conserva la primera respuesta
        $margenCorto = $this->pendiente(91.2, $this->crearInspeccion());
        DB::table('diagnosticos_cnn')->where('id', $margenCorto)
            ->update(['detalle_inferencia' => json_encode(['validacion_prediccion' => ['margen' => 9.5]])]);
        $antiguo = $this->pendiente(91.2, $this->crearInspeccion());
        DB::table('diagnosticos_cnn')->where('id', $antiguo)->update(['detalle_inferencia' => null]); // sin detalle: solo cuenta la confianza

        Sanctum::actingAs($this->usuarios['Agrónomo']);
        $ids = array_column($this->getJson('/api/diagnosticos?con_duda=1&per_page=50')->assertOk()->json('data'), 'id');

        $this->assertEqualsCanonicalizing([$dudoso, $margenCorto], $ids);
        $this->assertNotContains($seguro, $ids);
        $this->assertNotContains($antiguo, $ids);
    }

    public function test_el_listado_trae_conteos_de_toda_la_tabla_y_busca_por_texto(): void
    {
        $a = $this->pendiente();
        $b = $this->pendiente(91.2, $this->crearInspeccion());
        DB::table('diagnosticos_cnn')->where('id', $b)->update(['estado_validacion' => 'Rechazado']);
        DB::table('parcelas')->where('id', $this->idParcela)->update(['nombre_referencial' => 'Lote Ñuñoa_50%']);

        Sanctum::actingAs($this->usuarios['Agrónomo']);
        $r = $this->getJson('/api/diagnosticos?per_page=1')->assertOk()->json();

        $this->assertCount(1, $r['data']);
        $this->assertSame(['Pendiente' => 1, 'Confirmado' => 0, 'Corregido' => 0, 'Rechazado' => 1, 'con_duda' => 0, 'total' => 2], $r['conteos']);
        $this->assertSame(2, $r['total']); // el paginado de siempre no cambia

        $this->assertCount(2, $this->getJson('/api/diagnosticos?buscar=tard')->json('data')); // enfermedad
        $this->assertCount(2, $this->getJson('/api/diagnosticos?buscar=mamani')->json('data')); // productor
        $this->assertCount(2, $this->getJson('/api/diagnosticos?buscar=_50%25')->json('data')); // comodines literales
        $this->assertCount(0, $this->getJson('/api/diagnosticos?buscar=_51%25')->json('data'));
        $this->getJson('/api/diagnosticos?buscar='.str_repeat('x', 81))->assertUnprocessable()->assertJsonValidationErrors('buscar');
    }

    public function test_el_filtro_mios_trae_solo_los_diagnosticos_de_mis_visitas(): void
    {
        $mio = $this->pendiente(); // la inspección del escenario es del Técnico
        $ajeno = $this->pendiente(91.2, $this->crearInspeccion('En_proceso', $this->usuarios['Agrónomo']->id));

        Sanctum::actingAs($this->usuarios['Técnico']);
        $ids = array_column($this->getJson('/api/diagnosticos?mios=1')->assertOk()->json('data'), 'id');

        $this->assertSame([$mio], $ids);
        $this->assertNotContains($ajeno, $ids);
    }
}
