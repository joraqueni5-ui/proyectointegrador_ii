<?php

namespace App\Http\Requests\Alerta;

use App\Support\Fecha;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PlanificarRequest extends FormRequest
{
    public const UNIDADES = ['kg/ha', 'L/ha', 'g/L'];

    public function authorize(): bool
    {
        return (bool) $this->user()?->tieneRol(['Superadmin', 'Administrador', 'Agrónomo']);
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'Solo el agrónomo o un administrador pueden planificar tratamientos.');
    }

    public function rules(): array
    {
        $roles = DB::table('roles')->whereIn('nombre', ['Superadmin', 'Administrador', 'Agrónomo', 'Técnico'])->pluck('id');

        return [
            'id_responsable' => ['required', 'integer', Rule::exists('users', 'id')->where('activo', true)->whereIn('id_rol', $roles->all())],
            'productos' => ['required', 'array', 'min:1', 'max:4'],
            'productos.*.id_producto' => ['required', 'integer', 'distinct', Rule::exists('productos', 'id')->where('activo', true)],
            'productos.*.dosis' => ['required', 'numeric', 'gt:0', 'max:10000', 'decimal:0,3'],
            'productos.*.unidad' => ['required', Rule::in(self::UNIDADES)],
            'numero' => ['required', 'integer', 'between:1,6'],
            'intervalo' => ['nullable', 'required_unless:numero,1', 'integer', 'between:1,60'],
            'fecha_inicio' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.Fecha::hoy()],
            'justificacion' => ['nullable', 'string', 'max:1000'],
            'indicaciones' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'id_responsable.required' => 'Asigna un responsable.',
            'id_responsable.exists' => 'El responsable debe ser un usuario activo de campo o de dirección técnica.',
            'productos.required' => 'Elige al menos un producto.',
            'productos.max' => 'El plan admite hasta 4 productos.',
            'productos.*.id_producto.required' => 'Elige el producto.',
            'productos.*.id_producto.distinct' => 'No repitas el mismo producto.',
            'productos.*.id_producto.exists' => 'El producto no existe o está inactivo.',
            'productos.*.dosis.required' => 'Indica la dosis.',
            'productos.*.dosis.gt' => 'La dosis debe ser mayor que 0.',
            'productos.*.dosis.max' => 'La dosis no puede superar 10.000.',
            'productos.*.dosis.decimal' => 'La dosis admite hasta 3 decimales.',
            'productos.*.unidad.required' => 'Elige la unidad.',
            'productos.*.unidad.in' => 'La unidad debe ser kg/ha, L/ha o g/L.',
            'numero.required' => 'Indica cuántas aplicaciones.',
            'numero.between' => 'Las aplicaciones deben ser de 1 a 6.',
            'intervalo.required_unless' => 'Indica cada cuántos días se aplica.',
            'intervalo.between' => 'El intervalo debe estar entre 1 y 60 días.',
            'fecha_inicio.required' => 'Indica la fecha de la primera aplicación.',
            'fecha_inicio.after_or_equal' => 'La primera aplicación no puede ser anterior a hoy.',
        ];
    }
}
