<?php

namespace App\Services;

use App\Models\Alerta;
use App\Models\Parcela;
use App\Models\User;
use App\Support\Campana;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Inicio (B2): encabezado, indicadores con su serie de 8 semanas y la lista «Para hoy».
 * Cada bloque solo se calcula y se devuelve si el usuario tiene el permiso de ese dato.
 * Consultas fijas: el número de consultas no depende de cuántos registros haya.
 */
class DashboardInicioService
{
    private const SEMANAS = 8;

    public function calcular(User $usuario, string $periodo): array
    {
        [$desde, $hasta, $antesDesde, $antesHasta, $etiqueta] = $this->rango($periodo);
        $puede = fn (array $permisos) => $usuario->tieneAlgunoDeEstosPermisos($permisos);
        $semanas = $this->semanas();

        $kpis = [];
        $paraHoy = [];

        if ($puede(['gestionar_parcelas', 'ver_diagnosticos', 'ver_alertas'])) {
            $kpis['sanas'] = $this->sanas();
        }

        if ($puede(['ver_inspecciones'])) {
            $kpis['visitas'] = $this->visitas($desde, $hasta, $semanas);
        }

        if ($puede(['ver_diagnosticos'])) {
            $kpis['aciertos'] = $this->aciertos($desde, $hasta, $semanas);
        }

        if ($puede(['gestionar_ventas'])) {
            $kpis['ventas'] = $this->ventas($desde, $hasta, $antesDesde, $antesHasta, $semanas);
        }

        if ($puede(['ver_alertas'])) {
            $paraHoy['alertas'] = $this->alertas();
        }

        if ($puede(['validar_diagnosticos'])) {
            $paraHoy['validar'] = DB::table('diagnosticos_cnn')->where('estado_validacion', 'Pendiente')->count();
        }

        if ($puede(['gestionar_cotizaciones'])) {
            $paraHoy['cotizaciones'] = DB::table('cotizaciones')->where('estado', 'Pendiente')->count();
        }

        if ($puede(['ver_alertas_stock', 'ver_inventario'])) {
            $paraHoy['stock_bajo'] = DB::table('inventarios as i')
                ->join('productos as p', 'p.id', '=', 'i.id_producto')
                ->where('p.activo', true)
                // Misma definición que Inventario → Alertas de stock: sin stock o en el mínimo o por debajo.
                ->where(fn ($q) => $q->where('i.stock_actual', '<=', 0)->orWhere(fn ($m) => $m->where('i.stock_minimo', '>', 0)->whereColumn('i.stock_actual', '<=', 'i.stock_minimo')))
                ->count();
        }

        return [
            'periodo' => ['clave' => $periodo, 'etiqueta' => $etiqueta, 'desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString()],
            'encabezado' => $this->encabezado(),
            'kpis' => $kpis,
            'para_hoy' => $paraHoy,
            'semanas' => array_map(fn (Carbon $s) => $s->toDateString(), $semanas),
        ];
    }

    /** @return array{0:Carbon,1:Carbon,2:Carbon,3:Carbon,4:string} periodo actual, anterior y etiqueta */
    private function rango(string $periodo): array
    {
        $hoy = now()->startOfDay();

        return match ($periodo) {
            'mes' => [$hoy->copy()->startOfMonth(), $hoy->copy()->endOfMonth(), $hoy->copy()->subMonthNoOverflow()->startOfMonth(), $hoy->copy()->subMonthNoOverflow()->endOfMonth(), 'este mes'],
            'campana' => [
                Campana::inicioDe($hoy), Campana::finDe($hoy),
                Campana::inicioDe($hoy)->subYear(), Campana::finDe($hoy)->subYear(),
                'campaña '.Campana::etiquetaDe($hoy),
            ],
            default => [$hoy->copy()->startOfWeek(), $hoy->copy()->endOfWeek(), $hoy->copy()->subWeek()->startOfWeek(), $hoy->copy()->subWeek()->endOfWeek(), 'esta semana'],
        };
    }

    /** Lunes de las últimas 8 semanas, de la más antigua a la actual. @return Carbon[] */
    private function semanas(): array
    {
        $actual = now()->startOfWeek()->startOfDay();

        return array_map(fn ($k) => $actual->copy()->subWeeks($k), range(self::SEMANAS - 1, 0));
    }

    /** Agrupa por semana (lunes) y rellena con ceros las semanas sin datos. */
    private function serie(array $semanas, iterable $filas, array $campos): array
    {
        $porSemana = [];

        foreach ($filas as $f) {
            $porSemana[substr((string) $f->semana, 0, 10)] = $f;
        }

        return array_map(function (Carbon $s) use ($porSemana, $campos) {
            $f = $porSemana[$s->toDateString()] ?? null;
            $punto = ['semana' => $s->toDateString()];

            foreach ($campos as $campo) {
                $punto[$campo] = $f ? (float) $f->{$campo} : 0;
            }

            return $punto;
        }, $semanas);
    }

    private function encabezado(): array
    {
        $parcelas = DB::table('parcelas as p')
            ->join('productores as pr', 'pr.id', '=', 'p.id_productor')
            ->where('p.estado', 'Activa')
            ->selectRaw('count(*) as parcelas, count(distinct pr.id_comunidad) as comunidades')
            ->first();

        return [
            'campana' => Campana::etiquetaDe(),
            'parcelas_activas' => (int) $parcelas->parcelas,
            'comunidades' => (int) $parcelas->comunidades,
        ];
    }

    /** % de parcelas sanas hoy (sobre las que no están en descanso). Sin serie: no hay historial semanal. */
    private function sanas(): array
    {
        $conteo = ['sana' => 0, 'alerta' => 0, 'sin_visita' => 0, 'descanso' => 0];

        foreach (Parcela::query()->conResumenSanitario()->get() as $p) {
            $conteo[$p->estado_sanitario ?? 'sin_visita']++;
        }

        $enUso = $conteo['sana'] + $conteo['alerta'] + $conteo['sin_visita'];

        return [
            'pct' => $enUso ? round($conteo['sana'] / $enUso * 100, 1) : null,
            'sanas' => $conteo['sana'],
            'en_uso' => $enUso,
            'conteo' => $conteo,
        ];
    }

    private function visitas(Carbon $desde, Carbon $hasta, array $semanas): array
    {
        $hechas = ['Completada', 'Validada'];
        $base = fn () => DB::table('inspecciones')->where('estado', '<>', 'Cancelada');

        $periodo = $base()
            ->whereBetween('fecha_visita', [$desde->toDateString(), $hasta->toDateString()])
            ->selectRaw("count(*) as programadas, sum(case when estado in ('Completada','Validada') then 1 else 0 end) as hechas")
            ->first();

        $filas = $base()
            ->where('fecha_visita', '>=', $semanas[0]->toDateString())
            ->groupByRaw("date_trunc('week', fecha_visita)")
            ->selectRaw("date_trunc('week', fecha_visita) as semana, count(*) as programadas, sum(case when estado in ('".implode("','", $hechas)."') then 1 else 0 end) as hechas")
            ->get();

        return [
            'hechas' => (int) $periodo->hechas,
            'programadas' => (int) $periodo->programadas,
            'serie' => $this->serie($semanas, $filas, ['hechas', 'programadas']),
        ];
    }

    /** Diagnósticos de la CNN validados (confirmados o corregidos) y cuántos confirmó el agrónomo. */
    private function aciertos(Carbon $desde, Carbon $hasta, array $semanas): array
    {
        $base = fn () => DB::table('diagnosticos_cnn')
            ->whereIn('estado_validacion', ['Confirmado', 'Corregido'])
            ->whereNotNull('top3_predicciones')
            ->whereRaw("top3_predicciones::text not in ('[]', 'null', '')");

        $periodo = $base()
            ->whereBetween('fecha_validacion', [$desde->copy()->startOfDay(), $hasta->copy()->endOfDay()])
            ->selectRaw("count(*) as validados, sum(case when estado_validacion = 'Confirmado' then 1 else 0 end) as confirmados")
            ->first();

        $filas = $base()
            ->where('fecha_validacion', '>=', $semanas[0])
            ->groupByRaw("date_trunc('week', fecha_validacion)")
            ->selectRaw("date_trunc('week', fecha_validacion) as semana, count(*) as validados, sum(case when estado_validacion = 'Confirmado' then 1 else 0 end) as confirmados")
            ->get();

        $validados = (int) $periodo->validados;

        return [
            'confirmados' => (int) $periodo->confirmados,
            'validados' => $validados,
            'pct' => $validados ? round($periodo->confirmados / $validados * 100, 1) : null,
            'serie' => $this->serie($semanas, $filas, ['confirmados', 'validados']),
        ];
    }

    private function ventas(Carbon $desde, Carbon $hasta, Carbon $antesDesde, Carbon $antesHasta, array $semanas): array
    {
        $base = fn () => DB::table('facturas')->where('estado', '<>', 'Anulada');
        $suma = fn (Carbon $a, Carbon $b) => (float) $base()->whereBetween('fecha_emision', [$a->toDateString(), $b->toDateString()])->sum('monto_total');

        $total = $suma($desde, $hasta);
        $anterior = $suma($antesDesde, $antesHasta);

        $filas = $base()
            ->where('fecha_emision', '>=', $semanas[0]->toDateString())
            ->groupByRaw("date_trunc('week', fecha_emision)")
            ->selectRaw("date_trunc('week', fecha_emision) as semana, sum(monto_total) as total")
            ->get();

        return [
            'total_bs' => round($total, 2),
            'anterior_bs' => round($anterior, 2),
            'variacion_pct' => $anterior > 0 ? round(($total - $anterior) / $anterior * 100, 1) : null,
            'serie' => $this->serie($semanas, $filas, ['total']),
        ];
    }

    /** Las 5 alertas activas de mayor prioridad y el total de activas. */
    private function alertas(): array
    {
        $activas = Alerta::query()->where('estado', 'Activa');

        $top = (clone $activas)
            ->with(['diagnostico:id,id_inspeccion', 'diagnostico.inspeccion:id,id_parcela', 'diagnostico.inspeccion.parcela:id,codigo_parcela,nombre_referencial'])
            ->orderByDesc('puntaje_prioridad')
            ->orderByDesc('fecha_emision')
            ->limit(5)
            ->get(['id', 'id_diagnostico', 'titulo', 'nivel_riesgo', 'puntaje_prioridad', 'fecha_emision', 'estado_seguimiento', 'proxima_revision']);

        return [
            'total' => (clone $activas)->count(),
            'atrasadas' => (clone $activas)->whereNotIn('estado_seguimiento', ['Resuelta', 'Descartada'])
                ->where('proxima_revision', '<', \App\Support\Fecha::hoy())->count(),
            'items' => $top->map(fn ($a) => [
                'id' => $a->id,
                'titulo' => $a->titulo,
                'nivel' => $a->nivel_riesgo,
                'puntaje' => $a->puntaje_prioridad,
                'fecha' => substr((string) $a->fecha_emision, 0, 10),
                'seguimiento' => $a->estado_seguimiento,
                'dias_atraso' => $a->dias_atraso,
                'parcela' => $a->diagnostico?->inspeccion?->parcela?->nombre_visible,
                'codigo_parcela' => $a->diagnostico?->inspeccion?->parcela?->codigo_parcela,
            ])->values()->all(),
        ];
    }
}
