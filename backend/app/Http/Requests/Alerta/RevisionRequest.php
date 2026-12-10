<?php

namespace App\Http\Requests\Alerta;

use App\Support\Fecha;
use Illuminate\Foundation\Http\FormRequest;

class RevisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->tieneRol(['Superadmin', 'Administrador', 'Agrónomo', 'Técnico']);
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'No tienes permiso para registrar revisiones.');
    }

    public function rules(): array
    {
        return [
            'fecha' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.Fecha::hoy()],
            'pct_plantas_afectadas' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            'nivel_severidad' => ['required', 'in:Sin_afeccion,Leve,Moderada,Severa,Muy_severa'],
            'observaciones' => ['nullable', 'string', 'max:1500'],
            'fotografia' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:min_width=160,min_height=160'],
        ];
    }

    public function messages(): array
    {
        return [
            'fecha.before_or_equal' => 'La fecha de la revisión no puede ser futura.',
            'pct_plantas_afectadas.required' => 'Indica el porcentaje de plantas afectadas.',
            'pct_plantas_afectadas.between' => 'El porcentaje debe estar entre 0 y 100.',
            'nivel_severidad.required' => 'Elige la severidad observada.',
            'fotografia.image' => 'El archivo debe ser una imagen.',
            'fotografia.mimes' => 'La imagen debe ser JPG, JPEG, PNG o WEBP.',
            'fotografia.max' => 'La imagen no debe superar los 5 MB.',
            'fotografia.dimensions' => 'La imagen es muy pequeña: debe medir al menos 160 × 160 píxeles.',
            'fotografia.uploaded' => 'No se pudo subir la fotografía. Verifica que no supere los 5 MB.',
        ];
    }
}
