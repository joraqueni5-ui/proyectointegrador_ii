<?php

namespace App\Support;

use App\Models\Almacen;
use App\Models\Enfermedad;
use App\Models\Parcela;
use App\Models\Producto;
use App\Models\Productor;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Formato boliviano para los reportes PDF y Excel (B10): miles con punto, decimales con coma,
 * fechas dd/mm/aaaa, etiquetas en español y nombres en lugar de identificadores.
 */
class FormatoReporte
{
    private const ETIQUETAS = [
        'fecha_inicio' => 'Desde',
        'fecha_fin' => 'Hasta',
        'id_productor' => 'Productor',
        'id_producto' => 'Producto',
        'id_almacen' => 'Almacén',
        'id_usuario' => 'Usuario',
        'id_responsable' => 'Responsable',
        'id_aprobador' => 'Aprobador',
        'id_parcela' => 'Parcela',
        'id_enfermedad' => 'Enfermedad',
        'metodo_pago' => 'Método de pago',
        'tipo_movimiento' => 'Tipo de movimiento',
        'monto_min' => 'Monto mínimo (Bs)',
        'monto_max' => 'Monto máximo (Bs)',
        'tipo_inspeccion' => 'Tipo de inspección',
        'estado_inspeccion' => 'Estado de la inspección',
        'nivel_severidad' => 'Severidad',
        'estado_validacion' => 'Validación',
        'nivel_riesgo' => 'Nivel de riesgo',
        'estado_alerta' => 'Estado de la alerta',
        'busqueda' => 'Búsqueda',
        'categoria' => 'Categoría',
        'total_facturas' => 'Ventas',
        'total_vendido' => 'Total vendido (Bs)',
        'total_pendiente' => 'Por cobrar (Bs)',
        'monto_total' => 'Monto total (Bs)',
        'valor_total' => 'Valor total (Bs)',
        'valor_inventario' => 'Valor del inventario (Bs)',
        'parcelas_evaluadas' => 'Parcelas evaluadas',
        'productores_atendidos' => 'Productores atendidos',
        'diagnosticos' => 'Diagnósticos',
        'riesgo_alto_critico' => 'Riesgo alto o crítico',
        'enfermedad_principal' => 'Enfermedad principal',
        'riesgo_principal' => 'Riesgo principal',
        'estado_predominante' => 'Estado predominante',
        'alertas_tratadas' => 'Alertas tratadas',
        'tiempo_medio_resolucion' => 'Tiempo medio de resolución',
        'resueltas_a_tiempo' => 'Resueltas a tiempo',
        'cerradas_sin_evidencia' => 'Cerradas sin evidencia completa',
        'reincidencia' => 'Reincidencia',
    ];

    private const MODELOS = [
        'id_productor' => [Productor::class, 'nombre_completo'],
        'id_producto' => [Producto::class, 'nombre_producto'],
        'id_almacen' => [Almacen::class, 'nombre_almacen'],
        'id_enfermedad' => [Enfermedad::class, 'nombre_comun'],
    ];

    /** Un número con formato boliviano; textos y fechas quedan como están; vacío → «—». */
    public static function valor(mixed $valor): string
    {
        if ($valor === null || $valor === '') {
            return '—';
        }

        if (is_bool($valor)) {
            return $valor ? 'Sí' : 'No';
        }

        if (is_int($valor)) {
            return number_format($valor, 0, ',', '.');
        }

        if (is_float($valor)) {
            return number_format($valor, 2, ',', '.');
        }

        return (string) $valor;
    }

    public static function etiqueta(string $clave): string
    {
        return self::ETIQUETAS[$clave] ?? Str::ucfirst(str_replace('_', ' ', $clave));
    }

    /** Filtros aplicados como «Etiqueta => valor legible» (nombres en vez de id, fechas dd/mm/aaaa). */
    public static function filtros(array $filtros): array
    {
        $legibles = [];

        foreach ($filtros as $clave => $valor) {
            if ($valor === null || $valor === '') {
                continue;
            }

            $legibles[self::etiqueta($clave)] = self::valorFiltro($clave, $valor);
        }

        return $legibles;
    }

    private static function valorFiltro(string $clave, mixed $valor): string
    {
        if (in_array($clave, ['fecha_inicio', 'fecha_fin'], true)) {
            try {
                return Carbon::parse($valor)->format('d/m/Y');
            } catch (\Throwable) {
                return (string) $valor;
            }
        }

        if (isset(self::MODELOS[$clave])) {
            [$modelo, $campo] = self::MODELOS[$clave];

            return (string) ($modelo::query()->whereKey($valor)->value($campo) ?? "#{$valor}");
        }

        if ($clave === 'id_parcela') {
            return Parcela::query()->find($valor)?->nombre_visible ?? "#{$valor}";
        }

        if (in_array($clave, ['id_usuario', 'id_responsable', 'id_aprobador'], true)) {
            $u = User::query()->find($valor, ['id', 'name', 'paterno', 'materno']);

            return $u ? trim(implode(' ', array_filter([$u->name, $u->paterno, $u->materno]))) : "#{$valor}";
        }

        if (in_array($clave, ['monto_min', 'monto_max'], true) && is_numeric($valor)) {
            return number_format((float) $valor, 2, ',', '.');
        }

        return str_replace('_', ' ', (string) $valor);
    }

    /** «Del 01/12/2026 al 08/12/2026», «Desde …», «Hasta …» o «Todo el periodo». */
    public static function periodo(array $filtros): string
    {
        $f = fn ($v) => Carbon::parse($v)->format('d/m/Y');
        $desde = $filtros['fecha_inicio'] ?? null;
        $hasta = $filtros['fecha_fin'] ?? null;

        return match (true) {
            $desde && $hasta => 'Del '.$f($desde).' al '.$f($hasta),
            (bool) $desde => 'Desde el '.$f($desde),
            (bool) $hasta => 'Hasta el '.$f($hasta),
            default => 'Todo el periodo',
        };
    }

    public static function generado(): string
    {
        return Fecha::ahora()->format('d/m/Y H:i');
    }

    /** «reporte-de-ventas_08-12-2026.pdf» (sin espacios ni tildes, legible). */
    public static function archivo(string $titulo, string $extension): string
    {
        return Str::slug($titulo).'_'.Fecha::ahora()->format('d-m-Y_His').'.'.$extension;
    }
}
