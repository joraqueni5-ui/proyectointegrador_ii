<?php

namespace App\Http\Controllers\Diagnostico;

use App\Http\Controllers\Controller;
use App\Http\Requests\Alerta\AplicacionRequest;
use App\Models\Aplicacion;
use App\Services\Alerta\SeguimientoService;
use Illuminate\Http\Request;

class AplicacionController extends Controller
{
    public function __construct(private readonly SeguimientoService $service) {}

    public function vinculos(Request $request, Aplicacion $aplicacion)
    {
        abort_unless($this->service->permisos($request->user())['registrar'], 403, 'No tienes permiso para registrar aplicaciones.');

        return response()->json($this->service->vinculos($aplicacion));
    }

    public function registrar(AplicacionRequest $request, Aplicacion $aplicacion)
    {
        $this->service->registrarAplicacion($aplicacion, $request->validated(), $request->user());

        return response()->json(['message' => 'Aplicación registrada.', 'aplicacion' => $aplicacion->fresh('producto')]);
    }
}
