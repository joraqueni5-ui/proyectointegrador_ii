<?php

namespace App\Http\Controllers\Diagnostico;

use App\Http\Controllers\Controller;
use App\Http\Requests\Alerta\PlanificarRequest;
use App\Http\Requests\Alerta\RevisionRequest;
use App\Models\Alerta;
use App\Models\Producto;
use App\Services\Alerta\SeguimientoService;
use App\Support\Fecha;
use App\Support\Paginacion;
use Illuminate\Http\Request;

class AlertaController extends Controller
{
    private const NIVELES_CRITICOS = ['Critico', 'Crítico'];

    private const ESTADOS_CERRADOS = ['Resuelta', 'Descartada'];

    private const ESTADOS_SEGUIMIENTO = [
        'Nueva',
        'En_revision',
        'Planificada',
        'En_tratamiento',
        'En_seguimiento',
        'Escalada',
        'Reincidente',
        'Resuelta',
        'Descartada',
    ];

    public function __construct(
        private readonly SeguimientoService $seguimientoService
    ) {}

    public function index(Request $request)
    {
        $this->checkPermiso($request, 'ver_alertas');

        $alertas = Alerta::with([
            'diagnostico:id,id_inspeccion,id_enfermedad,porcentaje_confianza,nivel_severidad,estado_validacion',
            'diagnostico.inspeccion:id,id_parcela,fecha_visita,estado,pct_plantas_afectadas',
            'diagnostico.inspeccion.parcela:id,codigo_parcela,nombre_referencial,id_productor',
            'diagnostico.inspeccion.parcela.productor:id,nombre_completo,nombres,apellido_paterno,apellido_materno',
            'diagnostico.enfermedad:id,nombre_comun,nivel_riesgo_base,medidas_control',
            'usuarioDestino:id,name,paterno,materno',
            'responsable:id,name,paterno,materno',
        ])
            ->when($request->nivel_riesgo, function ($query, $nivel) {
                in_array($nivel, self::NIVELES_CRITICOS, true)
                    ? $query->whereIn('nivel_riesgo', self::NIVELES_CRITICOS)
                    : $query->where('nivel_riesgo', $nivel);
            })
            ->when($request->estado, fn ($query, $estado) => $query->where('estado', $estado))
            ->when(trim((string) $request->query('buscar', '')), function ($query, $texto) {
                // Busca en el título, la enfermedad, la parcela y el productor (B7, solo lectura).
                $like = '%'.mb_substr($texto, 0, 80).'%';
                $query->where(function ($q) use ($like) {
                    $q->where('titulo', 'ilike', $like)
                        ->orWhereHas('diagnostico.enfermedad', fn ($e) => $e->where('nombre_comun', 'ilike', $like))
                        ->orWhereHas('diagnostico.inspeccion.parcela', fn ($p) => $p->where('nombre_referencial', 'ilike', $like)
                            ->orWhere('codigo_parcela', 'ilike', $like)
                            ->orWhereHas('productor', fn ($pr) => $pr->where('nombre_completo', 'ilike', $like)));
                });
            })
            ->when($request->estado_seguimiento, fn ($query, $estado) => $query->where('estado_seguimiento', $estado))
            ->when($request->boolean('solo_mias'), fn ($query) => $query->where('id_usuario_destino', $request->user()->id))
            ->when($request->boolean('solo_asignadas'), fn ($query) => $query->where('id_responsable', $request->user()->id))
            ->orderByDesc('fecha_emision')
            ->orderByDesc('id')
            ->paginate(Paginacion::porPagina($request->query('per_page')));

        return response()->json($alertas);
    }

    /**
     * Tablero (B7, solo lectura): alertas abiertas y las resueltas de los últimos 30 días,
     * con la parcela, el productor y la comunidad en una sola consulta por relación (sin N+1).
     * Las columnas y el siguiente paso se calculan en el frontend a partir de estado_seguimiento.
     */
    public function tablero(Request $request)
    {
        $this->checkPermiso($request, 'ver_alertas');

        $desde = Fecha::ahora()->subDays(30)->startOfDay();

        $alertas = Alerta::with([
            'diagnostico:id,id_inspeccion,id_enfermedad,porcentaje_confianza,nivel_severidad,estado_validacion',
            'diagnostico.inspeccion:id,id_parcela,fecha_visita,estado,pct_plantas_afectadas',
            'diagnostico.inspeccion.parcela:id,codigo_parcela,nombre_referencial,id_productor,latitud,longitud,superficie_ha',
            'diagnostico.inspeccion.parcela.productor:id,nombre_completo,nombres,apellido_paterno,apellido_materno,id_comunidad',
            'diagnostico.inspeccion.parcela.productor.comunidad:id,nombre_comunidad',
            'diagnostico.enfermedad:id,nombre_comun,nivel_riesgo_base',
            'responsable:id,name,paterno,materno',
            'ultimaRevision',
        ])
            ->where(function ($q) use ($desde) {
                $q->whereNotIn('estado_seguimiento', self::ESTADOS_CERRADOS)
                    ->orWhere(fn ($r) => $r->where('estado_seguimiento', 'Resuelta')->where('fecha_resolucion', '>=', $desde));
            })
            ->when($request->boolean('solo_asignadas'), fn ($query) => $query->where('id_responsable', $request->user()->id))
            ->orderByDesc('puntaje_prioridad')
            ->orderByDesc('fecha_emision')
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        return response()->json([
            'data' => $alertas,
            'hoy' => Fecha::hoy(),
        ]);
    }

    public function show(Request $request, Alerta $alerta)
    {
        $this->checkPermiso($request, 'ver_alertas');

        $alerta->load([
            'diagnostico:id,id_inspeccion,id_enfermedad,porcentaje_confianza,nivel_severidad,estado_validacion,recomendacion',
            'diagnostico.inspeccion:id,id_parcela,fecha_visita,estado,observaciones,pct_plantas_afectadas',
            'diagnostico.inspeccion.parcela:id,codigo_parcela,nombre_referencial,id_productor',
            'diagnostico.inspeccion.parcela.productor:id,nombre_completo,nombres,apellido_paterno,apellido_materno,carnet_identidad',
            'diagnostico.enfermedad',
            'usuarioDestino:id,name,paterno,materno',
            'responsable:id,name,paterno,materno',
        ]);

        // Informa al frontend qué transiciones permite el estado actual.
        $alerta->setAttribute('estados_disponibles', $this->seguimientoService->estadosDisponibles($alerta));

        return response()->json($alerta);
    }

    public function marcarLeida(Request $request, Alerta $alerta)
    {
        $this->checkPermiso($request, 'ver_alertas');

        if ($alerta->leida) {
            return response()->json([
                'message' => 'La alerta ya estaba marcada como leída.',
                'alerta' => $alerta,
            ]);
        }

        $alerta->update([
            'leida' => true,
            'fecha_lectura' => now(),
        ]);

        return response()->json([
            'message' => 'Alerta marcada como leída.',
            'alerta' => $this->cargarAlerta($alerta),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Flujo de seguimiento fitosanitario
    |--------------------------------------------------------------------------
    | Nueva → En revisión → Planificada → En tratamiento → En seguimiento → Resuelta
    */

    public function atender(Request $request, Alerta $alerta)
    {
        $this->checkPermiso($request, 'gestionar_alertas');

        $data = $request->validate(['nota' => ['nullable', 'string', 'max:1500']]);

        $this->seguimientoService->iniciarRevision($alerta, $request->user(), $data['nota'] ?? null);

        return $this->respuesta('La alerta pasó a revisión.', $alerta);
    }

    public function planificar(PlanificarRequest $request, Alerta $alerta)
    {
        $this->seguimientoService->planificar($alerta, $request->validated(), $request->user());

        return $this->respuesta('Plan de tratamiento registrado.', $alerta);
    }

    public function escalar(Request $request, Alerta $alerta)
    {
        $this->checkRol($request, 'escalar', 'Solo el agrónomo o un administrador pueden escalar alertas.');

        $data = $request->validate(
            ['motivo' => ['required', 'string', 'min:10', 'max:1000']],
            ['motivo.required' => 'Indica por qué se escala.', 'motivo.min' => 'El motivo debe tener al menos 10 caracteres.']
        );

        $this->seguimientoService->escalar($alerta, $request->user(), $data['motivo']);

        return $this->respuesta('Alerta escalada.', $alerta);
    }

    public function revision(RevisionRequest $request, Alerta $alerta)
    {
        $revision = $this->seguimientoService->registrarRevision($alerta, $request->validated(), $request->file('fotografia'), $request->user());

        return response()->json(['message' => 'Revisión registrada.', 'revision' => $revision->load('diagnostico.enfermedad')], 201);
    }

    public function resolver(Request $request, Alerta $alerta)
    {
        $this->checkRol($request, 'resolver', 'Solo el agrónomo o un administrador pueden resolver alertas.');

        $data = $request->validate([
            'justificacion' => ['nullable', 'string', 'max:1000'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->seguimientoService->resolver($alerta, $data, $request->user());

        return $this->respuesta('Alerta resuelta.', $alerta);
    }

    public function ficha(Request $request, Alerta $alerta)
    {
        $this->checkPermiso($request, 'ver_alertas');

        return response()->json($this->seguimientoService->ficha($alerta, $request->user()));
    }

    public function tareas(Request $request)
    {
        $this->checkPermiso($request, 'ver_alertas');

        return response()->json(['data' => $this->seguimientoService->tareas($request->user())]);
    }

    public function opciones(Request $request)
    {
        $this->checkRol($request, 'planificar', 'Solo el agrónomo o un administrador pueden planificar tratamientos.');

        return response()->json([
            'responsables' => $this->seguimientoService->responsables(),
            'productos' => Producto::where('activo', true)->orderBy('nombre_producto')->get(['id', 'nombre_producto', 'unidad_medida'])
                ->map(fn ($p) => ['id' => $p->id, 'nombre' => $p->nombre_producto, 'unidad' => $p->unidad_medida])->values(),
        ]);
    }

    private function checkRol(Request $request, string $accion, string $mensaje): void
    {
        abort_unless($this->seguimientoService->permisos($request->user())[$accion], 403, $mensaje);
    }

    /*
    |--------------------------------------------------------------------------
    | Indicadores
    |--------------------------------------------------------------------------
    */

    public function estadisticas(Request $request)
    {
        $this->checkPermiso($request, 'ver_alertas');

        $porSeguimiento = array_fill_keys(self::ESTADOS_SEGUIMIENTO, 0);

        foreach (Alerta::selectRaw('estado_seguimiento, COUNT(*) as total')->groupBy('estado_seguimiento')->get() as $fila) {
            $porSeguimiento[$fila->estado_seguimiento] = (int) $fila->total;
        }

        // Pendientes: todas las que todavía requieren alguna acción.
        $pendientes = fn () => Alerta::whereNotIn('estado_seguimiento', self::ESTADOS_CERRADOS);

        $porPrioridad = ['Critico' => 0, 'Alto' => 0, 'Medio' => 0, 'Bajo' => 0];

        foreach ($pendientes()->selectRaw('nivel_riesgo, COUNT(*) as total')->groupBy('nivel_riesgo')->get() as $fila) {
            $nivel = in_array($fila->nivel_riesgo, self::NIVELES_CRITICOS, true) ? 'Critico' : $fila->nivel_riesgo;
            $porPrioridad[$nivel] = ($porPrioridad[$nivel] ?? 0) + (int) $fila->total;
        }

        $total = array_sum($porSeguimiento);
        $resueltas = $porSeguimiento['Resuelta'];
        $descartadas = $porSeguimiento['Descartada'];
        $baseResolucion = max(0, $total - $descartadas);

        return response()->json([
            'total' => $total,
            'pendientes' => array_sum($porPrioridad),
            'criticas' => $porPrioridad['Critico'],
            'vencidas_seguimiento' => $pendientes()->whereNotNull('proxima_revision')->where('proxima_revision', '<', Fecha::hoy())->count(),
            'sin_responsable' => $pendientes()->whereNull('id_responsable')->count(),
            'en_tratamiento' => $porSeguimiento['En_tratamiento'],
            'en_seguimiento' => $porSeguimiento['En_seguimiento'],
            'resueltas' => $resueltas,
            'descartadas' => $descartadas,
            'no_leidas' => Alerta::where('leida', false)->where('estado', 'Activa')->count(),
            'tasa_resolucion' => $baseResolucion > 0 ? round(($resueltas / $baseResolucion) * 100, 2) : 0,
            'por_prioridad' => $porPrioridad,
            'por_seguimiento' => $porSeguimiento,
        ]);
    }

    public function noLeidas(Request $request)
    {
        $this->checkPermiso($request, 'ver_alertas');

        $count = Alerta::where('id_usuario_destino', $request->user()->id)
            ->where('leida', false)
            ->where('estado', 'Activa')
            ->count();

        // La dirección técnica ve todas las atrasadas; los demás, las suyas.
        $usuario = $request->user();
        $atrasadas = Alerta::whereNotIn('estado_seguimiento', self::ESTADOS_CERRADOS)
            ->where('proxima_revision', '<', Fecha::hoy())
            ->when(! $this->seguimientoService->permisos($usuario)['resolver'], fn ($q) => $q
                ->where(fn ($w) => $w->where('id_responsable', $usuario->id)->orWhere('id_usuario_destino', $usuario->id)))
            ->count();

        return response()->json(['count' => $count, 'atrasadas' => $atrasadas]);
    }

    private function respuesta(string $mensaje, Alerta $alerta)
    {
        return response()->json([
            'message' => $mensaje,
            'alerta' => $this->cargarAlerta($alerta),
        ]);
    }

    private function cargarAlerta(Alerta $alerta): Alerta
    {
        $alerta = $alerta->fresh([
            'diagnostico.inspeccion.parcela.productor',
            'diagnostico.enfermedad',
            'usuarioDestino:id,name,paterno,materno',
            'responsable:id,name,paterno,materno',
        ]);

        $alerta->setAttribute('estados_disponibles', $this->seguimientoService->estadosDisponibles($alerta));

        return $alerta;
    }
}
