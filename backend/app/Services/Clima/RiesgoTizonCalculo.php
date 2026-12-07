<?php

namespace App\Services\Clima;

use Carbon\Carbon;

/**
 * Cálculo puro (sin red ni base de datos) del riesgo diario de tizón tardío a partir del
 * pronóstico horario. Umbrales en config/riesgo_tizon.php.
 */
class RiesgoTizonCalculo
{
    private const DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

    /**
     * @param  array<int,string>  $horas  ISO local (AAAA-MM-DDTHH:MM)
     * @param  array<int,float|null>  $temperaturas
     * @param  array<int,float|null>  $humedades
     * @return array<int,array> un elemento por día, en orden
     */
    public function evaluar(array $horas, array $temperaturas, array $humedades): array
    {
        $c = config('riesgo_tizon');
        $porDia = [];

        foreach ($horas as $i => $hora) {
            $t = $temperaturas[$i] ?? null;
            $h = $humedades[$i] ?? null;

            if ($t === null || $h === null) {
                continue;
            }

            $fecha = substr((string) $hora, 0, 10);
            $porDia[$fecha]['t'][] = (float) $t;
            $porDia[$fecha]['h'][] = (float) $h;
        }

        $dias = [];

        foreach ($porDia as $fecha => $d) {
            $completo = count($d['t']) >= $c['horas_minimas_por_dia'];
            $tmin = $completo ? min($d['t']) : null;
            $horasHumedas = $completo ? count(array_filter($d['h'], fn ($x) => $x >= $c['humedad'])) : null;
            $cumple = $completo && $tmin >= $c['temperatura_minima'] && $horasHumedas >= $c['horas_humedad'];
            $casi = $completo && ! $cumple
                && $tmin >= $c['temperatura_minima'] - $c['margen_temperatura']
                && $horasHumedas >= $c['horas_humedad'] - $c['margen_horas'];

            $dias[] = [
                'fecha' => $fecha,
                'dia' => self::DIAS[Carbon::parse($fecha)->dayOfWeek],
                'temperatura_minima' => $tmin === null ? null : round($tmin, 1),
                'temperatura_maxima' => $completo ? round(max($d['t']), 1) : null,
                'horas_humedad' => $horasHumedas,
                'cumple' => $cumple,
                'casi' => $casi,
                'nivel' => $completo ? 'Bajo' : null,
            ];
        }

        // Alto: dos días seguidos que cumplen (se marcan ambos). Medio: un día que cumple solo, o casi cumple.
        foreach ($dias as $i => $dia) {
            if ($dia['nivel'] === null) {
                continue;
            }

            $vecinoCumple = ($dias[$i - 1]['cumple'] ?? false) || ($dias[$i + 1]['cumple'] ?? false);

            $dias[$i]['nivel'] = match (true) {
                $dia['cumple'] && $vecinoCumple => 'Alto',
                $dia['cumple'] || $dia['casi'] => 'Medio',
                default => 'Bajo',
            };
        }

        return $dias;
    }

    /** Nivel más alto de una lista (Alto > Medio > Bajo; null si no hay ninguno). */
    public static function maximo(array $niveles): ?string
    {
        $peso = ['Bajo' => 1, 'Medio' => 2, 'Alto' => 3];
        $max = null;

        foreach ($niveles as $n) {
            if ($n !== null && ($max === null || $peso[$n] > $peso[$max])) {
                $max = $n;
            }
        }

        return $max;
    }

    public static function umbrales(): array
    {
        $c = config('riesgo_tizon');

        return [
            'temperatura_minima' => $c['temperatura_minima'],
            'horas_humedad' => $c['horas_humedad'],
            'humedad' => $c['humedad'],
            'margen_temperatura' => $c['margen_temperatura'],
            'margen_horas' => $c['margen_horas'],
            'criterio' => 'Hutton',
        ];
    }
}
