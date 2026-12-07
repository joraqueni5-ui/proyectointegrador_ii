<?php

namespace App\Http\Requests\Diagnostico;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Datos de una validación todavía no guardada, para calcular qué alerta se crearía.
 * Mismas reglas de formato que ValidarDiagnosticoRequest, pero nada es obligatorio salvo el estado:
 * la vista previa se pide mientras el agrónomo completa el formulario.
 */
class VistaPreviaAlertaRequest extends FormRequest
{
    public const SEVERIDADES = ['Sin_afeccion', 'Leve', 'Moderada', 'Severa', 'Muy_severa'];

    public function authorize(): bool
    {
        return (bool) $this->user()?->tieneAlgunoDeEstosPermisos(['validar_diagnosticos']);
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'Solo un agrónomo o un administrador puede validar diagnósticos.');
    }

    protected function prepareForValidation(): void
    {
        foreach (['id_enfermedad', 'nivel_severidad', 'pct_plantas_afectadas'] as $campo) {
            if ($this->input($campo) === '') {
                $this->merge([$campo => null]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'estado_validacion' => ['required', 'in:Confirmado,Corregido,Rechazado'],
            'id_enfermedad' => [
                'nullable',
                'required_if:estado_validacion,Corregido',
                Rule::exists('enfermedades', 'id')->where(fn ($q) => $q->where('activo', true)),
            ],
            'nivel_severidad' => ['nullable', Rule::in(self::SEVERIDADES)],
            'pct_plantas_afectadas' => ['nullable', 'numeric', 'between:0,100'],
        ];
    }

    public function messages(): array
    {
        return [
            'estado_validacion.required' => 'Indica si vas a confirmar, corregir o rechazar.',
            'estado_validacion.in' => 'El estado de validación no es válido.',
            'id_enfermedad.required_if' => 'Elige la enfermedad correcta para ver la alerta que se crearía.',
            'id_enfermedad.exists' => 'La enfermedad seleccionada no existe o está inactiva.',
            'nivel_severidad.in' => 'El nivel de severidad seleccionado no es válido.',
            'pct_plantas_afectadas.numeric' => 'El porcentaje de plantas afectadas debe ser un número.',
            'pct_plantas_afectadas.between' => 'El porcentaje de plantas afectadas debe estar entre 0 y 100.',
        ];
    }
}
