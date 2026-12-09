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

/** «Hoy» del técnico en el celular (B12): coordenadas de la parcela en la lista y permisos para empezar la visita. */
class CelularTecnicoB12Test extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEscenarioAgricola();
    }

    public function test_la_lista_de_visitas_trae_las_coordenadas_de_la_parcela(): void
    {
        Sanctum::actingAs($this->usuarios['Técnico']);

        $fila = collect($this->getJson('/api/inspecciones?id_usuario='.$this->usuarios['Técnico']->id)->assertOk()->json('data'))
            ->firstWhere('id', $this->idInspeccion);

        $this->assertEqualsWithDelta(-16.3, (float) $fila['parcela']['latitud'], 0.0001);
        $this->assertEqualsWithDelta(-68.5, (float) $fila['parcela']['longitud'], 0.0001);
        $this->assertSame('Parcela de prueba', $fila['parcela']['nombre_visible']);
    }

    public function test_empezar_visita_lo_hace_el_tecnico_y_no_un_rol_sin_permiso(): void
    {
        $id = $this->crearInspeccion('Pendiente');

        Sanctum::actingAs($this->usuarios['Comercial']);
        $this->patchJson("/api/inspecciones/{$id}/estado", ['estado' => 'En_proceso'])->assertForbidden();
        $this->assertSame('Pendiente', DB::table('inspecciones')->where('id', $id)->value('estado'));

        Sanctum::actingAs($this->usuarios['Técnico']);
        $this->patchJson("/api/inspecciones/{$id}/estado", ['estado' => 'En_proceso'])->assertOk();
        $this->assertSame('En_proceso', DB::table('inspecciones')->where('id', $id)->value('estado'));
    }

    public function test_una_visita_con_foto_pendiente_no_es_elegible_para_otra(): void
    {
        Sanctum::actingAs($this->usuarios['Técnico']);

        $ids = fn () => collect($this->getJson('/api/inspecciones?diagnostico_elegible=1')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids()->contains($this->idInspeccion));

        Storage::fake('public');
        config(['services.cnn.url' => 'http://cnn.test']);
        Http::fake(['cnn.test/*' => Http::response($this->prediccionFalsa(), 200)]);
        $this->postJson('/api/diagnosticos', [
            'id_inspeccion' => $this->idInspeccion,
            'fotografia' => UploadedFile::fake()->image('hoja.jpg', 640, 480),
        ])->assertCreated();

        $this->assertFalse($ids()->contains($this->idInspeccion));
        $this->assertSame(1, $this->getJson('/api/diagnosticos?id_inspeccion='.$this->idInspeccion.'&estado_validacion=Pendiente')->assertOk()->json('total'));
    }
}
