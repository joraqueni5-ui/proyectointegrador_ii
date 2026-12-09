<?php

namespace App\Http\Requests\Diagnostico;

use App\Models\Inspeccion;
use Illuminate\Validation\Validator;

/**
 * Un técnico no puede tener dos inspecciones a menos de 1 hora en la misma fecha.
 */
trait ValidaTecnicoDisponible
{
    protected function validarTecnicoDisponible(Validator $validator, ?Inspeccion $actual = null): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $idUsuario = $this->input('id_usuario', $actual?->id_usuario);
        $fecha = $this->input('fecha_visita', $actual?->fecha_visita?->toDateString());
        $hora = $this->input('hora_visita', $actual?->hora_visita);

        if (! $idUsuario || ! $fecha || ! $hora) {
            return;
        }

        $hora = substr((string) $hora, 0, 5);

        // B4: choque = otra visita del mismo técnico a menos de 1 hora (antes solo la misma hora exacta).
        $choque = Inspeccion::where('id_usuario', $idUsuario)
            ->whereDate('fecha_visita', $fecha)
            ->whereNotNull('hora_visita')
            ->whereRaw('abs(extract(epoch from (hora_visita - ?::time))) < 3600', [$hora.':00'])
            ->whereNotIn('estado', ['No_realizada'])
            ->when($actual, fn ($q) => $q->where('id', '!=', $actual->id))
            ->orderBy('hora_visita')
            ->first(['id', 'hora_visita']);

        if ($choque) {
            $otra = substr((string) $choque->hora_visita, 0, 5);
            $dia = \Carbon\Carbon::parse($fecha)->format('d/m/Y');
            $validator->errors()->add('hora_visita', "El técnico ya tiene otra inspección el {$dia} a las {$otra}: deja al menos 1 hora entre visitas o elige otro técnico.");
        }
    }
}
