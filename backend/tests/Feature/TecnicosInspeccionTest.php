<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/**
 * GET /api/users/tecnicos-inspeccion trae visitas_semana: visitas de la semana actual
 * (lunes a domingo) por técnico, en la misma consulta.
 */
class TecnicosInspeccionTest extends TestCase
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

    private function visita(int $idUsuario, string $fecha, string $estado = 'Pendiente'): void
    {
        DB::table('inspecciones')->insert([
            'id_usuario' => $idUsuario, 'id_parcela' => $this->idParcela, 'fecha_visita' => $fecha, 'hora_visita' => '09:00:00',
            'estado' => $estado, 'tipo_inspeccion' => 'Cultivo', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function tecnicos(): array
    {
        return collect($this->getJson('/api/users/tecnicos-inspeccion')->assertOk()->json())->keyBy('id')->all();
    }

    public function test_cuenta_las_visitas_de_la_semana_actual_de_lunes_a_domingo(): void
    {
        $tecnico = $this->usuarios['Técnico']->id;
        $agronomo = $this->usuarios['Agrónomo']->id;

        $lunes = now()->startOfWeek(\Carbon\Carbon::MONDAY);

        $this->visita($tecnico, $lunes->toDateString());                              // lunes: cuenta
        $this->visita($tecnico, $lunes->copy()->addDays(6)->toDateString());          // domingo: cuenta
        $this->visita($tecnico, $lunes->copy()->addDays(2)->toDateString(), 'Completada'); // cuenta
        $this->visita($tecnico, $lunes->copy()->subDay()->toDateString());            // domingo pasado: no
        $this->visita($tecnico, $lunes->copy()->addWeek()->toDateString());           // lunes siguiente: no
        $this->visita($tecnico, $lunes->copy()->addDay()->toDateString(), 'No_realizada'); // no realizada: no
        $this->visita($agronomo, $lunes->copy()->addDays(3)->toDateString());         // de otro técnico

        $lista = $this->tecnicos();

        // 3 de este caso + la inspección de hoy que ya crea el escenario de pruebas
        $this->assertSame(4, $lista[$tecnico]['visitas_semana']);
        $this->assertSame(1, $lista[$agronomo]['visitas_semana']);
        $this->assertSame(0, $lista[$this->usuarios['Administrador']->id]['visitas_semana']);
    }

    public function test_hace_las_mismas_consultas_con_pocos_o_muchos_tecnicos(): void
    {
        $this->tecnicos(); // calentamiento

        $this->conteo = 0;
        $this->contando = true;
        $this->tecnicos();
        $pocos = $this->conteo;

        $idRol = DB::table('roles')->where('nombre', 'Técnico')->value('id');

        for ($i = 0; $i < 10; $i++) {
            $id = DB::table('users')->insertGetId([
                'name' => "Tec{$i}", 'paterno' => 'Extra', 'materno' => 'Test', 'email' => "tec{$i}@prueba.test", 'celular' => '7100000'.$i, 'password' => 'x',
                'id_rol' => $idRol, 'activo' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->visita($id, now()->toDateString());
        }

        $this->conteo = 0;
        $lista = $this->tecnicos();
        $this->contando = false;

        $this->assertSame($pocos, $this->conteo, 'No debe haber una consulta por técnico.');
        $this->assertGreaterThanOrEqual(11, count($lista));
    }
}
