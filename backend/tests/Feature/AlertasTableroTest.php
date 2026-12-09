<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/** Tablero de alertas (B7): abiertas + resueltas de 30 días, orden por prioridad, permisos y sin N+1. */
class AlertasTableroTest extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEscenarioAgricola();
    }

    private function alerta(string $seguimiento, int $puntaje, ?string $resolucion = null): int
    {
        $diagnostico = DB::table('diagnosticos_cnn')->insertGetId([
            'id_inspeccion' => $this->idInspeccion, 'ruta_fotografia' => 'x.jpg', 'porcentaje_confianza' => 90,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('alertas')->insertGetId([
            'id_diagnostico' => $diagnostico, 'nivel_riesgo' => 'Alto', 'titulo' => 'A', 'mensaje' => 'M',
            'fecha_emision' => now()->toDateString(), 'estado_seguimiento' => $seguimiento, 'puntaje_prioridad' => $puntaje,
            'fecha_resolucion' => $resolucion, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_incluye_abiertas_y_resueltas_recientes_ordenadas_por_prioridad(): void
    {
        $baja = $this->alerta('Nueva', 30);
        $alta = $this->alerta('En_tratamiento', 85);
        $reciente = $this->alerta('Resuelta', 50, now()->subDays(5));
        $this->alerta('Resuelta', 99, now()->subDays(45)); // fuera de los 30 días
        $this->alerta('Descartada', 99);                   // cerrada sin tratamiento

        Sanctum::actingAs($this->usuarios['Agrónomo']);
        $r = $this->getJson('/api/alertas/tablero')->assertOk()->json();

        $this->assertSame([$alta, $reciente, $baja], array_column($r['data'], 'id'));
        $this->assertSame('Parcela de prueba', $r['data'][0]['diagnostico']['inspeccion']['parcela']['nombre_visible']);
        $this->assertArrayHasKey('comunidad', $r['data'][0]['diagnostico']['inspeccion']['parcela']['productor']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $r['hoy']);
    }

    public function test_numero_de_consultas_no_crece_con_las_alertas(): void
    {
        Sanctum::actingAs($this->usuarios['Agrónomo']);
        $this->alerta('Nueva', 10);
        $this->getJson('/api/alertas/tablero')->assertOk(); // calienta la consulta del rol

        $contar = function (): int {
            $n = 0;
            DB::listen(function () use (&$n) { $n++; });
            $this->getJson('/api/alertas/tablero')->assertOk();

            return $n;
        };

        $pocas = $contar();
        foreach (range(1, 6) as $i) {
            $this->alerta('Planificada', $i * 10);
        }
        $this->assertSame($pocas, $contar());
    }

    public function test_permisos(): void
    {
        $this->alerta('Nueva', 10);

        foreach (['Técnico', 'Agricultor', 'Agrónomo'] as $rol) {
            Sanctum::actingAs($this->usuarios[$rol]);
            $this->getJson('/api/alertas/tablero')->assertOk();
        }

        foreach (['Comercial', 'Encargado de almacén'] as $rol) {
            Sanctum::actingAs($this->usuarios[$rol]);
            $this->getJson('/api/alertas/tablero')->assertForbidden();
        }
    }

    public function test_la_lista_busca_por_parcela_y_productor(): void
    {
        $id = $this->alerta('Nueva', 40);
        Sanctum::actingAs($this->usuarios['Agrónomo']);

        $this->assertSame([$id], array_column($this->getJson('/api/alertas?buscar=parcela de prueba')->assertOk()->json('data'), 'id'));
        $this->assertSame([$id], array_column($this->getJson('/api/alertas?buscar=mamani')->assertOk()->json('data'), 'id'));
        $this->assertSame([], $this->getJson('/api/alertas?buscar=no-existe')->assertOk()->json('data'));
        $this->assertCount(1, $this->getJson('/api/alertas?buscar=%20%20')->assertOk()->json('data')); // solo espacios = sin filtro
    }
}
