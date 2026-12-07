<?php

namespace App\Services\Clima;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pronóstico de Open-Meteo (gratis, sin clave) para las comunidades con parcelas activas y riesgo
 * de tizón tardío por día. Una sola llamada para todas las comunidades, guardada 3 horas en caché.
 * Solo se envían las coordenadas de las comunidades. Si el servicio falla, «disponible» es false
 * y nunca se responde con error 500.
 */
class ClimaService
{
    public function __construct(private readonly RiesgoTizonCalculo $calculo) {}

    /** Comunidades activas con coordenadas y al menos una parcela activa. */
    public function comunidades(): Collection
    {
        return DB::table('comunidades as c')
            ->where('c.activo', true)
            ->whereNotNull('c.latitud')
            ->whereNotNull('c.longitud')
            ->whereExists(fn ($q) => $q->from('productores as p')
                ->join('parcelas as pa', 'pa.id_productor', '=', 'p.id')
                ->whereColumn('p.id_comunidad', 'c.id')
                ->where('pa.estado', 'Activa'))
            ->orderBy('c.nombre_comunidad')
            ->get(['c.id', 'c.nombre_comunidad', 'c.municipio', 'c.latitud', 'c.longitud', 'c.altitud_msnm']);
    }

    /**
     * Pronóstico crudo por comunidad: [id => ['horas'=>[], 'temperaturas'=>[], 'humedades'=>[], 'actual'=>[]]].
     * null si Open-Meteo no respondió.
     */
    public function pronosticos(Collection $comunidades): ?array
    {
        if ($comunidades->isEmpty()) {
            return [];
        }

        $c = config('riesgo_tizon');
        $lat = $comunidades->map(fn ($x) => round((float) $x->latitud, 4))->implode(',');
        $lon = $comunidades->map(fn ($x) => round((float) $x->longitud, 4))->implode(',');
        // Altitud registrada de cada comunidad: Open-Meteo corrige la temperatura a esa altura
        // («nan» = usa la del modelo de terreno). En el altiplano esto cambia la mínima varios grados.
        $alt = $comunidades->map(fn ($x) => $x->altitud_msnm ? (int) $x->altitud_msnm : 'nan')->implode(',');
        $clave = 'clima:open-meteo:'.md5($lat.'|'.$lon.'|'.$alt.'|'.$c['dias']);

        if (($guardado = Cache::get($clave)) !== null) {
            return $guardado;
        }

        try {
            $respuesta = Http::timeout($c['timeout_segundos'])
                ->when($c['ca_bundle'] ?? null, fn ($h, $ruta) => $h->withOptions(['verify' => $ruta]))
                ->acceptJson()
                ->get($c['url'], [
                    'latitude' => $lat,
                    'longitude' => $lon,
                    'elevation' => $alt,
                    'hourly' => 'temperature_2m,relative_humidity_2m',
                    'current' => 'temperature_2m,relative_humidity_2m,weather_code',
                    'timezone' => $c['zona_horaria'],
                    'forecast_days' => $c['dias'],
                ]);

            if (! $respuesta->successful()) {
                Log::warning('Open-Meteo respondió '.$respuesta->status());

                return null;
            }

            $datos = $respuesta->json();
            // Con una sola ubicación Open-Meteo devuelve un objeto; con varias, una lista.
            $lista = array_is_list($datos) ? $datos : [$datos];

            if (count($lista) !== $comunidades->count()) {
                Log::warning('Open-Meteo devolvió '.count($lista).' ubicaciones para '.$comunidades->count().' comunidades');

                return null;
            }

            $porComunidad = [];

            foreach ($comunidades->values() as $i => $comunidad) {
                $u = $lista[$i];
                $porComunidad[$comunidad->id] = [
                    'horas' => $u['hourly']['time'] ?? [],
                    'temperaturas' => $u['hourly']['temperature_2m'] ?? [],
                    'humedades' => $u['hourly']['relative_humidity_2m'] ?? [],
                    'actual' => [
                        'temperatura' => $u['current']['temperature_2m'] ?? null,
                        'humedad' => $u['current']['relative_humidity_2m'] ?? null,
                        'codigo' => $u['current']['weather_code'] ?? null,
                        'hora' => $u['current']['time'] ?? null,
                    ],
                ];
            }

            Cache::put($clave, $porComunidad, now()->addHours($c['cache_horas']));

            return $porComunidad;
        } catch (Throwable $e) {
            Log::warning('Open-Meteo no disponible: '.$e->getMessage());

            return null;
        }
    }

    /** Riesgo de 7 días de una comunidad. */
    public function riesgoComunidad(int $idComunidad): array
    {
        $comunidades = $this->comunidades();
        $comunidad = $comunidades->firstWhere('id', $idComunidad);

        if (! $comunidad) {
            return ['disponible' => false, 'motivo' => 'La comunidad no tiene coordenadas o no tiene parcelas activas.'];
        }

        $todos = $this->pronosticos($comunidades);

        if ($todos === null) {
            return $this->noDisponible();
        }

        $p = $todos[$comunidad->id];

        return [
            'disponible' => true,
            'comunidad' => ['id' => $comunidad->id, 'nombre' => $comunidad->nombre_comunidad],
            'dias' => $this->calculo->evaluar($p['horas'], $p['temperaturas'], $p['humedades']),
            'umbrales' => RiesgoTizonCalculo::umbrales(),
            'referencial' => true,
        ];
    }

    /**
     * Resumen para el Inicio y los mapas: por comunidad, los 7 días, el máximo de los próximos 3
     * y cuántas parcelas y cultivos activos tiene; y por día, el peor nivel entre comunidades.
     */
    public function resumen(): array
    {
        $comunidades = $this->comunidades();
        $todos = $this->pronosticos($comunidades);

        if ($todos === null) {
            return $this->noDisponible();
        }

        $expuestos = DB::table('comunidades as c')
            ->join('productores as p', 'p.id_comunidad', '=', 'c.id')
            ->join('parcelas as pa', 'pa.id_productor', '=', 'p.id')
            ->leftJoin('cultivo_variedades as cv', fn ($j) => $j->on('cv.id_parcela', '=', 'pa.id')->where('cv.estado', 'Activo'))
            ->leftJoin('etapas_fenologicas as e', 'e.id', '=', 'cv.id_etapa_fenologica')
            ->where('pa.estado', 'Activa')
            ->groupBy('c.id')
            ->selectRaw("c.id, count(distinct pa.id) as parcelas, count(distinct cv.id) as cultivos, count(distinct case when e.nombre ilike '%flor%' then cv.id end) as en_floracion")
            ->get()
            ->keyBy('id');

        $filas = $comunidades->map(function ($c) use ($todos, $expuestos) {
            $p = $todos[$c->id];
            $dias = $this->calculo->evaluar($p['horas'], $p['temperaturas'], $p['humedades']);
            $e = $expuestos[$c->id] ?? null;

            return [
                'id' => $c->id,
                'nombre' => $c->nombre_comunidad,
                'municipio' => $c->municipio,
                'dias' => $dias,
                'maximo_3_dias' => RiesgoTizonCalculo::maximo(array_column(array_slice($dias, 0, 3), 'nivel')),
                'parcelas_activas' => (int) ($e->parcelas ?? 0),
                'cultivos_activos' => (int) ($e->cultivos ?? 0),
                'en_floracion' => (int) ($e->en_floracion ?? 0),
            ];
        })->values();

        // Por día: el peor nivel y cuántas comunidades están en Alto/Medio.
        $fechas = $filas->flatMap(fn ($f) => array_column($f['dias'], 'fecha'))->unique()->sort()->values();
        $porDia = $fechas->map(function ($fecha) use ($filas) {
            $delDia = $filas->map(fn ($f) => collect($f['dias'])->firstWhere('fecha', $fecha))->filter();
            $niveles = $delDia->pluck('nivel')->all();

            return [
                'fecha' => $fecha,
                'dia' => $delDia->first()['dia'] ?? null,
                'nivel' => RiesgoTizonCalculo::maximo($niveles),
                'comunidades_alto' => count(array_filter($niveles, fn ($n) => $n === 'Alto')),
                'comunidades_medio' => count(array_filter($niveles, fn ($n) => $n === 'Medio')),
                'horas_humedad_max' => $delDia->pluck('horas_humedad')->filter(fn ($x) => $x !== null)->max(),
                'temperatura_minima_max' => $delDia->pluck('temperatura_minima')->filter(fn ($x) => $x !== null)->max(),
            ];
        })->values();

        return [
            'disponible' => true,
            'umbrales' => RiesgoTizonCalculo::umbrales(),
            'referencial' => true,
            'dias' => $porDia->all(),
            'comunidades' => $filas->all(),
        ];
    }

    /** Clima actual de la comunidad con más parcelas activas (barra superior). */
    public function actual(): array
    {
        $comunidades = $this->comunidades();

        if ($comunidades->isEmpty()) {
            return ['disponible' => false, 'motivo' => 'No hay comunidades con coordenadas y parcelas activas.'];
        }

        $principal = DB::table('parcelas as pa')
            ->join('productores as p', 'p.id', '=', 'pa.id_productor')
            ->where('pa.estado', 'Activa')
            ->whereIn('p.id_comunidad', $comunidades->pluck('id'))
            ->groupBy('p.id_comunidad')
            ->orderByRaw('count(*) desc')
            ->value('p.id_comunidad');

        $todos = $this->pronosticos($comunidades);

        if ($todos === null) {
            return $this->noDisponible();
        }

        $c = $comunidades->firstWhere('id', $principal) ?? $comunidades->first();

        return ['disponible' => true, 'comunidad' => ['id' => $c->id, 'nombre' => $c->nombre_comunidad], ...$todos[$c->id]['actual']];
    }

    private function noDisponible(): array
    {
        return [
            'disponible' => false,
            'motivo' => 'El pronóstico del clima no está disponible en este momento (sin conexión con Open-Meteo). Intenta más tarde.',
        ];
    }
}
