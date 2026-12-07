<?php

/*
| Riesgo de tizón tardío (Phytophthora infestans) por clima — criterio de Hutton.
|
| Un día «cumple» si la temperatura mínima es ≥ temperatura_minima (°C) y hay al menos
| horas_humedad horas con humedad relativa ≥ humedad (%).
|   Alto:  2 días seguidos que cumplen (se marcan los dos).
|   Medio: un solo día que cumple, o un día que «casi cumple»: mínima a no más de
|          margen_temperatura °C del umbral y al menos (horas_humedad − margen_horas) horas húmedas.
|   Bajo:  el resto.
|
| IMPORTANTE: el criterio de Hutton se definió para Europa (T_min = 10 °C, 6 h). En el altiplano
| boliviano la mínima suele bajar de 10 °C, así que casi todos los días saldrán «Bajo». Estos
| umbrales deben calibrarse con PROINPA antes de usarlos para decidir; por eso la interfaz muestra
| el resultado como «Referencial».
*/

return [
    'url' => env('OPEN_METEO_URL', 'https://api.open-meteo.com/v1/forecast'),
    'timeout_segundos' => (int) env('OPEN_METEO_TIMEOUT', 8),
    // Ruta a un paquete de certificados (.crt/.pem) si PHP no tiene uno configurado
    // (cURL error 60). Vacío = el que tenga PHP. Nunca se desactiva la verificación.
    'ca_bundle' => env('OPEN_METEO_CA_BUNDLE'),
    'cache_horas' => 3,
    'zona_horaria' => 'America/La_Paz',
    'dias' => 7,

    'temperatura_minima' => (float) env('TIZON_TEMPERATURA_MINIMA', 10),
    'horas_humedad' => (int) env('TIZON_HORAS_HUMEDAD', 6),
    'humedad' => (float) env('TIZON_HUMEDAD', 90),
    'margen_temperatura' => (float) env('TIZON_MARGEN_TEMPERATURA', 2),
    'margen_horas' => (int) env('TIZON_MARGEN_HORAS', 2),

    // Con menos horas que estas en un día, el día queda «sin datos».
    'horas_minimas_por_dia' => 20,
];
