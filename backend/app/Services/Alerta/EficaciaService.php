<?php

namespace App\Services\Alerta;

use App\Models\Alerta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Eficacia de los tratamientos, calculada desde las aplicaciones y la bitácora de cada alerta. */
class EficaciaService
{
    public function generar(array $filtros = []): array
    {
        $alertas = $this->alertas($filtros)->map(fn (Alerta $a) => $this->medir($a));
        $tratadas = $alertas->where('tratada', true);

        $filas = $tratadas->flatMap(fn ($m) => array_map(fn ($p) => $m + ['producto' => $p], $m['productos']))
            ->groupBy('producto')
            ->map(fn (Collection $g, string $producto) => [
                $producto,
                $g->count(),
                $this->promedio($g->pluck('reduccion'), ' puntos'),
                $this->promedio($g->pluck('dias'), ' días'),
                $this->porcentaje($g->where('cerrada', true), 'reincidente'),
            ])
            ->sortByDesc(fn ($fila) => $fila[1])
            ->values()
            ->all();

        $resueltas = $alertas->where('resuelta', true);

        return [
            'titulo' => 'Eficacia de los tratamientos',
            'tipo' => 'fitosanitario_eficacia',
            'resumen' => [
                'alertas_tratadas' => $tratadas->count(),
                'tiempo_medio_resolucion' => $this->promedio($resueltas->pluck('dias'), ' días'),
                'resueltas_a_tiempo' => $this->porcentaje($resueltas->whereNotNull('a_tiempo'), 'a_tiempo'),
                'cerradas_sin_evidencia' => $this->porcentaje($resueltas->where('con_bitacora', true), 'sin_evidencia'),
                'reincidencia' => $this->porcentaje($alertas->where('cerrada', true), 'reincidente'),
            ],
            'columnas' => ['Producto', 'Alertas tratadas', 'Reducción promedio de la afectación', 'Días promedio hasta resolver', 'Reincidencia'],
            'filas' => $filas,
        ];
    }

    private function alertas(array $filtros): Collection
    {
        return Alerta::with([
            'aplicaciones.producto:id,nombre_producto',
            'seguimientos',
            'diagnostico.inspeccion:id,id_parcela,pct_plantas_afectadas',
        ])
            ->when($filtros['fecha_inicio'] ?? null, fn ($q, $f) => $q->whereDate('fecha_emision', '>=', $f))
            ->when($filtros['fecha_fin'] ?? null, fn ($q, $f) => $q->whereDate('fecha_emision', '<=', $f))
            ->when($filtros['id_enfermedad'] ?? null, fn ($q, $id) => $q->whereHas('diagnostico', fn ($d) => $d->where('id_enfermedad', $id)))
            ->when($filtros['id_productor'] ?? null, fn ($q, $id) => $q->whereHas('diagnostico.inspeccion.parcela', fn ($p) => $p->where('id_productor', $id)))
            ->get();
    }

    private function medir(Alerta $alerta): array
    {
        $hechas = $alerta->aplicaciones->whereNotNull('fecha_aplicacion');
        $resuelta = $alerta->estado_seguimiento === 'Resuelta';
        $reincidente = $alerta->seguimientos->contains(
            fn ($s) => $s->tipo === 'Estado' && str_starts_with((string) $s->observaciones, SeguimientoService::REINCIDENCIA)
        );

        $inicial = $alerta->diagnostico?->inspeccion?->pct_plantas_afectadas;
        $ultima = $alerta->seguimientos->where('tipo', 'Revision')->sortBy([['fecha', 'asc'], ['id', 'asc']])->last();
        $emision = $alerta->fecha_emision?->copy()->startOfDay();
        $cierre = $resuelta ? $alerta->fecha_resolucion?->copy()->startOfDay() : null;

        // A tiempo: resuelta dentro del plazo del control que seguía a la última aplicación planificada.
        $ultimaProgramada = $alerta->aplicaciones->max('fecha_programada');
        $limite = $ultimaProgramada
            ? Carbon::parse($ultimaProgramada)->addDays(config('agricola.dias_control') + config('agricola.dias_revision'))
            : null;

        return [
            'tratada' => $hechas->isNotEmpty(),
            'productos' => $hechas->map(fn ($a) => $a->producto?->nombre_producto)->filter()->unique()->values()->all(),
            'resuelta' => $resuelta,
            'reincidente' => $reincidente,
            'cerrada' => $resuelta || $reincidente,
            'reduccion' => $inicial !== null && $ultima ? (float) $inicial - (float) $ultima->pct_plantas_afectadas : null,
            'dias' => $emision && $cierre ? (int) $emision->diffInDays($cierre) : null,
            'a_tiempo' => $limite && $cierre ? $cierre->lte($limite->startOfDay()) : null,
            'con_bitacora' => $alerta->seguimientos->isNotEmpty(),
            'sin_evidencia' => $alerta->seguimientos->contains(
                fn ($s) => str_starts_with((string) $s->observaciones, SeguimientoService::SIN_EVIDENCIA)
            ),
        ];
    }

    private function promedio(Collection $valores, string $unidad): string
    {
        $validos = $valores->filter(fn ($v) => $v !== null);

        return $validos->isEmpty()
            ? '— (n = 0)'
            : $this->numero($validos->avg()).$unidad.' (n = '.$validos->count().')';
    }

    private function porcentaje(Collection $filas, string $campo): string
    {
        return $filas->isEmpty()
            ? '— (n = 0)'
            : $this->numero($filas->where($campo, true)->count() * 100 / $filas->count()).' % (n = '.$filas->count().')';
    }

    private function numero(float $valor): string
    {
        return rtrim(rtrim(number_format($valor, 1, ',', '.'), '0'), ',');
    }
}
