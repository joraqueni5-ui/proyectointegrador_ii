<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/** Agenda de inspecciones (B4): rango semanal, filtro por técnico, parcelas sin visita y choque a menos de 1 hora. */
class AgendaInspeccionesTest extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEscenarioAgricola();
    }

    private function visita(string $fecha, string $hora, string $rol = 'Técnico', string $estado = 'Pendiente'): int
    {
        return DB::table('inspecciones')->insertGetId([
            'id_usuario' => $this->usuarios[$rol]->id, 'id_parcela' => $this->idParcela, 'id_cultivo' => $this->idCultivo,
            'fecha_visita' => $fecha, 'hora_visita' => $hora, 'estado' => $estado, 'tipo_inspeccion' => 'Cultivo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_devuelve_las_visitas_de_la_semana_y_filtra_por_tecnico(): void
    {
        DB::table('inspecciones')->delete();
        $lunes = '2027-01-04';
        $a = $this->visita($lunes, '09:00:00');
        $b = $this->visita('2027-01-08', '15:00:00', 'Agrónomo');
        $this->visita('2027-01-12', '09:00:00'); // semana siguiente

        Sanctum::actingAs($this->usuarios['Agrónomo']);
        $r = $this->getJson('/api/inspecciones/agenda?desde=2027-01-04&hasta=2027-01-10')->assertOk()->json();
        $this->assertSame([$a, $b], array_column($r['visitas'], 'id'));
        $this->assertSame('Parcela de prueba', $r['visitas'][0]['parcela']['nombre_visible']);
        $this->assertArrayHasKey('comunidad', $r['visitas'][0]['parcela']['productor']);
        $this->assertSame(0, $r['visitas'][0]['diagnosticos_count']);

        $tec = $this->usuarios['Técnico']->id;
        $this->assertSame([$a], array_column($this->getJson("/api/inspecciones/agenda?desde=2027-01-04&hasta=2027-01-10&id_usuario={$tec}")->json('visitas'), 'id'));
    }

    public function test_parcela_sin_visita_reciente_aparece_en_el_aviso(): void
    {
        DB::table('inspecciones')->delete();
        Sanctum::actingAs($this->usuarios['Técnico']);
        $this->assertSame([$this->idParcela], $this->getJson('/api/inspecciones/agenda?desde=2027-01-04&hasta=2027-01-10')->json('parcelas_sin_visita'));

        $this->visita(now()->subDays(3)->toDateString(), '09:00:00', 'Técnico', 'Completada');
        $this->assertSame([], $this->getJson('/api/inspecciones/agenda?desde=2027-01-04&hasta=2027-01-10')->json('parcelas_sin_visita'));
    }

    public function test_validaciones_del_rango_y_permisos(): void
    {
        Sanctum::actingAs($this->usuarios['Agrónomo']);
        $this->getJson('/api/inspecciones/agenda')->assertStatus(422)->assertJsonValidationErrors(['desde', 'hasta']);
        $this->getJson('/api/inspecciones/agenda?desde=2027-01-10&hasta=2027-01-04')->assertStatus(422)->assertJsonValidationErrors('hasta');
        $this->getJson('/api/inspecciones/agenda?desde=2027-01-01&hasta=2027-01-31')->assertStatus(422)->assertJsonValidationErrors('hasta');
        $this->getJson('/api/inspecciones/agenda?desde=04/01/2027&hasta=2027-01-10')->assertStatus(422)->assertJsonValidationErrors('desde');

        foreach (['Agricultor', 'Comercial', 'Encargado de almacén'] as $rol) {
            Sanctum::actingAs($this->usuarios[$rol]);
            $this->getJson('/api/inspecciones/agenda?desde=2027-01-04&hasta=2027-01-10')->assertForbidden();
        }
    }

    public function test_un_tecnico_no_puede_tener_dos_visitas_a_menos_de_una_hora(): void
    {
        Sanctum::actingAs($this->usuarios['Agrónomo']);
        $fecha = now()->addDays(3)->toDateString();
        $base = ['id_usuario' => $this->usuarios['Técnico']->id, 'id_parcela' => $this->idParcela, 'id_cultivo' => $this->idCultivo, 'tipo_inspeccion' => 'Cultivo', 'fecha_visita' => $fecha];

        $this->postJson('/api/inspecciones', $base + ['hora_visita' => '09:00'])->assertCreated();

        $r = $this->postJson('/api/inspecciones', $base + ['hora_visita' => '09:40'])->assertStatus(422);
        $this->assertStringContainsString('a las 09:00', $r->json('errors.hora_visita.0'));
        $this->postJson('/api/inspecciones', $base + ['hora_visita' => '08:01'])->assertStatus(422);
        $this->postJson('/api/inspecciones', $base + ['hora_visita' => '10:00'])->assertCreated(); // justo 1 hora después
        $this->postJson('/api/inspecciones', ['hora_visita' => '09:30', 'id_usuario' => $this->usuarios['Agrónomo']->id] + $base)->assertCreated();
    }
}
