<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/** Inicio (B2): bloques según permisos, periodos, series de 8 semanas y consultas fijas. */
class DashboardInicioTest extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    private int $conteo = 0;

    private bool $contando = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearEscenarioAgricola();
        DB::listen(function () {
            if ($this->contando) {
                $this->conteo++;
            }
        });
    }

    private function inicio(string $rol, string $query = ''): array
    {
        Sanctum::actingAs($this->usuarios[$rol]);

        return $this->getJson('/api/dashboard/inicio'.$query)->assertOk()->json();
    }

    private function visita(string $fecha, string $estado): void
    {
        DB::table('inspecciones')->insert([
            'id_usuario' => $this->usuarios['Técnico']->id, 'id_parcela' => $this->idParcela, 'fecha_visita' => $fecha, 'hora_visita' => '09:00:00',
            'estado' => $estado, 'tipo_inspeccion' => 'Cultivo', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_cada_rol_recibe_solo_los_bloques_de_sus_permisos(): void
    {
        $admin = $this->inicio('Administrador');
        $this->assertEqualsCanonicalizing(['sanas', 'visitas', 'aciertos', 'ventas'], array_keys($admin['kpis']));
        $this->assertEqualsCanonicalizing(['alertas', 'validar', 'cotizaciones', 'stock_bajo'], array_keys($admin['para_hoy']));

        $agronomo = $this->inicio('Agrónomo');
        $this->assertArrayNotHasKey('ventas', $agronomo['kpis']);
        $this->assertArrayNotHasKey('cotizaciones', $agronomo['para_hoy']);
        $this->assertArrayHasKey('validar', $agronomo['para_hoy']);

        $tecnico = $this->inicio('Técnico');
        $this->assertArrayNotHasKey('validar', $tecnico['para_hoy']); // no valida diagnósticos

        $comercial = $this->inicio('Comercial');
        $this->assertSame(['ventas'], array_keys($comercial['kpis']));
        $this->assertSame(['cotizaciones', 'stock_bajo'], array_keys($comercial['para_hoy']));

        $almacen = $this->inicio('Encargado de almacén');
        $this->assertSame([], $almacen['kpis']);
        $this->assertSame(['stock_bajo'], array_keys($almacen['para_hoy']));
    }

    public function test_visitas_por_periodo_y_serie_de_8_semanas(): void
    {
        DB::table('inspecciones')->delete();
        $lunes = now()->startOfWeek();
        $this->visita($lunes->toDateString(), 'Completada');
        $this->visita($lunes->toDateString(), 'Pendiente');
        $this->visita($lunes->copy()->subWeeks(2)->toDateString(), 'Validada');
        $this->visita($lunes->copy()->subWeeks(20)->toDateString(), 'Completada'); // fuera de la serie

        $r = $this->inicio('Administrador', '?periodo=semana');
        $this->assertSame(['hechas' => 1, 'programadas' => 2], array_intersect_key($r['kpis']['visitas'], ['hechas' => 0, 'programadas' => 0]));

        $serie = $r['kpis']['visitas']['serie'];
        $this->assertCount(8, $serie);
        $this->assertSame($lunes->toDateString(), $serie[7]['semana']);
        $this->assertEquals(2, $serie[7]['programadas']);
        $this->assertEquals(1, $serie[5]['hechas']);
        $this->assertEquals(0, $serie[6]['programadas']);

        $campana = $this->inicio('Administrador', '?periodo=campana');
        $this->assertStringStartsWith('campaña ', $campana['periodo']['etiqueta']);
    }

    public function test_ventas_con_variacion_frente_al_mes_anterior(): void
    {
        $factura = fn (string $fecha, float $monto, string $estado = 'Pagada') => DB::table('facturas')->insert([
            'nro_factura' => uniqid('F'), 'id_productor' => $this->idProductor, 'id_usuario' => $this->usuarios['Comercial']->id,
            'fecha_emision' => $fecha, 'subtotal' => $monto, 'monto_total' => $monto, 'metodo_pago' => 'Efectivo', 'estado' => $estado,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $factura(now()->startOfMonth()->toDateString(), 300);
        $factura(now()->startOfMonth()->toDateString(), 999, 'Anulada');
        $factura(now()->subMonthNoOverflow()->startOfMonth()->toDateString(), 200);

        $v = $this->inicio('Comercial', '?periodo=mes')['kpis']['ventas'];
        $this->assertEquals(300, $v['total_bs']);
        $this->assertEquals(200, $v['anterior_bs']);
        $this->assertEquals(50, $v['variacion_pct']);
    }

    public function test_periodo_invalido_y_permiso(): void
    {
        Sanctum::actingAs($this->usuarios['Administrador']);
        $this->getJson('/api/dashboard/inicio?periodo=anio')->assertUnprocessable()->assertJsonValidationErrors('periodo');
    }

    public function test_hace_las_mismas_consultas_con_pocos_o_muchos_datos(): void
    {
        $this->inicio('Administrador');
        $this->conteo = 0;
        $this->contando = true;
        $this->inicio('Administrador');
        $pocas = $this->conteo;

        foreach (range(1, 10) as $i) {
            $this->visita(now()->subDays($i)->toDateString(), $i % 2 ? 'Completada' : 'Pendiente');
        }

        $this->conteo = 0;
        $this->inicio('Administrador');
        $this->contando = false;

        $this->assertSame($pocas, $this->conteo);
    }
}
