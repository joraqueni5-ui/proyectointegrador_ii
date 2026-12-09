<?php

namespace App\Services\Comercial;

use App\DTOs\Comercial\MovimientoDTO;
use App\Exceptions\ReglaNegocioException;
use App\Models\Almacen;
use App\Models\Inventario;
use App\Models\Movimiento;
use App\Models\Producto;
use App\Support\Paginacion;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MovimientoService
{
    public function listar(array $filtros = []): LengthAwarePaginator
    {
        $idProducto = $filtros['id_producto'] ?? null;
        $idAlmacen = $filtros['id_almacen'] ?? null;
        $tipo = $filtros['tipo'] ?? null;
        $perPage = Paginacion::porPagina($filtros['per_page'] ?? null, 20);

        return Movimiento::with([
            'producto:id,codigo_producto,nombre_producto,categoria,unidad_medida',
            'almacen:id,nombre_almacen',
            'usuario:id,name,paterno,materno',
            'factura:id,nro_factura',
        ])
            ->when($idProducto, fn ($q) => $q->where('id_producto', $idProducto))
            ->when($idAlmacen, fn ($q) => $q->where('id_almacen', $idAlmacen))
            ->when($tipo, fn ($q) => $q->where('tipo', $tipo))
            ->orderBy('fecha_movimiento', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($perPage)
            // El stock total del producto no se usa en este listado: evita una consulta por fila.
            ->through(fn ($m) => tap($m, fn ($x) => $x->producto?->makeHidden('stock_total')));
    }

    public function registrar(MovimientoDTO $dto): Movimiento
    {
        return DB::transaction(function () use ($dto) {
            $producto = Producto::findOrFail($dto->id_producto);
            $almacen = Almacen::findOrFail($dto->id_almacen);

            if (! $producto->activo) {
                throw new ReglaNegocioException('No se puede registrar movimiento para un producto inactivo.');
            }

            if ($almacen->estado !== 'Activo') {
                throw new ReglaNegocioException('No se puede registrar movimiento en un almacén inactivo.');
            }

            $this->validarMotivoSegunTipo($dto->tipo, $dto->motivo);

            $clave = [
                'id_producto' => $dto->id_producto,
                'id_almacen' => $dto->id_almacen,
            ];

            // Se bloquea la fila para que dos operaciones simultáneas
            // no lean el mismo stock y lo dejen negativo.
            $inventario = Inventario::where($clave)->lockForUpdate()->first()
                ?? Inventario::create([
                    ...$clave,
                    'stock_actual' => 0,
                    'stock_minimo' => $producto->stock_minimo ?? 0,
                    'stock_maximo' => 9999,
                    'ultima_actualizacion' => now(),
                ]);

            $stockAnterior = (float) $inventario->stock_actual;

            $stockPosterior = match ($dto->tipo) {
                'Entrada' => $stockAnterior + $dto->cantidad,
                'Salida' => $stockAnterior - $dto->cantidad,
                default => $stockAnterior,
            };

            if ($stockPosterior < 0) {
                throw new ReglaNegocioException(
                    "Stock insuficiente. Stock actual: {$stockAnterior} {$producto->unidad_medida}"
                );
            }

            $inventario->update([
                'stock_actual' => $stockPosterior,
                'fecha_vencimiento' => $this->nuevoVencimiento($inventario, $dto, $stockAnterior, $stockPosterior),
                'ultima_actualizacion' => now(),
            ]);

            $datos = $dto->toArray();

            if ($dto->por_vencimiento) {
                $datos['observaciones'] = trim('Ajuste por vencimiento. '.($datos['observaciones'] ?? ''));
            }

            return Movimiento::create([
                ...$datos,
                'stock_anterior' => $stockAnterior,
                'stock_posterior' => $stockPosterior,
            ])->load([
                'producto:id,codigo_producto,nombre_producto,categoria,unidad_medida',
                'almacen:id,nombre_almacen',
                'usuario:id,name,paterno,materno',
                'factura:id,nro_factura',
            ]);
        });
    }

    /**
     * Vencimiento más próximo del stock del almacén (B8):
     * - sin stock después del movimiento → sin fecha;
     * - entrada con fecha: se toma si no había stock o fecha, o si la nueva es anterior a la guardada;
     * - ajuste por vencimiento con stock restante: exige la fecha del siguiente lote y la guarda.
     */
    private function nuevoVencimiento(Inventario $inventario, MovimientoDTO $dto, float $antes, float $despues): ?string
    {
        $actual = $inventario->fecha_vencimiento?->toDateString();

        if ($despues <= 0) {
            return null;
        }

        if ($dto->por_vencimiento) {
            if (! $dto->fecha_vencimiento_siguiente) {
                throw ValidationException::withMessages([
                    'fecha_vencimiento_siguiente' => 'Quedan '.rtrim(rtrim(number_format($despues, 3, ',', '.'), '0'), ',').' en el almacén: indica la fecha de vencimiento del siguiente lote.',
                ]);
            }

            return $dto->fecha_vencimiento_siguiente;
        }

        if ($dto->tipo === 'Entrada' && $dto->fecha_vencimiento) {
            if ($antes <= 0 || ! $actual || $dto->fecha_vencimiento < $actual) {
                return $dto->fecha_vencimiento;
            }
        }

        return $actual;
    }

    private function validarMotivoSegunTipo(string $tipo, string $motivo): void
    {
        $motivosEntrada = [
            'Compra',
            'Devolucion',
            'Ajuste_entrada',
            'Traslado_entrada',
            'Otro',
        ];

        $motivosSalida = [
            'Venta',
            'Ajuste_salida',
            'Traslado_salida',
            'Otro',
        ];

        if ($tipo === 'Entrada' && ! in_array($motivo, $motivosEntrada, true)) {
            throw new ReglaNegocioException('El motivo seleccionado no corresponde a un movimiento de entrada.');
        }

        if ($tipo === 'Salida' && ! in_array($motivo, $motivosSalida, true)) {
            throw new ReglaNegocioException('El motivo seleccionado no corresponde a un movimiento de salida.');
        }
    }
}
