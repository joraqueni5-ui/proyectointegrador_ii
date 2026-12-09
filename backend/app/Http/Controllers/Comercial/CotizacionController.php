<?php

namespace App\Http\Controllers\Comercial;

use App\DTOs\Comercial\CotizacionDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Comercial\RechazarCotizacionRequest;
use App\Http\Requests\Comercial\StoreCotizacionRequest;
use App\Models\Cotizacion;
use App\Services\Comercial\CotizacionService;
use App\Support\Paginacion;
use Illuminate\Http\Request;

class CotizacionController extends Controller
{
    public function __construct(
        private readonly CotizacionService $service
    ) {}

    /** B9 (solo lectura): por aprobar, por vencer (7 días), vencidas y convertidas (total y del mes). */
    public function resumen(Request $request)
    {
        $this->checkPermiso($request, 'gestionar_cotizaciones');

        $hoy = \App\Support\Fecha::hoy();
        $en7 = \App\Support\Fecha::ahora()->addDays(7)->toDateString();
        $abiertas = fn () => \App\Models\Cotizacion::whereIn('estado', ['Pendiente', 'Aprobada']);

        return response()->json([
            'por_aprobar' => \App\Models\Cotizacion::where('estado', 'Pendiente')->count(),
            'por_vencer' => $abiertas()->whereNotNull('fecha_vencimiento')->whereBetween('fecha_vencimiento', [$hoy, $en7])->count(),
            'vencidas' => $abiertas()->whereNotNull('fecha_vencimiento')->where('fecha_vencimiento', '<', $hoy)->count(),
            'convertidas' => \App\Models\Cotizacion::where('estado', 'Convertida')->count(),
            'convertidas_mes' => \App\Models\Cotizacion::where('estado', 'Convertida')
                ->where('convertida_at', '>=', \App\Support\Fecha::ahora()->startOfMonth())->count(),
            'dias_validez' => (int) config('comercial.dias_validez_cotizacion', 15),
        ]);
    }

    public function index(Request $request)
    {
        $this->checkPermiso($request, 'gestionar_cotizaciones');

        return response()->json(
            $this->service->listar(
                busqueda: $request->query('busqueda', ''),
                estado: $request->query('estado'),
                perPage: Paginacion::porPagina($request->query('per_page')),
            )
        );
    }

    public function show(Request $request, Cotizacion $cotizacion)
    {
        $this->checkPermiso($request, 'gestionar_cotizaciones');

        return response()->json(
            $this->service->ver($cotizacion)
        );
    }

    public function store(StoreCotizacionRequest $request)
    {
        $this->checkPermiso($request, 'gestionar_cotizaciones');

        $data = $request->validated();
        $data['id_usuario'] = $request->user()->id;

        $dto = CotizacionDTO::fromRequest($data);

        return response()->json(
            $this->service->crear($dto),
            201
        );
    }

    public function aprobar(Request $request, Cotizacion $cotizacion)
    {
        $this->checkPermiso($request, 'gestionar_cotizaciones');

        return response()->json(
            $this->service->aprobar($cotizacion, $request->user()->id)
        );
    }

    public function rechazar(RechazarCotizacionRequest $request, Cotizacion $cotizacion)
    {
        $this->checkPermiso($request, 'gestionar_cotizaciones');

        return response()->json(
            $this->service->rechazar(
                $cotizacion,
                $request->user()->id,
                $request->validated()['motivo_rechazo']
            )
        );
    }

    public function anular(Request $request, Cotizacion $cotizacion)
    {
        $this->checkPermiso($request, 'gestionar_cotizaciones');

        return response()->json(
            $this->service->anular($cotizacion)
        );
    }

    public function convertirVenta(Request $request, Cotizacion $cotizacion)
    {
        $this->checkPermiso($request, 'gestionar_cotizaciones');

        return response()->json(
            $this->service->convertirVenta($cotizacion, $request->user()->id)
        );
    }
}
