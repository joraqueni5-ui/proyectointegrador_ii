<?php

namespace App\Http\Controllers\Comercial;

use App\Http\Controllers\Controller;
use App\Models\Alerta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * B9 (solo lectura): sugerencias para una venta o cotización a partir de las alertas abiertas
 * de las parcelas del productor y de los productos recomendados para cada enfermedad.
 * Solo expone la enfermedad, la parcela y los productos: no el detalle de la alerta.
 */
class SugerenciaComercialController extends Controller
{
    public function index(Request $request)
    {
        $this->checkPermiso($request, ['gestionar_ventas', 'gestionar_cotizaciones']);

        $datos = $request->validate([
            'id_productor' => ['required', 'integer', 'exists:productores,id'],
        ], [
            'id_productor.required' => 'Indica el productor.',
            'id_productor.exists' => 'El productor no existe.',
        ]);

        $alertas = Alerta::query()
            ->join('diagnosticos_cnn as d', 'd.id', '=', 'alertas.id_diagnostico')
            ->join('inspecciones as i', 'i.id', '=', 'd.id_inspeccion')
            ->join('parcelas as p', 'p.id', '=', 'i.id_parcela')
            ->join('enfermedades as e', 'e.id', '=', 'd.id_enfermedad')
            ->where('p.id_productor', $datos['id_productor'])
            ->whereNotIn('alertas.estado_seguimiento', ['Resuelta', 'Descartada'])
            ->orderByDesc('alertas.puntaje_prioridad')
            ->orderByDesc('alertas.id')
            ->limit(10)
            ->get([
                'alertas.id', 'alertas.puntaje_prioridad', 'e.id as id_enfermedad', 'e.nombre_comun',
                'p.id as id_parcela', 'p.nombre_referencial', 'p.codigo_parcela',
            ]);

        $productos = DB::table('enfermedad_producto_recomendados as r')
            ->join('productos as pr', 'pr.id', '=', 'r.id_producto')
            ->whereIn('r.id_enfermedad', $alertas->pluck('id_enfermedad')->unique())
            ->where('r.activo', true)
            ->where('pr.activo', true)
            ->orderBy('r.prioridad')
            ->get(['r.id_enfermedad', 'pr.id', 'pr.nombre_producto', 'pr.unidad_medida', 'pr.precio_unitario', 'r.dosis_recomendada', 'r.prioridad'])
            ->groupBy('id_enfermedad');

        return response()->json($alertas->map(fn ($a) => [
            'id_alerta' => $a->id,
            'puntaje' => $a->puntaje_prioridad,
            'enfermedad' => ['id' => $a->id_enfermedad, 'nombre_comun' => $a->nombre_comun],
            'parcela' => [
                'id' => $a->id_parcela,
                'nombre' => trim((string) $a->nombre_referencial) !== '' ? trim($a->nombre_referencial) : $a->codigo_parcela,
            ],
            'productos' => ($productos[$a->id_enfermedad] ?? collect())->map(fn ($p) => [
                'id' => $p->id,
                'nombre_producto' => $p->nombre_producto,
                'unidad_medida' => $p->unidad_medida,
                'precio_unitario' => (float) $p->precio_unitario,
                'dosis_recomendada' => $p->dosis_recomendada,
            ])->values(),
        ])->values());
    }
}
