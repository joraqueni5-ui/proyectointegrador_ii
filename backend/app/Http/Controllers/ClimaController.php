<?php

namespace App\Http\Controllers;

use App\Services\Clima\ClimaService;
use Illuminate\Http\Request;

/**
 * Clima y riesgo de tizón tardío (B6). Solo lectura. Roles del trabajo de campo (parcelas, visitas,
 * diagnósticos o alertas); sin `ver_reportes`, que también tienen Comercial y Almacén.
 */
class ClimaController extends Controller
{
    private const PERMISOS = ['gestionar_parcelas', 'ver_inspecciones', 'ver_diagnosticos', 'ver_alertas'];

    public function __construct(private readonly ClimaService $servicio) {}

    // GET /api/clima/riesgo-tizon?comunidad=ID
    public function riesgo(Request $request)
    {
        $this->checkPermiso($request, self::PERMISOS, 'No tienes permiso para consultar el riesgo por clima.');

        $datos = $request->validate(
            ['comunidad' => ['required', 'integer', 'exists:comunidades,id']],
            ['comunidad.required' => 'Elige una comunidad.', 'comunidad.integer' => 'La comunidad no es válida.', 'comunidad.exists' => 'La comunidad elegida no existe.']
        );

        return response()->json($this->servicio->riesgoComunidad((int) $datos['comunidad']));
    }

    // GET /api/clima/riesgo-tizon/resumen
    public function resumen(Request $request)
    {
        $this->checkPermiso($request, self::PERMISOS, 'No tienes permiso para consultar el riesgo por clima.');

        return response()->json($this->servicio->resumen());
    }

    // GET /api/clima/actual
    public function actual(Request $request)
    {
        $this->checkPermiso($request, self::PERMISOS, 'No tienes permiso para consultar el clima.');

        return response()->json($this->servicio->actual());
    }
}
