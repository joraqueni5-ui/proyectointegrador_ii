<?php

namespace App\Services\Comercial;

use App\Models\Inventario;
use App\Models\Movimiento;
use App\Models\Producto;
use App\Support\Fecha;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class InventarioService
{
    public const DIAS_POR_VENCER = 60;

    public function dashboard(): array
    {
        $inventarios = Inventario::with('producto', 'almacen')->get();

        $movimientosMes = Movimiento::whereMonth('fecha_movimiento', now()->month)
            ->whereYear('fecha_movimiento', now()->year)
            ->count();

        $semillas = $inventarios->filter(
            fn ($i) => $i->producto && $i->producto->categoria === 'Semilla'
        );

        $bioinsumos = $inventarios->filter(
            fn ($i) => $i->producto && $i->producto->categoria === 'Bioinsumo'
        );

        $alertas = count($this->alertasStock());

        return [
            'kpis' => [
                'stock_semillas_kg' => $semillas->sum('stock_actual'),
                'total_bioinsumos' => $bioinsumos->count(),
                'alertas_stock' => $alertas,
                'movimientos_mes' => $movimientosMes,
            ],
            'semillas' => $semillas->map(fn ($i) => $this->formatInventario($i))->values(),
            'bioinsumos' => $bioinsumos->map(fn ($i) => $this->formatInventario($i))->values(),
        ];
    }

    public function listarInventario(int $perPage = 20): LengthAwarePaginator
    {
        return Inventario::with([
            'producto:id,codigo_producto,nombre_producto,categoria,unidad_medida,stock_minimo',
            'almacen:id,nombre_almacen',
        ])
            ->orderBy('ultima_actualizacion', 'desc')
            ->paginate($perPage)
            // Cada fila ya trae su stock_actual: no se recalcula el stock total del producto por fila.
            ->through(fn ($i) => tap($i, fn ($x) => $x->producto?->makeHidden('stock_total')));
    }

    public function alertasStock(): array
    {
        $alertas = collect();

        $inventarios = Inventario::with([
            'producto:id,codigo_producto,nombre_producto,categoria,unidad_medida,stock_minimo,activo',
            'almacen:id,nombre_almacen',
        ])
            ->whereHas('producto', function ($q) {
                $q->where('activo', true);
            })
            ->get();

        foreach ($inventarios as $inventario) {
            $stockActual = (float) $inventario->stock_actual;
            $stockMinimo = (float) $inventario->stock_minimo;

            $debeAlertar = match (true) {
                $stockActual <= 0 => true,
                $stockMinimo > 0 && $stockActual <= $stockMinimo => true,
                $stockMinimo > 0 && $stockActual <= ($stockMinimo * 1.3) => true,
                default => false,
            };

            $vencimiento = $this->estadoVencimiento($inventario);

            if ($debeAlertar || ($stockActual > 0 && $vencimiento)) {
                $alertas->push($this->formatInventario($inventario));
            }
        }

        $productosSinInventario = Producto::query()
            ->where('activo', true)
            ->doesntHave('inventarios')
            ->get();

        foreach ($productosSinInventario as $producto) {
            $alertas->push([
                'id' => 'producto-'.$producto->id,
                'producto' => [
                    'id' => $producto->id,
                    'codigo_producto' => $producto->codigo_producto,
                    'nombre_producto' => $producto->nombre_producto,
                    'categoria' => $producto->categoria,
                    'unidad_medida' => $producto->unidad_medida,
                    'stock_minimo' => (float) ($producto->stock_minimo ?? 0),
                ],
                'almacen' => null,
                'stock_actual' => 0,
                'stock_minimo' => (float) ($producto->stock_minimo ?? 0),
                'stock_maximo' => null,
                'porcentaje' => 0,
                'estado' => 'sin_stock',
                'ultima_actualizacion' => null,
            ]);
        }

        return $alertas->values()->toArray();
    }

    private function formatInventario(Inventario $i): array
    {
        $stockMaximo = (float) ($i->stock_maximo ?? 0);

        $porcentaje = $stockMaximo > 0
            ? round(((float) $i->stock_actual / $stockMaximo) * 100, 1)
            : 0;

        $estado = match (true) {
            (float) $i->stock_actual <= 0 => 'sin_stock',
            (float) $i->stock_actual <= (float) $i->stock_minimo => 'bajo_minimo',
            (float) $i->stock_actual <= ((float) $i->stock_minimo * 1.3) => 'alerta',
            default => 'normal',
        };

        return [
            'id' => $i->id,
            'producto' => $i->producto,
            'almacen' => $i->almacen,
            'stock_actual' => (float) $i->stock_actual,
            'stock_minimo' => (float) $i->stock_minimo,
            'stock_maximo' => $i->stock_maximo ? (float) $i->stock_maximo : null,
            'porcentaje' => $porcentaje,
            'estado' => $estado,
            'fecha_vencimiento' => $i->fecha_vencimiento?->toDateString(),
            'vencimiento' => $this->estadoVencimiento($i),
            'ultima_actualizacion' => $i->ultima_actualizacion,
        ];
    }

    /** 'vencido' (fecha anterior a hoy), 'por_vencer' (60 días o menos) o null. Sin stock no hay alerta. */
    private function estadoVencimiento(Inventario $i): ?string
    {
        if (! $i->fecha_vencimiento || (float) $i->stock_actual <= 0) {
            return null;
        }

        $hoy = Fecha::hoy();
        $fecha = $i->fecha_vencimiento->toDateString();

        if ($fecha < $hoy) {
            return 'vencido';
        }

        return $fecha <= Fecha::ahora()->addDays(self::DIAS_POR_VENCER)->toDateString() ? 'por_vencer' : null;
    }

    /**
     * Resumen de stock (B8, solo lectura): 3 indicadores y la tabla completa (consultas fijas).
     * «Recomendados por alertas activas» cruza las alertas abiertas con los productos recomendados
     * para la enfermedad de cada una.
     */
    public function resumenStock(): array
    {
        $filas = Inventario::with([
            'producto:id,codigo_producto,nombre_producto,categoria,unidad_medida,precio_unitario,stock_minimo,activo',
            'almacen:id,nombre_almacen,estado',
        ])
            ->whereHas('producto', fn ($q) => $q->where('activo', true))
            ->get()
            ->map(function ($i) {
                $i->producto?->makeHidden('stock_total');

                return $this->formatInventario($i);
            });

        $bajo = $filas->filter(fn ($f) => in_array($f['estado'], ['sin_stock', 'bajo_minimo'], true));

        $enfermedadesConAlerta = DB::table('alertas')
            ->join('diagnosticos_cnn', 'diagnosticos_cnn.id', '=', 'alertas.id_diagnostico')
            ->join('enfermedades', 'enfermedades.id', '=', 'diagnosticos_cnn.id_enfermedad')
            ->whereNotIn('alertas.estado_seguimiento', ['Resuelta', 'Descartada'])
            ->groupBy('enfermedades.id', 'enfermedades.nombre_comun')
            ->selectRaw('enfermedades.id, enfermedades.nombre_comun, count(*) as alertas')
            ->get();

        $recomendados = DB::table('enfermedad_producto_recomendados as r')
            ->join('productos as p', 'p.id', '=', 'r.id_producto')
            ->whereIn('r.id_enfermedad', $enfermedadesConAlerta->pluck('id'))
            ->where('p.activo', true)
            ->select('p.id', 'p.nombre_producto', 'r.id_enfermedad')
            ->get()
            ->groupBy('id')
            ->map(function ($grupo) use ($enfermedadesConAlerta, $filas) {
                $id = $grupo->first()->id;
                $enf = $enfermedadesConAlerta->whereIn('id', $grupo->pluck('id_enfermedad'));

                return [
                    'id' => $id,
                    'nombre_producto' => $grupo->first()->nombre_producto,
                    'enfermedades' => $enf->pluck('nombre_comun')->values(),
                    'alertas' => (int) $enf->sum('alertas'),
                    'stock_total' => (float) $filas->where('producto.id', $id)->sum('stock_actual'),
                ];
            })
            ->sortByDesc('alertas')
            ->values();

        return [
            'hoy' => Fecha::hoy(),
            'dias_por_vencer' => self::DIAS_POR_VENCER,
            'kpis' => [
                'bajo_minimo' => [
                    'total' => $bajo->count(),
                    'productos' => $bajo->pluck('producto.nombre_producto')->unique()->take(5)->values(),
                ],
                'por_vencer' => ['total' => $filas->where('vencimiento', 'por_vencer')->count()],
                'vencidos' => ['total' => $filas->where('vencimiento', 'vencido')->count()],
                'recomendados' => ['total' => $recomendados->count(), 'productos' => $recomendados],
            ],
            'filas' => $filas->sortBy(fn ($f) => sprintf('%d-%s', ['sin_stock' => 0, 'bajo_minimo' => 1, 'alerta' => 2, 'normal' => 3][$f['estado']] ?? 4, mb_strtolower($f['producto']['nombre_producto'] ?? '')))->values(),
        ];
    }
}
