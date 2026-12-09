# Decisiones tomadas durante el rediseño (Versión 2)

Decisiones menores tomadas sin consulta, eligiendo la opción más simple y segura. Las decisiones
grandes de cada etapa están en los mensajes de commit y en CLAUDE.md.

| Fecha | Tema | Decisión | Por qué |
|---|---|---|---|
| 2026-12-08 | «Hoy» en todo el sistema | Un único helper por lado: `App\Support\Fecha::hoy()` (backend) y `hoyIso()` / `ahoraIsoLaPaz()` / `saludoLaPaz()` en `src/utils/fechas.js` (frontend), siempre con la zona `America/La_Paz` explícita (Intl con `timeZone`), no con el reloj del equipo | Después de las 20:00, `toISOString()` daba la fecha UTC (mañana) y el servidor la rechazaba como futura |
| 2026-12-08 | Sesión de PostgreSQL | `timezone` de la conexión = APP_TIMEZONE (America/La_Paz) | Las 67 columnas de fecha son `timestamp without time zone` y no hay `now()` en SQL: el cambio solo alinea cualquier uso futuro de `now()`/`CURRENT_DATE` |
| 2026-12-08 | Pruebas del frontend | `npm test` con `node --test` (sin instalar dependencias) para las utilidades puras | El proyecto no tenía pruebas de frontend; así no se agrega un framework nuevo |
| 2026-12-08 | Clima (B6) | `OPEN_METEO_CA_BUNDLE` en `.env` local apuntando al paquete de certificados de Git para Windows; nunca se desactiva la verificación SSL | PHP de esta máquina no tiene certificados configurados (cURL error 60) |
| 2026-12-08 | Servicio CNN | El «exit code 4» fue el cierre de la sesión anterior (terminó los procesos en segundo plano), no una falla de arranque: el registro muestra el arranque completo y `/predict` respondiendo 200 | Se verificó el registro del servicio |
