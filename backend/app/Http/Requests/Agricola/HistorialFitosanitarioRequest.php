<?php

namespace App\Http\Requests\Agricola;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * GET /api/historial-fitosanitario: historial de una parcela, de las parcelas de un productor o de
 * las de una comunidad (exactamente uno de los tres), con rango de fechas, época y tipos de evento.
 */
class HistorialFitosanitarioRequest extends FormRequest
{
    public const TIPOS = ['siembra', 'inspeccion', 'diagnostico', 'alerta', 'cosecha'];

    public function authorize(): bool
    {
        // Los mismos permisos que la línea de tiempo de una parcela.
        return (bool) $this->user()?->tieneAlgunoDeEstosPermisos(['gestionar_parcelas', 'ver_inspecciones', 'ver_diagnosticos', 'ver_alertas']);
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'No tienes permiso para consultar el historial fitosanitario.');
    }

    public function rules(): array
    {
        return [
            'id_parcela' => ['nullable', 'integer', 'exists:parcelas,id', 'required_without_all:id_productor,id_comunidad'],
            'id_productor' => ['nullable', 'integer', 'exists:productores,id'],
            'id_comunidad' => ['nullable', 'integer', 'exists:comunidades,id'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'epoca' => ['nullable', 'in:primera,segunda'],
            'tipos' => ['nullable', 'array'],
            'tipos.*' => ['in:'.implode(',', self::TIPOS)],
            'limite' => ['nullable', 'integer', 'min:1', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $elegidos = array_filter([$this->input('id_parcela'), $this->input('id_productor'), $this->input('id_comunidad')], fn ($v) => $v !== null && $v !== '');

            if (count($elegidos) > 1) {
                $validator->errors()->add('id_parcela', 'Elige solo una parcela, un productor o una comunidad.');
            }

            $desde = $this->input('desde');
            $hasta = $this->input('hasta');

            if ($desde && $hasta && strtotime($desde) && strtotime($hasta) && (strtotime($hasta) - strtotime($desde)) / 86400 > 1095) {
                $validator->errors()->add('hasta', 'El rango de fechas no puede superar 3 años.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'id_parcela.required_without_all' => 'Elige una parcela, un productor o una comunidad.',
            'id_parcela.exists' => 'La parcela elegida no existe.',
            'id_productor.exists' => 'El productor elegido no existe.',
            'id_comunidad.exists' => 'La comunidad elegida no existe.',
            'desde.date_format' => 'La fecha inicial debe tener el formato AAAA-MM-DD.',
            'hasta.date_format' => 'La fecha final debe tener el formato AAAA-MM-DD.',
            'hasta.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.',
            'epoca.in' => 'La época debe ser «primera» (enero–junio) o «segunda» (julio–diciembre).',
            'tipos.array' => 'Los tipos de evento no son válidos.',
            'tipos.*.in' => 'El tipo de evento seleccionado no es válido.',
            'limite.*' => 'El límite debe estar entre 1 y 500 eventos.',
        ];
    }
}
