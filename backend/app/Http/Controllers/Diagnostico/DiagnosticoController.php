<?php

namespace App\Http\Controllers\Diagnostico;

use App\DTOs\Diagnostico\DiagnosticoDTO;
use App\DTOs\Diagnostico\ValidarDiagnosticoDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Diagnostico\StoreDiagnosticoRequest;
use App\Http\Requests\Diagnostico\ValidarDiagnosticoRequest;
use App\Http\Requests\Diagnostico\VistaPreviaAlertaRequest;
use App\Models\DiagnosticoCNN;
use App\Services\Diagnostico\DiagnosticoService;
use Illuminate\Http\Request;

class DiagnosticoController extends Controller
{
    public function __construct(
        private readonly DiagnosticoService $service
    ) {}

    public function estadoCnn(Request $request)
    {
        $this->checkPermiso($request, 'ver_diagnosticos');

        return response()->json($this->service->estadoModelo());
    }

    public function index(Request $request)
    {
        $this->checkPermiso($request, 'ver_diagnosticos');

        $filtros = $request->validate([
            'id_inspeccion' => ['nullable', 'integer', 'exists:inspecciones,id'],
            'estado_validacion' => ['nullable', 'in:Pendiente,Confirmado,Corregido,Rechazado'],
            'con_duda' => ['nullable', 'boolean'],
            'buscar' => ['nullable', 'string', 'max:80'],
            'mios' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ], [
            'con_duda.boolean' => 'El filtro «Con duda» debe ser 1 o 0.',
            'buscar.max' => 'La búsqueda no debe superar los 80 caracteres.',
        ]);

        $diagnosticos = DiagnosticoCNN::with([
            'enfermedad:id,nombre_comun,nombre_cientifico,codigo_enfermedad,nivel_riesgo_base,medidas_control',
            'inspeccion:id,fecha_visita,id_parcela,id_usuario,estado',
            'inspeccion.usuario:id,name,paterno',
            'inspeccion.parcela:id,codigo_parcela,nombre_referencial,id_productor',
            'inspeccion.parcela.productor:id,id_comunidad,nombre_completo,nombres,apellido_paterno,apellido_materno',
            'inspeccion.parcela.productor.comunidad:id,nombre_comunidad',
            'validadoPor:id,name,paterno,materno',
        ])
            ->when($filtros['id_inspeccion'] ?? null, fn ($query, $id) => $query->where('id_inspeccion', $id))
            ->when($filtros['estado_validacion'] ?? null, fn ($query, $estado) => $query->where('estado_validacion', $estado))
            ->when($request->boolean('con_duda'), fn ($query) => $query->conDuda())
            // B2: «Hoy» del técnico, los diagnósticos de sus propias visitas.
            ->when($request->boolean('mios'), fn ($query) => $query->whereHas('inspeccion', fn ($i) => $i->where('id_usuario', $request->user()->id)))
            ->when(trim((string) ($filtros['buscar'] ?? '')), function ($query, $texto) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $texto).'%';

                $query->where(function ($q) use ($like) {
                    $q->whereHas('enfermedad', fn ($e) => $e->where('nombre_comun', 'ILIKE', $like))
                        ->orWhereHas('inspeccion.parcela', fn ($p) => $p->where('codigo_parcela', 'ILIKE', $like)->orWhere('nombre_referencial', 'ILIKE', $like))
                        ->orWhereHas('inspeccion.parcela.productor', fn ($p) => $p->where('nombre_completo', 'ILIKE', $like));
                });
            })
            ->latest()
            ->paginate($filtros['per_page'] ?? 15);

        // B5: conteos de toda la tabla (no solo de la página) para las píldoras y los KPI. Campo nuevo; el resto no cambia.
        $conteos = DiagnosticoCNN::query()->selectRaw('estado_validacion, count(*) as n')->groupBy('estado_validacion')->pluck('n', 'estado_validacion');

        return response()->json(array_merge($diagnosticos->toArray(), [
            'conteos' => [
                'Pendiente' => (int) ($conteos['Pendiente'] ?? 0),
                'Confirmado' => (int) ($conteos['Confirmado'] ?? 0),
                'Corregido' => (int) ($conteos['Corregido'] ?? 0),
                'Rechazado' => (int) ($conteos['Rechazado'] ?? 0),
                'con_duda' => DiagnosticoCNN::query()->conDuda()->count(),
                'total' => (int) $conteos->sum(),
            ],
        ]));
    }

    public function show(Request $request, DiagnosticoCNN $diagnostico)
    {
        $this->checkPermiso($request, 'ver_diagnosticos');

        // B5: también el técnico, el cultivo con su etapa, las coordenadas y la comunidad (cabecera de la validación).
        return response()->json($diagnostico->load([
            'inspeccion:id,fecha_visita,hora_visita,id_parcela,id_usuario,id_cultivo,id_etapa_fenologica,estado,observaciones,pct_plantas_afectadas',
            'inspeccion.usuario:id,name,paterno',
            'inspeccion.cultivo:id,variedad_papa,id_etapa_fenologica',
            'inspeccion.cultivo.etapaFenologica:id,nombre',
            'inspeccion.etapaFenologica:id,nombre',
            'inspeccion.parcela:id,codigo_parcela,nombre_referencial,id_productor,latitud,longitud',
            'inspeccion.parcela.productor:id,id_comunidad,nombre_completo,nombres,apellido_paterno,apellido_materno,carnet_identidad',
            'inspeccion.parcela.productor.comunidad:id,nombre_comunidad,municipio',
            'enfermedad',
            'enfermedad.productosRecomendados.inventarios.almacen',
            'validadoPor:id,name,paterno,materno',
            'alertas',
        ]));
    }

    public function store(StoreDiagnosticoRequest $request)
    {
        $this->checkPermiso($request, 'crear_diagnosticos');

        $dto = DiagnosticoDTO::fromRequest(
            $request->validated(),
            $request->file('fotografia')
        );

        $diagnostico = $this->service->crear(
            $dto,
            $request->user()->id
        );

        return response()->json($diagnostico, 201);
    }

    // GET /api/diagnosticos/{id}/vista-previa-alerta: qué alerta se crearía al validar. No guarda nada.
    public function vistaPreviaAlerta(VistaPreviaAlertaRequest $request, DiagnosticoCNN $diagnostico)
    {
        return response()->json($this->service->vistaPreviaAlerta($diagnostico, $request->validated()));
    }

    public function validar(ValidarDiagnosticoRequest $request, DiagnosticoCNN $diagnostico)
    {
        $this->checkPermiso($request, 'validar_diagnosticos');

        $dto = ValidarDiagnosticoDTO::fromRequest(
            $request->validated()
        );

        $diagnostico = $this->service->validar(
            $diagnostico,
            $dto,
            $request->user()->id
        );

        return response()->json($diagnostico);
    }
}
