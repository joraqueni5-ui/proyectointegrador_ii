<?php

namespace App\Http\Requests\Alerta;

use App\Support\Fecha;
use Illuminate\Foundation\Http\FormRequest;

class AplicacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->tieneRol(['Superadmin', 'Administrador', 'Agrónomo', 'Técnico']);
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'No tienes permiso para registrar aplicaciones.');
    }

    public function rules(): array
    {
        return [
            'fecha_aplicacion' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Fecha::hoy()],
            'dosis' => ['required', 'numeric', 'gt:0', 'max:10000', 'decimal:0,3'],
            'id_factura' => ['nullable', 'integer'],
            'id_movimiento' => ['nullable', 'integer'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'fecha_aplicacion.required' => 'Indica la fecha de aplicación.',
            'fecha_aplicacion.before_or_equal' => 'La fecha de aplicación no puede ser futura.',
            'dosis.required' => 'Indica la dosis aplicada.',
            'dosis.gt' => 'La dosis debe ser mayor que 0.',
            'dosis.max' => 'La dosis no puede superar 10.000.',
            'dosis.decimal' => 'La dosis admite hasta 3 decimales.',
        ];
    }
}
