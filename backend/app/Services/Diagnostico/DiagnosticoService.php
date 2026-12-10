<?php

namespace App\Services\Diagnostico;

use App\DTOs\Diagnostico\DiagnosticoDTO;
use App\DTOs\Diagnostico\ValidarDiagnosticoDTO;
use App\Exceptions\ReglaNegocioException;
use App\Models\Alerta;
use App\Models\DiagnosticoCNN;
use App\Models\Enfermedad;
use App\Models\Inspeccion;
use App\Services\Alerta\SeguimientoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DiagnosticoService
{
    private const CODIGO_SANA = 'CNN-SANA';

    public function __construct(
        private readonly CnnInferenceService $cnnInference,
        private readonly AlertaPrioridadService $alertaPrioridad
    ) {}

    public function crear(DiagnosticoDTO $dto, int $userId): DiagnosticoCNN
    {
        // La inferencia se realiza antes de abrir la transacción para no mantener
        // bloqueos de base de datos durante una llamada HTTP al microservicio.
        $prediction = $this->cnnInference->predecir($dto->fotografia);

        $codigoEnfermedad = (string) $prediction['codigo_enfermedad'];

        $enfermedad = Enfermedad::query()
            ->where('codigo_enfermedad', $codigoEnfermedad)
            ->where('activo', true)
            ->first();

        if (! $enfermedad) {
            throw new HttpException(
                422,
                "La CNN predijo la clase '{$codigoEnfermedad}', pero no existe una enfermedad activa con ese código en el sistema."
            );
        }

        return DB::transaction(function () use ($dto, $prediction, $enfermedad) {
            $ruta = $dto->fotografia->store('diagnosticos', 'public');
            $rutaMapa = $this->guardarMapaCalor($prediction['mapa_calor'] ?? null);

            $data = [
                ...$dto->toArray(
                    $ruta,
                    $dto->fotografia->getClientOriginalName()
                ),
                'id_enfermedad' => $enfermedad->id,
                'ruta_mapa_calor' => $rutaMapa,
                'porcentaje_confianza' => round((float) $prediction['confianza'], 2),
                'top3_predicciones' => $prediction['top3'] ?? null,
                // Calidad de la foto, margen entre clases y datos del modelo (calibración).
                'detalle_inferencia' => $this->detalleInferencia($prediction),
                'modelo_version' => mb_substr(
                    (string) ($prediction['modelo_version'] ?? 'PROINPA-CNN'),
                    0,
                    50
                ),
                // La primera versión de la CNN clasifica enfermedad, no severidad.
                // La severidad se registra durante la validación agronómica.
                'nivel_severidad' => null,
                'recomendacion' => $enfermedad->medidas_control,
                'estado_validacion' => 'Pendiente',
                'validado_por' => null,
                'observaciones_validacion' => null,
                'fecha_validacion' => null,
            ];

            $diagnostico = DiagnosticoCNN::create($data);

            $inspeccion = Inspeccion::where('id', $dto->id_inspeccion)
                ->lockForUpdate()
                ->first();

            if ($inspeccion) {
                $datosInspeccion = [
                    'estado' => 'Completada',
                ];

                if (! $inspeccion->fecha_finalizacion) {
                    $datosInspeccion['fecha_finalizacion'] = now();
                }

                $inspeccion->update($datosInspeccion);
            }

            return $diagnostico->load([
                'inspeccion:id,fecha_visita,id_parcela,estado',
                'inspeccion.parcela:id,codigo_parcela,nombre_referencial,id_productor',
                'inspeccion.parcela.productor:id,nombre_completo,nombres,apellido_paterno,apellido_materno',
                'enfermedad:id,nombre_comun,nombre_cientifico,codigo_enfermedad,nivel_riesgo_base,medidas_control',
                'enfermedad.productosRecomendados.inventarios.almacen',
            ]);
        });
    }

    /**
     * Resumen de lo que la CNN calculó además de la clase (se descarta lo que no es dato).
     */
    private function detalleInferencia(array $prediction): array
    {
        return array_filter([
            'calidad_imagen' => $prediction['calidad_imagen'] ?? null,
            'validacion_contenido' => $prediction['validacion_contenido'] ?? null,
            'validacion_nitidez' => $prediction['validacion_nitidez'] ?? null,
            'validacion_prediccion' => $prediction['validacion_prediccion'] ?? null,
            'modelo' => $prediction['modelo'] ?? null,
            // Datos del mapa de calor (sin la imagen, que se guarda como archivo).
            'mapa_calor' => is_array($prediction['mapa_calor'] ?? null)
                ? array_diff_key($prediction['mapa_calor'], ['imagen_png_base64' => true])
                : null,
        ], fn ($valor) => $valor !== null);
    }

    /**
     * Guarda el mapa de calor (PNG en base64) como archivo. Es opcional: si la imagen no es un
     * PNG válido o algo falla, el diagnóstico se registra igual, sin mapa.
     */
    private function guardarMapaCalor(mixed $mapa): ?string
    {
        $base64 = is_array($mapa) ? ($mapa['imagen_png_base64'] ?? null) : null;

        if (! is_string($base64) || $base64 === '') {
            return null;
        }

        try {
            $binario = base64_decode($base64, true);

            if (
                $binario === false
                || strlen($binario) > 3 * 1024 * 1024
                || ! str_starts_with($binario, "\x89PNG\r\n\x1a\n")
            ) {
                return null;
            }

            $ruta = 'diagnosticos/mapas/'.Str::uuid().'.png';
            Storage::disk('public')->put($ruta, $binario);

            return $ruta;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    public function estadoModelo(): array
    {
        return $this->cnnInference->estado();
    }

    public function validar(
        DiagnosticoCNN $diagnostico,
        ValidarDiagnosticoDTO $dto,
        int $userId
    ): DiagnosticoCNN {
        return DB::transaction(function () use ($diagnostico, $dto, $userId) {
            $diagnostico = DiagnosticoCNN::whereKey($diagnostico->id)->lockForUpdate()->firstOrFail();

            // Un diagnóstico validado no se sobrescribe (ni se rechaza después de generar su alerta).
            if ($diagnostico->estado_validacion !== 'Pendiente') {
                throw new ReglaNegocioException('Este diagnóstico ya fue validado anteriormente.');
            }

            $diagnostico->update([
                ...$dto->toArray(
                    $diagnostico->id_enfermedad,
                    $diagnostico->nivel_severidad
                ),
                'validado_por' => $userId,
                'fecha_validacion' => now(),
            ]);

            /*
|--------------------------------------------------------------------------
| ACTUALIZAR DATOS AGRONÓMICOS DE LA INSPECCIÓN
|--------------------------------------------------------------------------
|
| El porcentaje de plantas afectadas pertenece a la inspección
| de campo y no al resultado de la CNN.
|
*/
            if ($dto->pct_plantas_afectadas !== null) {
                $inspeccionActual = Inspeccion::query()
                    ->where('id', $diagnostico->id_inspeccion)
                    ->lockForUpdate()
                    ->first();

                if ($inspeccionActual) {
                    $inspeccionActual->update(
                        $dto->toInspeccionArray()
                    );
                }
            }

            /*
|--------------------------------------------------------------------------
| RECARGAR DATOS
|--------------------------------------------------------------------------
|
| Es importante recargar la inspección antes de calcular la alerta,
| porque el motor utiliza pct_plantas_afectadas.
|
*/
            $diagnostico = $diagnostico->fresh([
                'inspeccion',
                'enfermedad.productosRecomendados.inventarios',
            ]);

            // Una foto de control no crea alertas. Si la enfermedad vuelve a una parcela con una
            // alerta resuelta hace poco, se reabre esa en lugar de crear otra.
            $seguimiento = app(SeguimientoService::class);

            if (in_array($dto->estado_validacion, ['Confirmado', 'Corregido'], true) && ! $seguimiento->esControl($diagnostico)) {
                $resuelta = $diagnostico->enfermedad?->codigo_enfermedad === self::CODIGO_SANA
                    ? null
                    : $seguimiento->reincidente($diagnostico);

                $resuelta
                    ? $seguimiento->reabrir($resuelta, $diagnostico, $userId)
                    : $this->generarAlertaSiEsNecesario($diagnostico, $userId);
            }

            $inspeccion = $diagnostico->inspeccion;

            if ($inspeccion) {
                $todosValidados = $inspeccion->diagnosticos()
                    ->where('estado_validacion', 'Pendiente')
                    ->doesntExist();

                if ($todosValidados) {
                    $inspeccion->update([
                        'estado' => 'Validada',
                        'id_validado_por' => $userId,
                        'fecha_validacion' => now(),
                    ]);
                }
            }

            return $diagnostico->fresh()->load([
                'inspeccion:id,fecha_visita,id_parcela,estado,id_validado_por,fecha_validacion,pct_plantas_afectadas',
                'inspeccion.parcela:id,codigo_parcela,nombre_referencial,id_productor',
                'inspeccion.parcela.productor:id,nombre_completo,nombres,apellido_paterno,apellido_materno',
                'enfermedad',
                'validadoPor:id,name,paterno,materno',
                'alertas',
            ]);
        });
    }

    /**
     * Regla única para decidir si una validación genera alerta (la usan validar() y la vista previa):
     * riesgo base Alto/Crítico o prioridad calculada de 30 puntos o más.
     */
    private function corresponderAlerta(Enfermedad $enfermedad, array $prioridad): bool
    {
        $riesgoBaseRelevante = in_array($enfermedad->nivel_riesgo_base, ['Alto', 'Critico', 'Crítico'], true);

        return $riesgoBaseRelevante || $prioridad['puntaje'] >= 30;
    }

    /**
     * Vista previa de la alerta que crearía una validación, sin guardar nada: se trabaja sobre
     * copias en memoria del diagnóstico y de su inspección.
     *
     * @param  array{estado_validacion:string,id_enfermedad?:int|null,nivel_severidad?:string|null,pct_plantas_afectadas?:float|null}  $datos
     */
    public function vistaPreviaAlerta(DiagnosticoCNN $diagnostico, array $datos): array
    {
        $estado = $datos['estado_validacion'];

        if ($diagnostico->estado_validacion !== 'Pendiente') {
            return ['genera_alerta' => false, 'motivo' => 'Este diagnóstico ya fue validado.'];
        }

        if ($estado === 'Rechazado') {
            return ['genera_alerta' => false, 'motivo' => 'Una foto rechazada no genera alerta.'];
        }

        $idEnfermedad = $estado === 'Corregido' ? (int) $datos['id_enfermedad'] : $diagnostico->id_enfermedad;
        $enfermedad = $idEnfermedad
            ? Enfermedad::with('productosRecomendados.inventarios')->find($idEnfermedad)
            : null;

        if (! $enfermedad) {
            return ['genera_alerta' => false, 'motivo' => 'El diagnóstico no tiene una enfermedad asociada.'];
        }

        if ($enfermedad->codigo_enfermedad === self::CODIGO_SANA) {
            return ['genera_alerta' => false, 'motivo' => 'Una planta sana no genera alerta.', 'enfermedad' => $enfermedad->nombre_comun];
        }

        $diagnostico->loadMissing('inspeccion');
        $seguimiento = app(SeguimientoService::class);

        if ($seguimiento->esControl($diagnostico)) {
            return ['genera_alerta' => false, 'motivo' => 'Es una foto de control de una alerta: no crea otra.', 'enfermedad' => $enfermedad->nombre_comun];
        }

        $resuelta = $seguimiento->reincidente($diagnostico, $enfermedad->id);

        $copia = clone $diagnostico;
        $copia->forceFill([
            'id_enfermedad' => $enfermedad->id,
            'estado_validacion' => $estado,
            'nivel_severidad' => $datos['nivel_severidad'] ?? $diagnostico->nivel_severidad,
        ]);
        $copia->setRelation('enfermedad', $enfermedad);

        if ($diagnostico->inspeccion) {
            $inspeccion = clone $diagnostico->inspeccion;

            if (array_key_exists('pct_plantas_afectadas', $datos) && $datos['pct_plantas_afectadas'] !== null) {
                $inspeccion->pct_plantas_afectadas = $datos['pct_plantas_afectadas'];
            }

            $copia->setRelation('inspeccion', $inspeccion);
        }

        $prioridad = $this->alertaPrioridad->calcular($copia);
        $genera = $this->corresponderAlerta($enfermedad, $prioridad);

        // Producto sugerido: el primero recomendado con stock; si ninguno tiene, el primero.
        $productos = $enfermedad->productosRecomendados->map(fn ($p) => [
            'id' => $p->id,
            'nombre' => $p->nombre_producto,
            'unidad' => $p->unidad_medida,
            'stock' => (float) $p->inventarios->sum('stock_actual'),
        ]);
        $sugerido = $productos->firstWhere(fn ($p) => $p['stock'] > 0) ?? $productos->first();

        if ($resuelta) {
            $genera = true;
        }

        return [
            'reabre' => $resuelta ? ['id' => $resuelta->id, 'resuelta' => $resuelta->fecha_resolucion?->toDateString()] : null,
            'genera_alerta' => $genera,
            'motivo' => $genera ? null : 'Riesgo base bajo y prioridad menor a 30 puntos.',
            'enfermedad' => $enfermedad->nombre_comun,
            'puntaje' => $prioridad['puntaje'],
            'nivel' => $prioridad['nivel'],
            'motivos' => $prioridad['motivos'],
            'producto_sugerido' => $sugerido,
        ];
    }

    private function generarAlertaSiEsNecesario(
        DiagnosticoCNN $diagnostico,
        int $userId
    ): void {
        $diagnostico->loadMissing([
            'enfermedad.productosRecomendados.inventarios',
            'inspeccion',
        ]);

        $enfermedad = $diagnostico->enfermedad;

        // Una planta sana no genera alerta, aunque sume puntos por
        // afectación o por otros diagnósticos sanos en la parcela.
        if (! $enfermedad || $enfermedad->codigo_enfermedad === self::CODIGO_SANA) {
            return;
        }

        /*
    |--------------------------------------------------------------------------
    | CALCULAR PRIORIDAD INTELIGENTE
    |--------------------------------------------------------------------------
    */
        $prioridad = $this->alertaPrioridad->calcular($diagnostico);

        /*
    |--------------------------------------------------------------------------
    | DECIDIR SI CORRESPONDE GENERAR ALERTA
    |--------------------------------------------------------------------------
    |
    | Se genera cuando:
    |
    | 1. La enfermedad ya es de riesgo Alto/Crítico
    |    O
    | 2. El motor inteligente alcanza 30 puntos o más.
    |
    | Esto permite detectar situaciones relevantes aunque el riesgo base
    | de la enfermedad sea Medio.
    |
    */

        if (! $this->corresponderAlerta($enfermedad, $prioridad)) {
            return;
        }

        /*
    |--------------------------------------------------------------------------
    | PRODUCTOS / INSUMOS RECOMENDADOS
    |--------------------------------------------------------------------------
    */
        $productos = $enfermedad->productosRecomendados
            ->map(function ($producto) {
                $stockTotal = $producto->inventarios->sum('stock_actual');

                return "- {$producto->nombre_producto} "
                    ."({$producto->categoria}) | "
                    ."Stock disponible: {$stockTotal} "
                    ."{$producto->unidad_medida}";
            })
            ->implode("\n");

        $accionRecomendada = trim(
            ($enfermedad->medidas_control ?? '')
                ."\n\nInsumos sugeridos:\n"
                .(
                    $productos
                    ?: 'No existen insumos vinculados a esta enfermedad.'
                )
        );

        /*
    |--------------------------------------------------------------------------
    | DATOS PARA EL MENSAJE
    |--------------------------------------------------------------------------
    */
        $severidad = $diagnostico->nivel_severidad
            ? str_replace('_', ' ', $diagnostico->nivel_severidad)
            : 'No registrada';

        /*
    |--------------------------------------------------------------------------
    | FECHA LÍMITE SEGÚN PRIORIDAD
    |--------------------------------------------------------------------------
    */

        $diasParaActuar = match ($prioridad['nivel']) {
            'Critico' => 1,
            'Alto' => 2,
            'Medio' => 3,
            default => 5,
        };

        /*
    |--------------------------------------------------------------------------
    | CREAR O ACTUALIZAR ALERTA
    |--------------------------------------------------------------------------
    */

        Alerta::updateOrCreate(
            [
                'id_diagnostico' => $diagnostico->id,
            ],
            [
                'id_usuario_destino' => $userId,

                // Prioridad calculada
                'nivel_riesgo' => $prioridad['nivel'],
                'puntaje_prioridad' => $prioridad['puntaje'],
                'motivos_prioridad' => $prioridad['motivos'],
                'prioridad_automatica' => true,
                'prioridad_calculada_at' => now(),

                'titulo' => "⚠️ {$enfermedad->nombre_comun} — "
                    ."{$prioridad['nivel']}",

                'mensaje' => "Se confirmó {$enfermedad->nombre_comun}. "
                    ."Prioridad calculada: {$prioridad['puntaje']}/100. "
                    ."Severidad observada: {$severidad}. "
                    ."Confianza CNN: {$diagnostico->porcentaje_confianza}%.",

                'accion_recomendada' => $accionRecomendada,

                'fecha_emision' => \App\Support\Fecha::hoy(),

                'fecha_limite_accion' => now()
                    ->addDays($diasParaActuar)
                    ->toDateString(),

                'estado' => 'Activa',
            ]
        );
    }
}
