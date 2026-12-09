<?php

namespace App\Http\Requests\Comercial;

use Illuminate\Foundation\Http\FormRequest;

class StoreMovimientoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_producto' => ['required', 'exists:productos,id'],
            'id_almacen' => ['required', 'exists:almacenes,id'],
            'tipo' => ['required', 'in:Entrada,Salida'],
            'cantidad' => ['required', 'numeric', 'min:0.001', 'max:1000000', 'decimal:0,3'],
            'motivo' => [
                'required',
                'in:Compra,Venta,Devolucion,Ajuste_entrada,Ajuste_salida,Traslado_entrada,Traslado_salida,Otro',
            ],
            'observaciones' => ['nullable', 'string'],
            'fecha_movimiento' => ['nullable', 'date', 'before_or_equal:today'],
            // B8: vencimiento del lote que entra (opcional, solo en entradas).
            'fecha_vencimiento' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'prohibited_unless:tipo,Entrada'],
            // B8: ajuste por vencimiento (salida con motivo Ajuste_salida) y fecha del siguiente lote.
            'por_vencimiento' => ['nullable', 'boolean'],
            'fecha_vencimiento_siguiente' => ['nullable', 'date_format:Y-m-d', 'after:today'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'fecha_vencimiento' => $this->fecha_vencimiento ?: null,
            'fecha_vencimiento_siguiente' => $this->fecha_vencimiento_siguiente ?: null,
            'observaciones' => is_string($this->observaciones) ? (trim($this->observaciones) ?: null) : $this->observaciones,
        ]);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->boolean('por_vencimiento') && ($this->input('tipo') !== 'Salida' || $this->input('motivo') !== 'Ajuste_salida')) {
                $validator->errors()->add('por_vencimiento', 'El ajuste por vencimiento es una salida con motivo «Ajuste de salida».');
            }
        });
    }

    public function messages(): array
    {
        return [
            'id_producto.required' => 'Debe seleccionar un producto.',
            'id_producto.exists' => 'El producto seleccionado no existe.',

            'id_almacen.required' => 'Debe seleccionar un almacén.',
            'id_almacen.exists' => 'El almacén seleccionado no existe.',

            'tipo.required' => 'Debe seleccionar el tipo de movimiento.',
            'tipo.in' => 'El tipo de movimiento debe ser Entrada o Salida.',

            'cantidad.required' => 'La cantidad es obligatoria.',
            'cantidad.numeric' => 'La cantidad debe ser numérica.',
            'cantidad.min' => 'La cantidad debe ser mayor a 0.',
            'cantidad.max' => 'La cantidad no puede superar 1.000.000 unidades.',
            'cantidad.decimal' => 'La cantidad admite como máximo 3 decimales.',

            'motivo.required' => 'Debe seleccionar el motivo.',
            'motivo.in' => 'El motivo seleccionado no es válido.',

            'fecha_movimiento.before_or_equal' => 'La fecha del movimiento no puede ser futura.',
            'fecha_vencimiento.date_format' => 'La fecha de vencimiento no es válida (usa día/mes/año).',
            'fecha_vencimiento.after_or_equal' => 'No se puede registrar la entrada de un lote ya vencido: la fecha de vencimiento debe ser hoy o posterior.',
            'fecha_vencimiento.prohibited_unless' => 'La fecha de vencimiento solo se indica en las entradas.',
            'fecha_vencimiento_siguiente.date_format' => 'La fecha del siguiente lote no es válida (usa día/mes/año).',
            'fecha_vencimiento_siguiente.after' => 'El siguiente lote debe vencer después de hoy.',
        ];
    }
}
