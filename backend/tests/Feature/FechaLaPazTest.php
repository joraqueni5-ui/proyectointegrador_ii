<?php

namespace Tests\Feature;

use App\Support\Fecha;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/**
 * A las 21:00 de La Paz ya es el día siguiente en UTC. «Hoy» debe seguir siendo el día de La Paz:
 * una cosecha o una siembra de hoy se aceptan y las de mañana se rechazan como futuras.
 */
class FechaLaPazTest extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearEscenarioAgricola();
        Carbon::setTestNow(Carbon::parse('2026-12-10 21:00:00', 'America/La_Paz'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_las_21_de_la_paz_hoy_sigue_siendo_el_dia_de_la_paz(): void
    {
        $this->assertSame('America/La_Paz', config('app.timezone'));
        $this->assertSame('2026-12-11', Carbon::now('UTC')->toDateString()); // en UTC ya es mañana
        $this->assertSame('2026-12-10', Fecha::hoy());
        $this->assertSame('2026-12-10', now()->toDateString());
    }

    public function test_una_cosecha_de_hoy_se_acepta_y_una_de_manana_no(): void
    {
        Sanctum::actingAs($this->usuarios['Técnico']);
        DB::table('cultivo_variedades')->where('id', $this->idCultivo)->update(['fecha_siembra' => '2026-08-01']);
        $datos = ['id_parcela' => $this->idParcela, 'id_cultivo' => $this->idCultivo, 'cantidad_toneladas' => 2, 'calidad' => 'Primera', 'destino' => 'Venta'];

        $this->postJson('/api/cosechas', [...$datos, 'fecha_cosecha' => '2026-12-11'])
            ->assertUnprocessable()->assertJsonValidationErrors('fecha_cosecha');
        $this->postJson('/api/cosechas', [...$datos, 'fecha_cosecha' => '2026-12-10'])->assertCreated();
    }

    public function test_una_siembra_de_manana_se_rechaza(): void
    {
        Sanctum::actingAs($this->usuarios['Técnico']);
        $parcela = DB::table('parcelas')->insertGetId([
            'id_productor' => $this->idProductor, 'codigo_parcela' => 'HOY-01', 'nombre_referencial' => 'Lote hoy', 'latitud' => -16.3,
            'longitud' => -68.5, 'superficie_ha' => 1, 'sistema_riego' => 'Secano', 'estado' => 'Activa', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $datos = ['id_parcela' => $parcela, 'variedad_papa' => 'Waycha'];

        $this->postJson('/api/cultivo-variedades', [...$datos, 'fecha_siembra' => '2026-12-11'])->assertUnprocessable()->assertJsonValidationErrors('fecha_siembra');
        $this->postJson('/api/cultivo-variedades', [...$datos, 'fecha_siembra' => '2026-12-10'])->assertCreated();
    }
}
