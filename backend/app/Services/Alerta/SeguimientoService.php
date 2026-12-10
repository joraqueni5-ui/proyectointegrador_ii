<?php

namespace App\Services\Alerta;

use App\DTOs\Diagnostico\DiagnosticoDTO;
use App\Models\Alerta;
use App\Models\Aplicacion;
use App\Models\DiagnosticoCNN;
use App\Models\Inspeccion;
use App\Models\Producto;
use App\Models\Seguimiento;
use App\Models\User;
use App\Services\Diagnostico\DiagnosticoService;
use App\Support\Fecha;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SeguimientoService
{
    private const TRANSICIONES = [
        'Nueva' => ['En_revision', 'Escalada', 'Descartada'],
        'En_revision' => ['Planificada', 'Escalada', 'Descartada'],
        'Planificada' => ['En_tratamiento', 'Escalada'],
        'En_tratamiento' => ['Planificada', 'En_seguimiento', 'Escalada'],
        'En_seguimiento' => ['Planificada', 'Escalada'],
        'Escalada' => ['En_revision', 'Planificada', 'En_tratamiento', 'En_seguimiento'],
        'Reincidente' => ['En_revision', 'Planificada', 'En_tratamiento', 'Escalada'],
        'Resuelta' => [],
        'Descartada' => [],
    ];

    public const CERRADOS = ['Resuelta', 'Descartada'];

    private const DIRECCION = ['Superadmin', 'Administrador', 'Agrónomo'];

    private const CAMPO = ['Superadmin', 'Administrador', 'Agrónomo', 'Técnico'];

    public const REINCIDENCIA = 'Reincidencia';

    public const SIN_EVIDENCIA = 'Cierre sin evidencia completa';

    private const MARGEN_DOSIS = 0.2;

    public const ETIQUETAS = [
        'Nueva' => 'Nueva', 'En_revision' => 'En revisión', 'Planificada' => 'Planificada',
        'En_tratamiento' => 'En tratamiento', 'En_seguimiento' => 'En seguimiento', 'Escalada' => 'Escalada',
        'Reincidente' => 'Reincidente', 'Resuelta' => 'Resuelta', 'Descartada' => 'Descartada',
    ];

    public function permisos(User $usuario): array
    {
        $direccion = $usuario->tieneRol(self::DIRECCION);
        $campo = $usuario->tieneRol(self::CAMPO);

        return ['planificar' => $direccion, 'escalar' => $direccion, 'resolver' => $direccion, 'registrar' => $campo];
    }

    public function responsables(): Collection
    {
        return User::with('rol:id,nombre')
            ->where('activo', true)
            ->whereHas('rol', fn ($q) => $q->whereIn('nombre', self::CAMPO))
            ->orderBy('name')
            ->get(['id', 'name', 'paterno', 'materno', 'id_rol']);
    }

    // ------------------------------------------------------------------ estados

    public function estadosDisponibles(Alerta $alerta): array
    {
        return self::TRANSICIONES[$alerta->estado_seguimiento ?? 'Nueva'] ?? [];
    }

    private function cambiar(Alerta $alerta, string $nuevo, int $idUsuario, ?string $detalle = null, array $campos = []): void
    {
        $actual = $alerta->estado_seguimiento ?? 'Nueva';

        if ($actual !== $nuevo && ! in_array($nuevo, self::TRANSICIONES[$actual] ?? [], true)) {
            $this->fallar('estado_seguimiento', 'No se puede cambiar una alerta de '.self::ETIQUETAS[$actual].' a '.self::ETIQUETAS[$nuevo].'.');
        }

        $alerta->update($campos + [
            'estado_seguimiento' => $nuevo,
            'estado' => in_array($nuevo, self::CERRADOS, true) ? 'Atendida' : 'Activa',
        ]);

        if ($actual !== $nuevo || $detalle) {
            $cambio = $actual === $nuevo ? self::ETIQUETAS[$nuevo] : self::ETIQUETAS[$actual].' → '.self::ETIQUETAS[$nuevo];
            $this->anotar($alerta, $idUsuario, 'Estado', trim($cambio.'. '.$detalle));
        }
    }

    private function anotar(Alerta $alerta, int $idUsuario, string $tipo, ?string $texto, array $extra = []): Seguimiento
    {
        return Seguimiento::create($extra + [
            'id_alerta' => $alerta->id,
            'id_usuario' => $idUsuario,
            'tipo' => $tipo,
            'fecha' => Fecha::hoy(),
            'observaciones' => $texto,
        ]);
    }

    private function exigirAbierta(Alerta $alerta): void
    {
        if (in_array($alerta->estado_seguimiento, self::CERRADOS, true)) {
            $this->fallar('estado_seguimiento', 'La alerta ya está cerrada.');
        }
    }

    private function fallar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }

    public function iniciarRevision(Alerta $alerta, User $usuario, ?string $nota = null): void
    {
        DB::transaction(function () use ($alerta, $usuario, $nota) {
            $this->cambiar($alerta, 'En_revision', $usuario->id, $nota);

            if (! $alerta->leida) {
                $alerta->update(['leida' => true, 'fecha_lectura' => now()]);
            }
        });
    }

    public function escalar(Alerta $alerta, User $usuario, string $motivo): void
    {
        $this->exigirAbierta($alerta);

        DB::transaction(fn () => $this->cambiar($alerta, 'Escalada', $usuario->id, 'Motivo: '.$motivo));
    }

    // ------------------------------------------------------------------ plan

    /** Aplicaciones del plan vigente: las de la última planificación posterior a la última reapertura. */
    public function ciclo(Alerta $alerta): Collection
    {
        $todas = $alerta->aplicaciones->sortBy([['nro_aplicacion', 'asc'], ['id', 'asc']])->values();

        if ($todas->isEmpty()) {
            return $todas;
        }

        $ultima = $todas->max('created_at');
        $reapertura = $this->reapertura($alerta);

        if ($reapertura && $ultima->lt($reapertura)) {
            return collect();
        }

        return $todas->filter(fn ($a) => $a->created_at->equalTo($ultima))->values();
    }

    private function reapertura(Alerta $alerta): ?Carbon
    {
        return $alerta->seguimientos
            ->filter(fn ($s) => $s->tipo === 'Estado' && str_starts_with((string) $s->observaciones, self::REINCIDENCIA))
            ->max('created_at');
    }

    public function planificar(Alerta $alerta, array $datos, User $usuario): void
    {
        $this->exigirAbierta($alerta);

        $alerta->load('aplicaciones', 'seguimientos', 'diagnostico.enfermedad.productosRecomendados');
        $ciclo = $this->ciclo($alerta);
        $estado = $alerta->estado_seguimiento;

        $replanificable = in_array($estado, ['En_revision', 'Escalada', 'Reincidente'], true)
            || (in_array($estado, ['Planificada', 'En_tratamiento', 'En_seguimiento'], true) && $ciclo->whereNotNull('fecha_aplicacion')->isEmpty());

        if (! $replanificable) {
            $this->fallar('estado_seguimiento', $estado === 'Nueva'
                ? 'Primero inicia la revisión de la alerta.'
                : 'El plan ya tiene aplicaciones registradas. Para cambiarlo, primero escala la alerta.');
        }

        $recomendados = $alerta->diagnostico?->enfermedad?->productosRecomendados->pluck('id')->all() ?? [];
        $otros = collect($datos['productos'])->pluck('id_producto')->diff($recomendados);

        if ($otros->isNotEmpty() && mb_strlen((string) ($datos['justificacion'] ?? '')) < 10) {
            $this->fallar('justificacion', 'Explica por qué usas un producto que no está recomendado para esta enfermedad (mínimo 10 caracteres).');
        }

        DB::transaction(function () use ($alerta, $datos, $usuario, $ciclo, $otros) {
            Aplicacion::whereIn('id', $ciclo->whereNull('fecha_aplicacion')->pluck('id'))->delete();

            $ahora = now();
            $inicio = Carbon::parse($datos['fecha_inicio']);
            $numero = (int) $datos['numero'];
            $intervalo = (int) ($datos['intervalo'] ?? 0);
            $filas = [];

            for ($n = 1; $n <= $numero; $n++) {
                foreach ($datos['productos'] as $p) {
                    $filas[] = [
                        'id_alerta' => $alerta->id,
                        'nro_aplicacion' => $n,
                        'id_producto' => $p['id_producto'],
                        'dosis' => $p['dosis'],
                        'unidad' => $p['unidad'],
                        'fecha_programada' => $inicio->copy()->addDays(($n - 1) * $intervalo)->toDateString(),
                        'created_at' => $ahora,
                        'updated_at' => $ahora,
                    ];
                }
            }

            Aplicacion::insert($filas);

            $nombres = Producto::whereIn('id', collect($datos['productos'])->pluck('id_producto'))->pluck('nombre_producto', 'id');
            $detalle = collect($datos['productos'])
                ->map(fn ($p) => $nombres[$p['id_producto']].' '.$this->numero($p['dosis']).' '.$p['unidad'])
                ->implode(' + ');
            $texto = $numero.($numero === 1 ? ' aplicación de ' : ' aplicaciones de ').$detalle
                .($numero > 1 ? " cada {$intervalo} días" : '')
                .', desde el '.$inicio->format('d/m/Y').'.';

            if ($otros->isNotEmpty()) {
                $this->anotar($alerta, $usuario->id, 'Nota', 'Producto no recomendado ('.$otros->map(fn ($id) => $nombres[$id])->implode(', ').'): '.$datos['justificacion']);
            }

            $campos = [
                'id_responsable' => $datos['id_responsable'],
                'plan_manejo' => trim($texto.' '.($datos['indicaciones'] ?? '')),
                'fecha_inicio_tratamiento' => null,
                'resultado_seguimiento' => null,
            ];

            // Replanificar deja constancia aunque el estado no cambie.
            $this->cambiar($alerta, 'Planificada', $usuario->id, 'Plan: '.$texto, $campos);
            $this->actualizarAvance($alerta);
        });
    }

    public function registrarAplicacion(Aplicacion $aplicacion, array $datos, User $usuario): void
    {
        $alerta = $aplicacion->alerta()->with('aplicaciones', 'seguimientos', 'diagnostico.inspeccion.parcela')->firstOrFail();
        $this->exigirAbierta($alerta);

        if (! $this->ciclo($alerta)->contains('id', $aplicacion->id)) {
            $this->fallar('aplicacion', 'Esta aplicación pertenece a un plan anterior.');
        }

        if ($aplicacion->fecha_aplicacion) {
            $this->fallar('aplicacion', 'Esta aplicación ya fue registrada.');
        }

        if ($alerta->fecha_emision && $datos['fecha_aplicacion'] < $alerta->fecha_emision->toDateString()) {
            $this->fallar('fecha_aplicacion', 'La aplicación no puede ser anterior a la alerta ('.$alerta->fecha_emision->format('d/m/Y').').');
        }

        $planificada = $aplicacion->dosis;
        $difiere = abs((float) $datos['dosis'] - $planificada) > $planificada * self::MARGEN_DOSIS + 0.00001;

        if ($difiere && mb_strlen((string) ($datos['observaciones'] ?? '')) < 5) {
            $this->fallar('observaciones', 'La dosis difiere más del 20 % de la planificada ('.$this->numero($planificada).' '.$aplicacion->unidad.'): explica por qué.');
        }

        $this->validarVinculo($aplicacion, $alerta, $datos);

        DB::transaction(function () use ($aplicacion, $alerta, $datos, $usuario, $planificada, $difiere) {
            $aplicacion->update([
                'fecha_aplicacion' => $datos['fecha_aplicacion'],
                'dosis' => $datos['dosis'],
                'id_usuario' => $usuario->id,
                'id_factura' => $datos['id_factura'] ?? null,
                'id_movimiento' => $datos['id_movimiento'] ?? null,
                'observaciones' => $datos['observaciones'] ?? null,
            ]);

            $texto = "Aplicación {$aplicacion->nro_aplicacion}: {$aplicacion->producto->nombre_producto} "
                .$this->numero($datos['dosis']).' '.$aplicacion->unidad
                .($difiere ? ' (planificado '.$this->numero($planificada).')' : '').'.'
                .(empty($datos['observaciones']) ? '' : ' '.$datos['observaciones']);

            $this->anotar($alerta, $usuario->id, 'Aplicacion', $texto, ['fecha' => $datos['fecha_aplicacion']]);

            if (in_array($alerta->estado_seguimiento, ['Planificada', 'Reincidente'], true)) {
                $this->cambiar($alerta, 'En_tratamiento', $usuario->id, null, ['fecha_inicio_tratamiento' => now()]);
            }

            $this->actualizarAvance($alerta);
        });
    }

    private function validarVinculo(Aplicacion $aplicacion, Alerta $alerta, array $datos): void
    {
        $factura = $datos['id_factura'] ?? null;
        $movimiento = $datos['id_movimiento'] ?? null;

        if ($factura && $movimiento) {
            $this->fallar('id_movimiento', 'Vincula una venta o una salida de inventario, no ambas.');
        }

        if ($factura && ! $this->ventas($aplicacion, $alerta)->where('f.id', $factura)->exists()) {
            $this->fallar('id_factura', 'La venta no es de este productor o no incluye el producto.');
        }

        if ($movimiento && ! $this->salidas($aplicacion)->where('m.id', $movimiento)->exists()) {
            $this->fallar('id_movimiento', 'La salida de inventario no corresponde a este producto.');
        }
    }

    private function ventas(Aplicacion $aplicacion, Alerta $alerta)
    {
        return DB::table('facturas as f')
            ->join('detalle_facturas as d', 'd.id_factura', '=', 'f.id')
            ->where('f.id_productor', $alerta->diagnostico?->inspeccion?->parcela?->id_productor)
            ->where('f.estado', '<>', 'Anulada')
            ->where('d.id_producto', $aplicacion->id_producto);
    }

    private function salidas(Aplicacion $aplicacion)
    {
        return DB::table('movimientos as m')
            ->join('almacenes as al', 'al.id', '=', 'm.id_almacen')
            ->where('m.tipo', 'Salida')
            ->where('m.id_producto', $aplicacion->id_producto);
    }

    /** Ventas del productor y salidas de inventario que se pueden vincular a una aplicación. */
    public function vinculos(Aplicacion $aplicacion): array
    {
        $alerta = $aplicacion->alerta()->with('diagnostico.inspeccion.parcela')->firstOrFail();

        return [
            'ventas' => $this->ventas($aplicacion, $alerta)
                ->orderByDesc('f.fecha_emision')->limit(20)
                ->get(['f.id', 'f.nro_factura', 'f.fecha_emision', 'd.cantidad']),
            'salidas' => $this->salidas($aplicacion)
                ->whereNull('m.id_factura')
                ->orderByDesc('m.fecha_movimiento')->orderByDesc('m.id')->limit(20)
                ->get(['m.id', 'm.fecha_movimiento', 'm.cantidad', 'm.motivo', 'al.nombre_almacen as almacen']),
        ];
    }

    // ------------------------------------------------------------------ revisiones

    public function registrarRevision(Alerta $alerta, array $datos, ?UploadedFile $foto, User $usuario): Seguimiento
    {
        $this->exigirAbierta($alerta);

        if ($alerta->estado_seguimiento === 'Nueva') {
            $this->fallar('estado_seguimiento', 'Primero inicia la revisión de la alerta.');
        }

        $fecha = $datos['fecha'] ?? Fecha::hoy();
        $emision = $alerta->fecha_emision?->toDateString();

        if ($emision && $fecha < $emision) {
            $this->fallar('fecha', 'La revisión no puede ser anterior a la alerta ('.$alerta->fecha_emision->format('d/m/Y').').');
        }

        // La CNN se consulta antes de guardar: si rechaza la foto, no queda nada a medias.
        $diagnostico = $foto ? $this->diagnosticoDeControl($alerta, $foto, $datos, $usuario) : null;

        return DB::transaction(function () use ($alerta, $datos, $fecha, $diagnostico, $usuario) {
            $anterior = $alerta->ultimaRevision()->first()?->pct_plantas_afectadas
                ?? $alerta->diagnostico?->inspeccion?->pct_plantas_afectadas;
            $pct = (float) $datos['pct_plantas_afectadas'];

            $revision = $this->anotar($alerta, $usuario->id, 'Revision', $datos['observaciones'] ?? null, [
                'fecha' => $fecha,
                'pct_plantas_afectadas' => $pct,
                'nivel_severidad' => $datos['nivel_severidad'],
                'id_diagnostico' => $diagnostico?->id,
            ]);

            $alerta->update([
                'ultima_revision_at' => now(),
                'resultado_seguimiento' => match (true) {
                    $pct <= config('agricola.meta_afectacion') => 'Controlado',
                    $anterior === null || abs($pct - (float) $anterior) < 0.01 => 'Sin_cambios',
                    $pct < (float) $anterior => 'Mejorando',
                    default => 'Empeorando',
                },
            ]);

            $alerta->load('aplicaciones', 'seguimientos');
            $ciclo = $this->ciclo($alerta);

            if ($alerta->estado_seguimiento === 'En_tratamiento' && $ciclo->isNotEmpty() && $ciclo->whereNull('fecha_aplicacion')->isEmpty()) {
                $this->cambiar($alerta, 'En_seguimiento', $usuario->id);
            }

            $this->actualizarAvance($alerta);

            return $revision;
        });
    }

    private function diagnosticoDeControl(Alerta $alerta, UploadedFile $foto, array $datos, User $usuario): DiagnosticoCNN
    {
        $origen = $alerta->diagnostico?->inspeccion;

        if (! $origen) {
            $this->fallar('fotografia', 'La alerta no tiene una parcela asociada.');
        }

        $inspeccion = Inspeccion::where('id_parcela', $origen->id_parcela)
            ->whereDate('fecha_visita', Fecha::hoy())
            ->whereIn('estado', ['En_proceso', 'Completada'])
            ->whereDoesntHave('diagnosticos', fn ($q) => $q->where('estado_validacion', 'Pendiente'))
            ->first();
        $nueva = ! $inspeccion;

        return DB::transaction(function () use ($inspeccion, $nueva, $origen, $alerta, $foto, $datos, $usuario) {
            $inspeccion ??= Inspeccion::create([
                'id_usuario' => $usuario->id,
                'id_parcela' => $origen->id_parcela,
                'id_cultivo' => $origen->id_cultivo,
                'tipo_inspeccion' => 'Cultivo',
                'fecha_visita' => Fecha::hoy(),
                'estado' => 'En_proceso',
                'observaciones' => "Revisión de control de la alerta #{$alerta->id}.",
            ]);

            if ($nueva) {
                $inspeccion->update(['pct_plantas_afectadas' => $datos['pct_plantas_afectadas']]);
            }

            $diagnostico = app(DiagnosticoService::class)->crear(new DiagnosticoDTO($inspeccion->id, $foto), $usuario->id);
            $diagnostico->update(['nivel_severidad' => $datos['nivel_severidad']]);

            return $diagnostico;
        });
    }

    // ------------------------------------------------------------------ avance y cierre

    /**
     * Calendario del plan: cada aplicación, la revisión posterior a cada una y la revisión de control.
     * Las revisiones registradas ocupan esas casillas en orden; la de control exige el plazo mínimo.
     */
    public function plan(Alerta $alerta): array
    {
        $ciclo = $this->ciclo($alerta);

        if ($ciclo->isEmpty()) {
            return ['aplicaciones' => $ciclo, 'calendario' => [], 'control' => null, 'desde_control' => null, 'hechas' => 0, 'planificadas' => 0];
        }

        $desde = $ciclo->max('created_at');
        $libres = $alerta->seguimientos
            ->filter(fn ($s) => $s->tipo === 'Revision' && $s->created_at->gte($desde))
            ->sortBy([['fecha', 'asc'], ['id', 'asc']])
            ->values();

        $todas = $ciclo->whereNull('fecha_aplicacion')->isEmpty();
        $ultima = $todas ? $ciclo->max('fecha_aplicacion') : $ciclo->max('fecha_programada');
        $desdeControl = $ultima->copy()->addDays(config('agricola.dias_control'))->toDateString();

        $control = $todas ? $libres->filter(fn ($r) => $r->fecha->toDateString() >= $desdeControl)->last() : null;

        if ($control) {
            $libres = $libres->reject(fn ($r) => $r->id === $control->id)->values();
        }

        $calendario = [];

        foreach ($ciclo as $a) {
            $calendario[] = [
                'tipo' => 'aplicacion', 'nro' => $a->nro_aplicacion, 'id' => $a->id,
                'fecha' => $a->fecha_programada->toDateString(), 'hecho' => (bool) $a->fecha_aplicacion,
                'fecha_real' => $a->fecha_aplicacion?->toDateString(),
                'texto' => "Aplicación {$a->nro_aplicacion}",
            ];
        }

        $revisiones = 0;

        foreach ($ciclo->groupBy('nro_aplicacion') as $nro => $grupo) {
            $hecha = $grupo->whereNull('fecha_aplicacion')->isEmpty();
            $base = $hecha ? $grupo->max('fecha_aplicacion') : $grupo->max('fecha_programada');
            $revision = $hecha ? $libres->first(fn ($r) => $r->fecha->toDateString() >= $base->toDateString()) : null;

            if ($revision) {
                $libres = $libres->reject(fn ($r) => $r->id === $revision->id)->values();
                $revisiones++;
            }

            $calendario[] = [
                'tipo' => 'revision', 'nro' => (int) $nro, 'id' => null,
                'fecha' => $base->copy()->addDays(config('agricola.dias_revision'))->toDateString(),
                'hecho' => (bool) $revision, 'fecha_real' => $revision?->fecha->toDateString(),
                'texto' => "Revisión de la aplicación {$nro}",
            ];
        }

        $calendario[] = [
            'tipo' => 'control', 'nro' => null, 'id' => null,
            'fecha' => $desdeControl, 'hecho' => (bool) $control, 'fecha_real' => $control?->fecha->toDateString(),
            'texto' => 'Revisión de control',
        ];

        $orden = ['aplicacion' => 0, 'revision' => 1, 'control' => 2];
        usort($calendario, fn ($a, $b) => [$a['fecha'], $orden[$a['tipo']]] <=> [$b['fecha'], $orden[$b['tipo']]]);

        $nros = $ciclo->pluck('nro_aplicacion')->unique()->count();

        return [
            'aplicaciones' => $ciclo,
            'calendario' => $calendario,
            'control' => $control,
            'desde_control' => $desdeControl,
            'hechas' => $ciclo->whereNotNull('fecha_aplicacion')->count() + $revisiones + ($control ? 1 : 0),
            'planificadas' => $ciclo->count() + $nros + 1,
        ];
    }

    /** Progreso y próxima revisión de una alerta con plan. */
    private function actualizarAvance(Alerta $alerta): void
    {
        $alerta->load('aplicaciones', 'seguimientos');
        $plan = $this->plan($alerta);

        if (! $plan['planificadas']) {
            $ultima = $alerta->seguimientos->where('tipo', 'Revision')->sortBy([['fecha', 'asc'], ['id', 'asc']])->last();

            if ($ultima) {
                $alerta->update(['proxima_revision' => $ultima->fecha->copy()->addDays(config('agricola.dias_revision'))]);
            }

            return;
        }

        $control = $plan['control'];

        if ($control) {
            $proxima = $control->pct_plantas_afectadas <= config('agricola.meta_afectacion')
                ? null
                : $control->fecha->copy()->addDays(config('agricola.dias_revision'))->toDateString();
        } else {
            $proxima = collect($plan['calendario'])->first(fn ($c) => $c['tipo'] !== 'aplicacion' && ! $c['hecho'])['fecha'] ?? null;
        }

        $alerta->update([
            'progreso_seguimiento' => (int) round($plan['hechas'] / $plan['planificadas'] * 100),
            'proxima_revision' => $proxima,
        ]);
    }

    /** Qué falta para resolver con evidencia completa (lista vacía si no falta nada). */
    public function pendientesParaResolver(Alerta $alerta): array
    {
        $plan = $this->plan($alerta);
        $meta = config('agricola.meta_afectacion');
        $dias = config('agricola.dias_control');

        if (! $plan['planificadas']) {
            return ['Falta planificar y registrar las aplicaciones.', "Falta la revisión de control, {$dias} días después de la última aplicación."];
        }

        $faltan = [];
        $pendientes = $plan['aplicaciones']->whereNull('fecha_aplicacion')->count();

        if ($pendientes) {
            $faltan[] = $pendientes === 1 ? 'Falta registrar 1 aplicación.' : "Faltan registrar {$pendientes} aplicaciones.";
        }

        if (! $plan['control']) {
            $faltan[] = $pendientes
                ? "Falta la revisión de control, {$dias} días después de la última aplicación."
                : 'Falta la revisión de control, desde el '.Carbon::parse($plan['desde_control'])->format('d/m/Y').'.';
        } elseif ($plan['control']->pct_plantas_afectadas > $meta) {
            $faltan[] = 'La afectación del control ('.$this->numero($plan['control']->pct_plantas_afectadas)." %) supera la meta de {$meta} %.";
        }

        return $faltan;
    }

    public function resolver(Alerta $alerta, array $datos, User $usuario): void
    {
        $this->exigirAbierta($alerta);

        $alerta->load('aplicaciones', 'seguimientos');
        $faltan = $this->pendientesParaResolver($alerta);
        $justificacion = (string) ($datos['justificacion'] ?? '');

        if ($faltan && mb_strlen($justificacion) < 30) {
            throw ValidationException::withMessages([
                'justificacion' => 'Para cerrar sin evidencia completa, justifica con al menos 30 caracteres.',
                'requisitos' => $faltan,
            ]);
        }

        DB::transaction(function () use ($alerta, $usuario, $faltan, $justificacion, $datos) {
            if ($faltan) {
                $this->anotar($alerta, $usuario->id, 'Nota', self::SIN_EVIDENCIA.': '.$justificacion);
            }

            // Resolver se permite desde cualquier estado abierto: las reglas son las de evidencia.
            $anterior = self::ETIQUETAS[$alerta->estado_seguimiento ?? 'Nueva'];

            $alerta->update([
                'estado_seguimiento' => 'Resuelta',
                'estado' => 'Atendida',
                'fecha_resolucion' => now(),
                'proxima_revision' => null,
                'resultado_seguimiento' => $faltan ? $alerta->resultado_seguimiento : 'Controlado',
            ]);

            $this->anotar($alerta, $usuario->id, 'Estado', trim("{$anterior} → Resuelta. ".($datos['observaciones'] ?? '')));
        });
    }

    // ------------------------------------------------------------------ reincidencia

    public function esControl(DiagnosticoCNN $diagnostico): bool
    {
        return Seguimiento::where('id_diagnostico', $diagnostico->id)->where('tipo', 'Revision')->exists();
    }

    /** Alerta resuelta hace poco de la misma enfermedad y parcela que este diagnóstico. */
    public function reincidente(DiagnosticoCNN $diagnostico, ?int $idEnfermedad = null): ?Alerta
    {
        $parcela = $diagnostico->inspeccion?->id_parcela;
        $enfermedad = $idEnfermedad ?? $diagnostico->id_enfermedad;

        if (! $parcela || ! $enfermedad) {
            return null;
        }

        return Alerta::where('estado_seguimiento', 'Resuelta')
            ->where('fecha_resolucion', '>=', Fecha::ahora()->subDays(config('agricola.dias_reincidencia'))->startOfDay())
            ->whereHas('diagnostico', fn ($d) => $d->where('id_enfermedad', $enfermedad)
                ->whereHas('inspeccion', fn ($i) => $i->where('id_parcela', $parcela)))
            ->latest('fecha_resolucion')
            ->first();
    }

    public function reabrir(Alerta $alerta, DiagnosticoCNN $diagnostico, int $idUsuario): void
    {
        $texto = self::REINCIDENCIA.': se confirmó '.$diagnostico->enfermedad?->nombre_comun
            .' otra vez en la parcela. La alerta resuelta el '.$alerta->fecha_resolucion->format('d/m/Y').' se reabre.';

        $alerta->update([
            'estado_seguimiento' => 'Reincidente',
            'estado' => 'Activa',
            'leida' => false,
            'fecha_resolucion' => null,
            'resultado_seguimiento' => 'Empeorando',
            'progreso_seguimiento' => 0,
            'proxima_revision' => Fecha::ahora()->addDays(config('agricola.dias_revision'))->toDateString(),
        ]);

        $this->anotar($alerta, $idUsuario, 'Estado', $texto, [
            'id_diagnostico' => $diagnostico->id,
            'pct_plantas_afectadas' => $diagnostico->inspeccion()->value('pct_plantas_afectadas'),
            'nivel_severidad' => $diagnostico->nivel_severidad,
        ]);
    }

    // ------------------------------------------------------------------ lectura

    public function ficha(Alerta $alerta, User $usuario): array
    {
        $alerta->load([
            'diagnostico.enfermedad.productosRecomendados.inventarios',
            'diagnostico.inspeccion.parcela.productor.comunidad:id,nombre_comunidad',
            'responsable:id,name,paterno,materno',
            'aplicaciones.producto:id,nombre_producto,unidad_medida',
            'aplicaciones.usuario:id,name,paterno,materno',
            'seguimientos.usuario:id,name,paterno,materno',
            'seguimientos.diagnostico.enfermedad:id,nombre_comun',
        ]);

        $plan = $this->plan($alerta);
        $origen = $alerta->diagnostico;
        $parcela = $origen?->inspeccion?->parcela;
        $inicial = $origen?->inspeccion?->pct_plantas_afectadas;
        // Incluye el porcentaje con el que se reabrió la alerta, si hubo reincidencia.
        $revisiones = $alerta->seguimientos->whereNotNull('pct_plantas_afectadas')->sortBy([['fecha', 'asc'], ['id', 'asc']])->values();
        $ultima = $revisiones->last();
        $conFoto = $revisiones->filter(fn ($r) => $r->diagnostico)->last()?->diagnostico;
        $proxima = collect($plan['aplicaciones'])->whereNull('fecha_aplicacion')->sortBy('fecha_programada')->first()?->fecha_programada;
        $cerrada = in_array($alerta->estado_seguimiento, self::CERRADOS, true);
        $foto = fn (?DiagnosticoCNN $d) => $d ? [
            'foto' => $d->ruta_fotografia, 'mapa' => $d->ruta_mapa_calor,
            'confianza' => (float) $d->porcentaje_confianza, 'enfermedad' => $d->enfermedad?->nombre_comun,
            'fecha' => $d->created_at?->toDateString(),
        ] : null;

        $evolucion = $revisiones->map(fn ($r) => ['fecha' => $r->fecha->toDateString(), 'pct' => $r->pct_plantas_afectadas]);

        if ($inicial !== null) {
            $evolucion->prepend(['fecha' => $alerta->fecha_emision?->toDateString(), 'pct' => (float) $inicial]);
        }

        $bitacora = $alerta->seguimientos
            ->sortByDesc(fn ($s) => $s->created_at->format('Y-m-d H:i:s').str_pad((string) $s->id, 10, '0', STR_PAD_LEFT))
            ->map(fn ($s) => [
                'id' => $s->id, 'tipo' => $s->tipo, 'fecha' => $s->fecha->toDateString(),
                'usuario' => $this->nombre($s->usuario), 'texto' => $s->observaciones,
                'pct' => $s->pct_plantas_afectadas, 'severidad' => $s->nivel_severidad,
            ])->values();

        // Lo escrito antes de que existiera la bitácora se muestra sin crear filas.
        $anterior = collect([$alerta->accion_tomada, $alerta->observacion_cierre])->filter()->implode(' · ');

        if ($anterior !== '') {
            $bitacora->push([
                'id' => 0, 'tipo' => 'Anterior', 'fecha' => ($alerta->fecha_resolucion ?? $alerta->updated_at)?->toDateString(),
                'usuario' => null, 'texto' => $anterior, 'pct' => null, 'severidad' => null,
            ]);
        }

        return [
            'alerta' => [
                'id' => $alerta->id,
                'titulo' => $alerta->titulo,
                'mensaje' => $alerta->mensaje,
                'nivel_riesgo' => $alerta->nivel_riesgo,
                'puntaje_prioridad' => $alerta->puntaje_prioridad,
                'motivos_prioridad' => $alerta->motivos_prioridad,
                'accion_recomendada' => $alerta->accion_recomendada,
                'estado_seguimiento' => $alerta->estado_seguimiento,
                'fecha_emision' => $alerta->fecha_emision?->toDateString(),
                'proxima_revision' => $alerta->proxima_revision?->toDateString(),
                'dias_atraso' => $alerta->dias_atraso,
                'plan_manejo' => $alerta->plan_manejo,
                'id_responsable' => $alerta->id_responsable,
                'responsable' => $this->nombre($alerta->responsable),
                'enfermedad' => $origen?->enfermedad?->nombre_comun,
                'parcela' => $parcela?->nombre_visible,
                'id_parcela' => $parcela?->id,
                'productor' => $parcela?->productor?->nombre_completo,
                'comunidad' => $parcela?->productor?->comunidad?->nombre_comunidad,
            ],
            'indicadores' => [
                'afectacion_inicial' => $inicial !== null ? (float) $inicial : null,
                'afectacion_actual' => $ultima?->pct_plantas_afectadas,
                'aplicaciones_hechas' => collect($plan['aplicaciones'])->whereNotNull('fecha_aplicacion')->count(),
                'aplicaciones_planificadas' => collect($plan['aplicaciones'])->count(),
                'proxima_aplicacion' => $proxima?->toDateString(),
                'confianza_antes' => $origen ? (float) $origen->porcentaje_confianza : null,
                'confianza_control' => $conFoto ? (float) $conFoto->porcentaje_confianza : null,
                'enfermedad_control' => $conFoto?->enfermedad?->nombre_comun,
            ],
            'meta' => config('agricola.meta_afectacion'),
            'evolucion' => $evolucion->values(),
            'fotos' => ['antes' => $foto($origen), 'despues' => $foto($conFoto)],
            'calendario' => $plan['calendario'],
            'aplicaciones' => collect($plan['aplicaciones'])->map(fn ($a) => [
                'id' => $a->id, 'nro' => $a->nro_aplicacion, 'producto' => $a->producto?->nombre_producto,
                'dosis' => $a->dosis, 'unidad' => $a->unidad,
                'fecha_programada' => $a->fecha_programada->toDateString(),
                'fecha_aplicacion' => $a->fecha_aplicacion?->toDateString(),
                'usuario' => $this->nombre($a->usuario),
            ])->values(),
            'bitacora' => $bitacora,
            'pendientes' => $cerrada ? [] : $this->pendientesParaResolver($alerta),
            'recomendados' => $origen?->enfermedad?->productosRecomendados->map(fn ($p) => [
                'id' => $p->id, 'nombre' => $p->nombre_producto, 'unidad' => $p->unidad_medida,
                'dosis' => $p->pivot->dosis_recomendada, 'stock' => (float) $p->inventarios->sum('stock_actual'),
            ])->values() ?? [],
            'puede' => array_map(fn ($v) => $v && ! $cerrada, $this->permisos($usuario)),
        ];
    }

    /** Aplicaciones y revisiones que el usuario tiene que hacer hoy (o ya están atrasadas). */
    public function tareas(User $usuario): array
    {
        $hoy = Fecha::hoy();

        $alertas = Alerta::with([
            'aplicaciones.producto:id,nombre_producto',
            'seguimientos',
            'diagnostico.enfermedad:id,nombre_comun',
            'diagnostico.inspeccion.parcela:id,codigo_parcela,nombre_referencial,id_productor',
            'diagnostico.inspeccion.parcela.productor:id,nombre_completo',
        ])
            ->where('id_responsable', $usuario->id)
            ->whereNotIn('estado_seguimiento', [...self::CERRADOS, 'Nueva'])
            ->get();

        $tareas = [];

        foreach ($alertas as $alerta) {
            $plan = $this->plan($alerta);
            $base = [
                'id_alerta' => $alerta->id,
                'enfermedad' => $alerta->diagnostico?->enfermedad?->nombre_comun,
                'parcela' => $alerta->diagnostico?->inspeccion?->parcela?->nombre_visible,
                'productor' => $alerta->diagnostico?->inspeccion?->parcela?->productor?->nombre_completo,
            ];

            foreach (collect($plan['aplicaciones'])->whereNull('fecha_aplicacion') as $a) {
                if ($a->fecha_programada->toDateString() <= $hoy) {
                    $tareas[] = $base + [
                        'tipo' => 'aplicacion', 'id' => $a->id, 'fecha' => $a->fecha_programada->toDateString(),
                        'producto' => $a->producto?->nombre_producto, 'dosis' => $a->dosis, 'unidad' => $a->unidad,
                    ];
                }
            }

            $revision = $alerta->proxima_revision?->toDateString();
            $esperaAplicacion = $plan['planificadas'] && collect($plan['aplicaciones'])->whereNotNull('fecha_aplicacion')->isEmpty();

            if ($revision && $revision <= $hoy && ! $esperaAplicacion) {
                $tareas[] = $base + ['tipo' => 'revision', 'id' => $alerta->id, 'fecha' => $revision];
            }
        }

        usort($tareas, fn ($a, $b) => $a['fecha'] <=> $b['fecha']);

        return $tareas;
    }

    private function nombre(?User $u): ?string
    {
        return $u ? trim($u->name.' '.$u->paterno) : null;
    }

    private function numero(float|string $valor): string
    {
        return rtrim(rtrim(number_format((float) $valor, 3, ',', '.'), '0'), ',');
    }
}
