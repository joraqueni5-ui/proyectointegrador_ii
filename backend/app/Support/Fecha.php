<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * «Hoy» y «ahora» del sistema, siempre en la zona de la aplicación (APP_TIMEZONE, America/La_Paz).
 * Único lugar del backend para pedir la fecha de hoy; el frontend tiene su espejo en
 * src/utils/fechas.js (hoyIso). A las 21:00 de La Paz ya es el día siguiente en UTC: por eso nunca
 * se calcula «hoy» con la hora UTC.
 */
class Fecha
{
    public static function zona(): string
    {
        return (string) config('app.timezone', 'America/La_Paz');
    }

    public static function ahora(): Carbon
    {
        return Carbon::now(self::zona());
    }

    /** AAAA-MM-DD de hoy en La Paz. */
    public static function hoy(): string
    {
        return self::ahora()->toDateString();
    }
}
