<?php

namespace Tests\Feature;

use App\Services\Clima\RiesgoTizonCalculo;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/**
 * Riesgo de tizón tardío (B6): cálculo con clima simulado (alto, medio, bajo y sin datos) y los
 * endpoints con Open-Meteo simulado (respuesta, caída sin error 500, caché y permisos).
 */
class RiesgoTizonTest extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['riesgo_tizon.url' => 'http://open-meteo.test/v1/forecast']);
        $this->crearEscenarioAgricola();
    }

    /**
     * Horas de varios días. Cada día: [mínima, horas con humedad 95 %] (el resto, 60 %).
     *
     * @return array{0:array,1:array,2:array}
     */
    private function clima(array $dias, string $desde = '2026-12-07'): array
    {
        $horas = $temp = $hum = [];

        foreach ($dias as $k => [$minima, $humedas]) {
            $fecha = Carbon::parse($desde)->addDays($k)->toDateString();

            for ($h = 0; $h < 24; $h++) {
                $horas[] = sprintf('%sT%02d:00', $fecha, $h);
                $temp[] = $h === 5 ? $minima : $minima + 6;
                $hum[] = $h < $humedas ? 95 : 60;
            }
        }

        return [$horas, $temp, $hum];
    }

    private function niveles(array $dias): array
    {
        return array_column((new RiesgoTizonCalculo)->evaluar(...$this->clima($dias)), 'nivel');
    }

    public function test_alto_con_dos_dias_seguidos_que_cumplen_hutton(): void
    {
        $this->assertSame(['Alto', 'Alto', 'Bajo'], $this->niveles([[11, 7], [10, 6], [4, 0]]));
    }

    public function test_medio_con_un_solo_dia_que_cumple_o_casi_cumple(): void
    {
        // Un día que cumple, aislado.
        $this->assertSame(['Bajo', 'Medio', 'Bajo'], $this->niveles([[3, 0], [12, 8], [3, 0]]));
        // Casi: 8,5 °C (a 1,5 del umbral) y 4 horas húmedas (a 2 de las 6).
        $this->assertSame(['Medio'], $this->niveles([[8.5, 4]]));
        // Fuera del margen: 7,9 °C.
        $this->assertSame(['Bajo'], $this->niveles([[7.9, 10]]));
    }

    public function test_bajo_y_sin_datos(): void
    {
        $this->assertSame(['Bajo', 'Bajo'], $this->niveles([[2, 12], [12, 3]])); // frío con humedad; templado y seco

        [$horas, $temp, $hum] = $this->clima([[12, 8]]);
        $dias = (new RiesgoTizonCalculo)->evaluar(array_slice($horas, 0, 10), array_slice($temp, 0, 10), array_slice($hum, 0, 10));
        $this->assertNull($dias[0]['nivel']); // menos de 20 horas: sin datos
        $this->assertSame([], (new RiesgoTizonCalculo)->evaluar([], [], []));
    }

    public function test_los_umbrales_se_pueden_calibrar(): void
    {
        config(['riesgo_tizon.temperatura_minima' => 4]);

        $this->assertSame(['Alto', 'Alto'], $this->niveles([[5, 7], [4, 6]]));
    }

    private function respuestaOpenMeteo(array $dias): array
    {
        [$horas, $temp, $hum] = $this->clima($dias);

        return [
            'hourly' => ['time' => $horas, 'temperature_2m' => $temp, 'relative_humidity_2m' => $hum],
            'current' => ['time' => '2026-12-07T10:00', 'temperature_2m' => 9.4, 'relative_humidity_2m' => 71, 'weather_code' => 3],
        ];
    }

    public function test_resumen_y_comunidad_con_open_meteo_simulado_y_cache(): void
    {
        Http::fake(['open-meteo.test/*' => Http::response($this->respuestaOpenMeteo([[11, 7], [11, 7], [2, 0]]), 200)]);
        Sanctum::actingAs($this->usuarios['Agrónomo']);

        $r = $this->getJson('/api/clima/riesgo-tizon/resumen')->assertOk()->json();
        $this->assertTrue($r['disponible']);
        $this->assertSame('Alto', $r['dias'][0]['nivel']);
        $this->assertSame(1, $r['dias'][0]['comunidades_alto']);
        $this->assertSame('Alto', $r['comunidades'][0]['maximo_3_dias']);
        $this->assertSame(1, $r['comunidades'][0]['parcelas_activas']);
        $this->assertSame(1, $r['comunidades'][0]['cultivos_activos']);
        $this->assertTrue($r['referencial']);

        $c = $this->getJson("/api/clima/riesgo-tizon?comunidad={$this->idComunidad}")->assertOk()->json();
        $this->assertSame(['Alto', 'Alto', 'Bajo'], array_column($c['dias'], 'nivel'));

        $a = $this->getJson('/api/clima/actual')->assertOk()->json();
        $this->assertEquals(9.4, $a['temperatura']);
        $this->assertSame('Comunidad de prueba', $a['comunidad']['nombre']);

        Http::assertSentCount(1); // las tres consultas usaron la misma respuesta en caché
        Http::assertSent(fn ($req) => str_contains($req->url(), 'timezone=America%2FLa_Paz') && str_contains($req->url(), 'forecast_days=7') && str_contains($req->url(), 'elevation=3850'));
    }

    public function test_si_open_meteo_no_responde_no_hay_error_500(): void
    {
        Sanctum::actingAs($this->usuarios['Agrónomo']);

        Http::fake(fn () => throw new ConnectionException('sin red'));
        $this->getJson('/api/clima/riesgo-tizon/resumen')->assertOk()->assertJsonPath('disponible', false);

        Http::fake(['open-meteo.test/*' => Http::response('error', 502)]);
        $this->getJson("/api/clima/riesgo-tizon?comunidad={$this->idComunidad}")->assertOk()->assertJsonPath('disponible', false);
        $this->getJson('/api/clima/actual')->assertOk()->assertJsonPath('disponible', false);
    }

    public function test_validacion_y_permisos(): void
    {
        Http::fake(['open-meteo.test/*' => Http::response($this->respuestaOpenMeteo([[5, 0]]), 200)]);

        Sanctum::actingAs($this->usuarios['Técnico']);
        $this->getJson('/api/clima/riesgo-tizon')->assertUnprocessable()->assertJsonPath('errors.comunidad.0', 'Elige una comunidad.');
        $this->getJson('/api/clima/riesgo-tizon?comunidad=99999')->assertUnprocessable()->assertJsonPath('errors.comunidad.0', 'La comunidad elegida no existe.');

        foreach (['Comercial', 'Encargado de almacén'] as $rol) {
            Sanctum::actingAs($this->usuarios[$rol]);
            $this->getJson('/api/clima/riesgo-tizon/resumen')->assertForbidden();
            $this->getJson('/api/clima/actual')->assertForbidden();
        }
    }
}
