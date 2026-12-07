<?php

/*
| Diagnósticos CNN: cuándo un pendiente se marca «Con duda» en la lista y en la validación.
| Un diagnóstico pendiente tiene duda si la confianza de la CNN es menor que `duda_confianza` (%)
| o si la diferencia entre la 1.ª y la 2.ª clase es menor que `duda_margen` (puntos), cuando ese
| dato existe (diagnósticos desde la etapa 2). Son umbrales de revisión, no cambian el modelo.
*/

return [
    'duda_confianza' => (float) env('DIAGNOSTICO_DUDA_CONFIANZA', 70),
    'duda_margen' => (float) env('DIAGNOSTICO_DUDA_MARGEN', 15),
];
