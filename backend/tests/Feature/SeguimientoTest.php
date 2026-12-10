<?php

namespace Tests\Feature;

use App\Models\Alerta;
use App\Models\Aplicacion;
use App\Models\Seguimiento;
use App\Support\Fecha;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/** Reglas del seguimiento de alertas: plan, aplicaciones, revisiones, cierre, atraso y reincidencia. */
class SeguimientoTest extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    private int $recomendado;

    private int $otro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearEscenarioAgricola();
        $this->travelTo(Fecha::ahora()->setTime(10, 0));
        $this->recomendado = $this->producto('FUNG-1', 'Fungicida recomendado');
        $this->otro = $this->producto('FUNG-2', 'Otro producto');
        DB::table('enfermedad_producto_recomendados')->insert([
            'id_enfermedad' => $this->enfermedad(), 'id_producto' => $this->recomendado, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('inspecciones')->where('id', $this->idInspeccion)->update(['pct_plantas_afectadas' => 32]);
        $this->como('Agrónomo');
    }

    // ------------------------------------------------------------------ apoyo

    private function como(string $rol): void
    {
        Sanctum::actingAs($this->usuarios[$rol]);
    }

    private function enfermedad(string $codigo = 'CNN-TT'): int
    {
        return (int) DB::table('enfermedades')->where('codigo_enfermedad', $codigo)->value('id');
    }

    private function producto(string $codigo, string $nombre): int
    {
        return DB::table('productos')->insertGetId([
            'codigo_producto' => $codigo, 'nombre_producto' => $nombre, 'categoria' => 'Agroquimico',
            'unidad_medida' => 'kg', 'precio_unitario' => 10, 'activo' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function alerta(array $cambios = []): int
    {
        $diagnostico = DB::table('diagnosticos_cnn')->insertGetId([
            'id_inspeccion' => $this->idInspeccion, 'id_enfermedad' => $this->enfermedad(), 'ruta_fotografia' => 'diagnosticos/antes.jpg',
            'porcentaje_confianza' => 90, 'estado_validacion' => 'Confirmado', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('alertas')->insertGetId($cambios + [
            'id_diagnostico' => $diagnostico, 'nivel_riesgo' => 'Alto', 'titulo' => 'Alerta de prueba', 'mensaje' => 'Mensaje',
            'fecha_emision' => Fecha::hoy(), 'estado_seguimiento' => 'En_revision', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function plan(array $cambios = []): array
    {
        return $cambios + [
            'id_responsable' => $this->usuarios['Técnico']->id,
            'productos' => [['id_producto' => $this->recomendado, 'dosis' => 2.5, 'unidad' => 'kg/ha']],
            'numero' => 3, 'intervalo' => 7, 'fecha_inicio' => Fecha::hoy(),
        ];
    }

    private function planificada(array $plan = []): int
    {
        $id = $this->alerta();
        $this->como('Agrónomo');
        $this->patchJson("/api/alertas/{$id}/planificar", $this->plan($plan))->assertOk();

        return $id;
    }

    private function aplicaciones(int $alerta)
    {
        return Aplicacion::where('id_alerta', $alerta)->orderBy('nro_aplicacion')->get();
    }

    private function aplicar(Aplicacion $a, array $cambios = [])
    {
        return $this->postJson("/api/aplicaciones/{$a->id}/registrar", $cambios + ['fecha_aplicacion' => Fecha::hoy(), 'dosis' => 2.5]);
    }

    /** Aplica las 3 aplicaciones, avanzando una semana entre cada una. */
    private function aplicarTodo(int $alerta): void
    {
        $this->como('Técnico');

        foreach ($this->aplicaciones($alerta) as $i => $a) {
            if ($i > 0) {
                $this->travel(7)->days();
            }

            $this->aplicar($a)->assertOk();
        }
    }

    private function revisar(int $alerta, float $pct, array $cambios = [])
    {
        return $this->postJson("/api/alertas/{$alerta}/revisiones", $cambios + ['pct_plantas_afectadas' => $pct, 'nivel_severidad' => 'Leve']);
    }

    private function alertaDb(int $id): Alerta
    {
        return Alerta::findOrFail($id);
    }

    // ------------------------------------------------------------------ planificar

    public function test_planificar_genera_aplicaciones_y_programa_las_revisiones(): void
    {
        $id = $this->planificada();
        $filas = $this->aplicaciones($id);
        $hoy = Fecha::ahora()->startOfDay();

        $this->assertSame([1, 2, 3], $filas->pluck('nro_aplicacion')->all());
        $this->assertSame($hoy->copy()->addDays(14)->toDateString(), $filas[2]->fecha_programada->toDateString());
        $this->assertSame('Planificada', $this->alertaDb($id)->estado_seguimiento);
        $this->assertSame($hoy->copy()->addDays(2)->toDateString(), $this->alertaDb($id)->proxima_revision->toDateString());

        $calendario = collect($this->getJson("/api/alertas/{$id}/ficha")->assertOk()->json('calendario'));
        $this->assertSame(3, $calendario->where('tipo', 'revision')->count());
        $this->assertSame($hoy->copy()->addDays(21)->toDateString(), $calendario->firstWhere('tipo', 'control')['fecha']);
    }

    public function test_planificar_exige_responsable_producto_dosis_y_numero_validos(): void
    {
        $id = $this->alerta();

        foreach ([
            'id_responsable' => ['id_responsable' => $this->usuarios['Comercial']->id],
            'productos' => ['productos' => []],
            'productos.0.dosis' => ['productos' => [['id_producto' => $this->recomendado, 'dosis' => 0, 'unidad' => 'kg/ha']]],
            'productos.0.unidad' => ['productos' => [['id_producto' => $this->recomendado, 'dosis' => 1, 'unidad' => 'litros']]],
            'numero' => ['numero' => 7],
            'intervalo' => ['intervalo' => null],
            'fecha_inicio' => ['fecha_inicio' => Fecha::ahora()->subDay()->toDateString()],
        ] as $campo => $cambio) {
            $this->patchJson("/api/alertas/{$id}/planificar", $this->plan($cambio))->assertStatus(422)->assertJsonValidationErrors($campo);
        }
    }

    public function test_un_producto_no_recomendado_pide_justificacion_y_la_guarda_como_nota(): void
    {
        $id = $this->alerta();
        $plan = $this->plan(['productos' => [['id_producto' => $this->otro, 'dosis' => 1, 'unidad' => 'L/ha']]]);

        $this->patchJson("/api/alertas/{$id}/planificar", $plan)->assertStatus(422)->assertJsonValidationErrors('justificacion');
        $this->patchJson("/api/alertas/{$id}/planificar", $plan + ['justificacion' => 'No hay stock del recomendado.'])->assertOk();

        $nota = Seguimiento::where('id_alerta', $id)->where('tipo', 'Nota')->firstOrFail();
        $this->assertStringContainsString('No hay stock del recomendado.', $nota->observaciones);
    }

    // ------------------------------------------------------------------ aplicaciones

    public function test_registrar_una_aplicacion_inicia_el_tratamiento_y_no_admite_fecha_futura(): void
    {
        $id = $this->planificada();
        $primera = $this->aplicaciones($id)[0];
        $this->como('Técnico');

        $this->aplicar($primera, ['fecha_aplicacion' => Fecha::ahora()->addDay()->toDateString()])->assertStatus(422)->assertJsonValidationErrors('fecha_aplicacion');
        $this->aplicar($primera, ['fecha_aplicacion' => Fecha::ahora()->subDay()->toDateString()])->assertStatus(422)->assertJsonValidationErrors('fecha_aplicacion');
        $this->aplicar($primera)->assertOk();
        $this->aplicar($primera)->assertStatus(422)->assertJsonValidationErrors('aplicacion');

        $this->assertSame('En_tratamiento', $this->alertaDb($id)->estado_seguimiento);
        $this->assertSame($this->usuarios['Técnico']->id, $primera->fresh()->id_usuario);
    }

    public function test_una_dosis_que_difiere_mas_del_20_por_ciento_pide_observacion(): void
    {
        $id = $this->planificada();
        [$a, $b] = [$this->aplicaciones($id)[0], $this->aplicaciones($id)[1]];
        $this->como('Técnico');

        $this->aplicar($a, ['dosis' => 3.01])->assertStatus(422)->assertJsonValidationErrors('observaciones');
        $this->aplicar($a, ['dosis' => 3.01, 'observaciones' => 'Mochila mal calibrada.'])->assertOk();
        $this->aplicar($b, ['dosis' => 3])->assertOk(); // 20 % exacto: no pide nada
    }

    public function test_la_venta_o_salida_vinculada_debe_ser_del_productor_y_del_producto(): void
    {
        $id = $this->planificada();
        $a = $this->aplicaciones($id)[0];
        $factura = function (int $producto): int {
            $f = DB::table('facturas')->insertGetId([
                'id_productor' => $this->idProductor, 'id_usuario' => $this->usuarios['Comercial']->id, 'nro_factura' => 'F-'.$producto,
                'fecha_emision' => Fecha::hoy(), 'monto_total' => 10, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('detalle_facturas')->insert([
                'id_factura' => $f, 'id_producto' => $producto, 'cantidad' => 1, 'precio_unitario' => 10, 'subtotal' => 10,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return $f;
        };
        $buena = $factura($this->recomendado);
        $mala = $factura($this->otro);
        $this->como('Técnico');

        $this->assertSame([$buena], array_column($this->getJson("/api/aplicaciones/{$a->id}/vinculos")->assertOk()->json('ventas'), 'id'));
        $this->aplicar($a, ['id_factura' => $mala])->assertStatus(422)->assertJsonValidationErrors('id_factura');
        $this->aplicar($a, ['id_movimiento' => 9999])->assertStatus(422)->assertJsonValidationErrors('id_movimiento');
        $this->aplicar($a, ['id_factura' => $buena])->assertOk();
    }

    // ------------------------------------------------------------------ revisiones

    public function test_la_revision_exige_afectacion_y_severidad(): void
    {
        $id = $this->planificada();
        $this->como('Técnico');

        $this->postJson("/api/alertas/{$id}/revisiones", [])->assertStatus(422)->assertJsonValidationErrors(['pct_plantas_afectadas', 'nivel_severidad']);
        $this->revisar($id, 101)->assertStatus(422)->assertJsonValidationErrors('pct_plantas_afectadas');
        $this->revisar($id, 20)->assertCreated();
    }

    public function test_la_foto_de_control_guarda_su_diagnostico_y_no_crea_otra_alerta(): void
    {
        Storage::fake('public');
        config(['services.cnn.url' => 'http://cnn.test']);
        Http::fake(['cnn.test/*' => Http::response($this->prediccionFalsa(), 200)]);
        $id = $this->planificada();
        $this->como('Técnico');

        $idDiagnostico = $this->post("/api/alertas/{$id}/revisiones", [
            'pct_plantas_afectadas' => 12, 'nivel_severidad' => 'Leve', 'fotografia' => UploadedFile::fake()->image('hoja.jpg', 400, 400),
        ], ['Accept' => 'application/json'])->assertCreated()->json('revision.id_diagnostico');

        $this->assertNotNull($idDiagnostico);
        $this->como('Agrónomo');
        $this->assertFalse($this->getJson("/api/diagnosticos/{$idDiagnostico}/vista-previa-alerta?estado_validacion=Confirmado")->assertOk()->json('genera_alerta'));
        $this->patchJson("/api/diagnosticos/{$idDiagnostico}/validar", ['estado_validacion' => 'Confirmado', 'nivel_severidad' => 'Severa', 'pct_plantas_afectadas' => 60])->assertOk();
        $this->assertSame(1, Alerta::count());
    }

    // ------------------------------------------------------------------ resolver

    public function test_resolver_exige_aplicaciones_y_control_con_la_meta(): void
    {
        $id = $this->planificada();
        $this->como('Agrónomo');
        $faltan = $this->patchJson("/api/alertas/{$id}/resolver")->assertStatus(422)->json('errors.requisitos');
        $this->assertStringContainsString('Faltan registrar 3 aplicaciones', $faltan[0]);

        $this->aplicarTodo($id);
        $this->revisar($id, 3)->assertCreated(); // el mismo día de la última: no sirve de control
        $this->como('Agrónomo');
        $this->patchJson("/api/alertas/{$id}/resolver")->assertStatus(422);

        $this->travel(7)->days();
        $this->como('Técnico');
        $this->revisar($id, 8)->assertCreated();
        $this->como('Agrónomo');
        $faltan = $this->patchJson("/api/alertas/{$id}/resolver")->assertStatus(422)->json('errors.requisitos');
        $this->assertStringContainsString('supera la meta', $faltan[0]);

        $this->como('Técnico');
        $this->revisar($id, 4)->assertCreated();
        $this->como('Agrónomo');
        $this->patchJson("/api/alertas/{$id}/resolver")->assertOk();
        $this->assertSame('Resuelta', $this->alertaDb($id)->estado_seguimiento);
        $this->assertNotNull($this->alertaDb($id)->fecha_resolucion);
    }

    public function test_el_cierre_forzado_exige_justificacion_de_30_caracteres_y_queda_anotado(): void
    {
        $id = $this->planificada();

        $this->patchJson("/api/alertas/{$id}/resolver", ['justificacion' => 'Muy corta'])->assertStatus(422)->assertJsonValidationErrors('justificacion');
        $this->patchJson("/api/alertas/{$id}/resolver", ['justificacion' => 'El productor abandonó la parcela esta campaña.'])->assertOk();

        $nota = Seguimiento::where('id_alerta', $id)->where('tipo', 'Nota')->latest('id')->firstOrFail();
        $this->assertStringStartsWith('Cierre sin evidencia completa', $nota->observaciones);
    }

    // ------------------------------------------------------------------ permisos

    public function test_el_tecnico_registra_pero_no_planifica_escala_ni_resuelve(): void
    {
        $id = $this->planificada();
        $a = $this->aplicaciones($id)[0];
        $this->como('Técnico');

        $this->patchJson("/api/alertas/{$id}/planificar", $this->plan())->assertForbidden();
        $this->patchJson("/api/alertas/{$id}/escalar", ['motivo' => 'La plaga sigue avanzando.'])->assertForbidden();
        $this->patchJson("/api/alertas/{$id}/resolver", ['justificacion' => str_repeat('x', 40)])->assertForbidden();
        $this->aplicar($a)->assertOk();
        $this->revisar($id, 20)->assertCreated();

        $this->como('Agricultor');
        $this->aplicar($this->aplicaciones($id)[1])->assertForbidden();
        $this->revisar($id, 10)->assertForbidden();
        $this->getJson("/api/alertas/{$id}/ficha")->assertOk()->assertJsonPath('puede.registrar', false);

        foreach (['Administrador', 'Superadmin'] as $rol) {
            $this->como($rol);
            $this->patchJson("/api/alertas/{$id}/escalar", ['motivo' => 'La plaga sigue avanzando.'])->assertOk();
        }
    }

    // ------------------------------------------------------------------ atraso, avance y bitácora

    public function test_una_alerta_atrasada_se_calcula_al_leer_y_aparece_en_las_listas(): void
    {
        $id = $this->planificada();
        $this->como('Agrónomo');
        $this->assertSame(0, $this->getJson('/api/alertas/tablero')->json('data.0.dias_atraso'));

        $this->travel(5)->days(); // la revisión era a los 2 días
        $this->assertSame(3, $this->getJson('/api/alertas/tablero')->json('data.0.dias_atraso'));
        $this->assertSame(1, $this->getJson('/api/alertas/no-leidas')->json('atrasadas'));
        $this->getJson('/api/dashboard/inicio')->assertOk()->assertJsonPath('para_hoy.alertas.atrasadas', 1)->assertJsonPath('para_hoy.alertas.items.0.dias_atraso', 3);

        $this->como('Técnico');
        $tareas = $this->getJson('/api/alertas/tareas')->assertOk()->json('data');
        $this->assertSame(['aplicacion'], array_values(array_unique(array_column($tareas, 'tipo'))));

        $this->como('Agrónomo');
        $this->patchJson("/api/alertas/{$id}/resolver", ['justificacion' => str_repeat('Sin evidencia. ', 3)])->assertOk();
        $this->assertSame(0, $this->alertaDb($id)->dias_atraso);
    }

    public function test_el_progreso_se_calcula_solo(): void
    {
        $id = $this->planificada(); // 3 aplicaciones + 3 revisiones + 1 control = 7
        $this->assertSame(0, $this->alertaDb($id)->progreso_seguimiento);

        $this->como('Técnico');
        $this->aplicar($this->aplicaciones($id)[0])->assertOk();
        $this->assertSame(14, $this->alertaDb($id)->progreso_seguimiento);
        $this->revisar($id, 25)->assertCreated();
        $this->assertSame(29, $this->alertaDb($id)->progreso_seguimiento);
    }

    public function test_cada_cambio_de_estado_deja_su_seguimiento(): void
    {
        $id = $this->alerta(['estado_seguimiento' => 'Nueva']);
        $this->patchJson("/api/alertas/{$id}/atender")->assertOk();
        $this->patchJson("/api/alertas/{$id}/planificar", $this->plan())->assertOk();
        $this->aplicarTodo($id);
        $this->revisar($id, 20)->assertCreated();
        $this->como('Agrónomo');
        $this->patchJson("/api/alertas/{$id}/escalar", ['motivo' => 'La plaga sigue avanzando.'])->assertOk();

        $estados = Seguimiento::where('id_alerta', $id)->where('tipo', 'Estado')->orderBy('id')->pluck('observaciones')->all();

        foreach (['Nueva → En revisión', 'En revisión → Planificada', 'Planificada → En tratamiento', 'En tratamiento → En seguimiento', 'En seguimiento → Escalada'] as $i => $cambio) {
            $this->assertStringStartsWith($cambio, $estados[$i]);
        }
    }

    public function test_lo_escrito_antes_aparece_como_registro_anterior_sin_crear_filas(): void
    {
        $id = $this->alerta(['accion_tomada' => 'Se fumigó la parcela.', 'estado_seguimiento' => 'En_tratamiento']);

        $bitacora = $this->getJson("/api/alertas/{$id}/ficha")->assertOk()->json('bitacora');

        $this->assertSame('Anterior', $bitacora[0]['tipo']);
        $this->assertSame('Se fumigó la parcela.', $bitacora[0]['texto']);
        $this->assertSame(0, Seguimiento::count());
    }

    // ------------------------------------------------------------------ reincidencia

    public function test_la_eficacia_resume_por_producto_y_en_general(): void
    {
        $this->como('Agrónomo');
        $vacio = $this->getJson('/api/reportes-fitosanitarios?tipo_reporte=eficacia')->assertOk()->json();
        $this->assertSame('— (n = 0)', $vacio['resumen']['tiempo_medio_resolucion']);
        $this->assertSame([], $vacio['filas']);

        $id = $this->planificada();
        $this->aplicarTodo($id);
        $this->travel(7)->days();
        $this->revisar($id, 2)->assertCreated();
        $this->como('Agrónomo');
        $this->patchJson("/api/alertas/{$id}/resolver")->assertOk();

        $reporte = $this->getJson('/api/reportes-fitosanitarios?tipo_reporte=eficacia')->assertOk()->json();

        $this->assertSame(1, $reporte['resumen']['alertas_tratadas']);
        $this->assertSame('100 % (n = 1)', $reporte['resumen']['resueltas_a_tiempo']);
        $this->assertSame('0 % (n = 1)', $reporte['resumen']['cerradas_sin_evidencia']);
        $this->assertSame('0 % (n = 1)', $reporte['resumen']['reincidencia']);
        $this->assertSame(['Fungicida recomendado', 1], array_slice($reporte['filas'][0], 0, 2));
        $this->assertStringContainsString('(n = 1)', $reporte['filas'][0][2]);

        $this->get('/api/reportes-fitosanitarios/pdf?tipo_reporte=eficacia')->assertOk();
        $this->get('/api/reportes-fitosanitarios/excel?tipo_reporte=eficacia')->assertOk();
    }

    private function confirmarOtra(): array
    {
        $diagnostico = DB::table('diagnosticos_cnn')->insertGetId([
            'id_inspeccion' => $this->crearInspeccion(), 'id_enfermedad' => $this->enfermedad(), 'ruta_fotografia' => 'diagnosticos/otra.jpg',
            'porcentaje_confianza' => 95, 'estado_validacion' => 'Pendiente', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->como('Agrónomo');
        $previa = $this->getJson("/api/diagnosticos/{$diagnostico}/vista-previa-alerta?estado_validacion=Confirmado")->assertOk()->json();
        $this->patchJson("/api/diagnosticos/{$diagnostico}/validar", ['estado_validacion' => 'Confirmado', 'nivel_severidad' => 'Moderada', 'pct_plantas_afectadas' => 18])->assertOk();

        return $previa;
    }

    public function test_la_reincidencia_reabre_la_alerta_resuelta_y_pide_un_plan_nuevo(): void
    {
        $id = $this->planificada();
        $this->aplicarTodo($id);
        $this->travel(7)->days();
        $this->revisar($id, 2)->assertCreated();
        $this->como('Agrónomo');
        $this->patchJson("/api/alertas/{$id}/resolver")->assertOk();

        $this->travel(10)->days();
        $previa = $this->confirmarOtra();

        $this->assertSame($id, $previa['reabre']['id']);
        $this->assertSame(1, Alerta::count());
        $this->assertSame('Reincidente', $this->alertaDb($id)->estado_seguimiento);
        $this->assertStringStartsWith('Reincidencia', Seguimiento::where('id_alerta', $id)->latest('id')->first()->observaciones);

        $this->assertEquals(18, $this->getJson("/api/alertas/{$id}/ficha")->json('indicadores.afectacion_actual'));

        // El plan anterior ya no sirve como evidencia.
        $this->patchJson("/api/alertas/{$id}/resolver")->assertStatus(422)->assertJsonValidationErrors('requisitos');
        $this->travel(1)->minutes();
        $this->patchJson("/api/alertas/{$id}/planificar", $this->plan(['numero' => 1]))->assertOk();
        $this->assertSame(4, Aplicacion::where('id_alerta', $id)->count());
        $this->assertSame(1, count($this->getJson("/api/alertas/{$id}/ficha")->json('aplicaciones')));
    }

    public function test_pasado_el_plazo_de_reincidencia_se_crea_otra_alerta(): void
    {
        $id = $this->alerta(['estado_seguimiento' => 'Resuelta', 'estado' => 'Atendida', 'fecha_resolucion' => now()]);

        $this->travel(31)->days();
        $this->confirmarOtra();

        $this->assertSame(2, Alerta::count());
        $this->assertSame('Resuelta', $this->alertaDb($id)->estado_seguimiento);
    }
}
