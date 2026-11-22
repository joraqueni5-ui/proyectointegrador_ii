<?php

namespace App\Http\Requests\Agricola;

use App\Models\Parcela;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Un productor no puede tener dos parcelas con el mismo nombre. Se compara sin mayúsculas, tildes
 * ni espacios de más. Al editar solo se valida si el nombre cambió (las parcelas existentes con
 * nombre repetido se pueden seguir editando sin tocar el nombre).
 */
trait ValidaNombreParcelaUnico
{
    public static function normalizarNombreParcela(?string $nombre): string
    {
        return (string) Str::of((string) $nombre)->ascii()->lower()->squish();
    }

    protected function validarNombreUnicoPorProductor(Validator $validator, ?Parcela $actual = null): void
    {
        if ($validator->errors()->has('nombre_referencial') || $validator->errors()->has('id_productor')) {
            return;
        }

        $nombre = $this->input('nombre_referencial');

        if ($nombre === null || trim((string) $nombre) === '') {
            return;
        }

        $normalizado = self::normalizarNombreParcela($nombre);

        // Al editar sin cambiar el nombre no se vuelve a validar.
        if ($actual && self::normalizarNombreParcela($actual->nombre_referencial) === $normalizado
            && (int) $this->input('id_productor', $actual->id_productor) === (int) $actual->id_productor) {
            return;
        }

        $idProductor = $this->input('id_productor', $actual?->id_productor);

        if (! $idProductor) {
            return;
        }

        $repetida = Parcela::where('id_productor', $idProductor)
            ->when($actual, fn ($q) => $q->where('id', '!=', $actual->id))
            ->whereNotNull('nombre_referencial')
            ->get(['id', 'codigo_parcela', 'nombre_referencial'])
            ->first(fn ($p) => self::normalizarNombreParcela($p->nombre_referencial) === $normalizado);

        if ($repetida) {
            $validator->errors()->add(
                'nombre_referencial',
                'Este productor ya tiene una parcela llamada "'.$repetida->nombre_referencial.'" ('.$repetida->codigo_parcela.'). '
                .'Usa otro nombre, por ejemplo "'.$repetida->nombre_referencial.' 2" o un nombre de referencia del lugar.'
            );
        }
    }
}
