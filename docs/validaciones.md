# Registro de validaciones (se completa en cada etapa)
| Etapa | Módulo | Campo o regla | Antes | Ahora | Probado |
|---|---|---|---|---|---|
| 2 | Diagnósticos CNN | Tipo de imagen JPG/PNG/WEBP | Front, Laravel y FastAPI | Igual, con mensajes que dicen qué hacer | Sí (feature test + CNN real) |
| 2 | Diagnósticos CNN | Peso máximo 5 MB | Front, Laravel (5120 KB) y FastAPI | Igual; exactamente 5 MB se acepta y 5121 KB se rechaza | Sí |
| 2 | Diagnósticos CNN | Tamaño mínimo 160×160 px | Solo FastAPI | Front + Laravel (dimensions) + FastAPI | Sí |
| 2 | Diagnósticos CNN | Permiso crear/validar | Se validaba el cuerpo primero (422) y luego el permiso | authorize() en el FormRequest: 403 antes de validar | Sí |
| 2 | Diagnósticos CNN | No validar dos veces | Ya existía (lockForUpdate) | Cubierto con prueba de 2 usuarios | Sí |
| 2 | Diagnósticos CNN | Severidad obligatoria al confirmar/corregir | Ya existía | Cubierto con prueba | Sí |
| 2 | Diagnósticos CNN | % plantas afectadas 0–100 | Ya existía | Cubierto con prueba (-1, 100.5, texto) | Sí |
| 2 | Diagnósticos CNN | Doble clic al analizar | Botón deshabilitado | + guarda en handleSave | Sí |
| 2 | Diagnósticos CNN | Motivo del rechazo de la foto | Solo texto | Código + consejo (14 motivos) | Sí (navegador real) |
| 3 | Diagnósticos CNN | Mapa de calor recibido de la CNN | No existía | Se valida: base64 estricto, firma PNG y máx. 3 MB; si falla, el diagnóstico se guarda sin mapa | Sí (3 pruebas) |
| 4 | Reportes (desempeño del modelo) | Fechas: formato AAAA-MM-DD; hasta ≥ desde | No existía | Backend (FormRequest) + frontend con el mismo mensaje | Sí |
| 4 | Reportes (desempeño del modelo) | Rango máximo de fechas | No existía | 1095 días (3 años), backend y frontend | Sí |
| 4 | Reportes (desempeño del modelo) | Versión del modelo | No existía | Debe existir en los diagnósticos (exists) y ≤ 50 caracteres | Sí |
| 4 | Reportes (desempeño del modelo) | Permiso | No existía | ver_reportes o ver_diagnosticos, comprobado en el FormRequest (403 antes de validar) | Sí (8 roles) |
| 5 | Diagnósticos CNN (exportar dataset) | Quién puede exportar | No existía | Solo Administrador, Agrónomo y Superadmin (403 antes de validar) | Sí (7 roles) |
| 5 | Diagnósticos CNN (exportar dataset) | Qué diagnósticos entran | No existía | Solo Confirmado/Corregido, enfermedad final en las 3 clases de la CNN y foto existente | Sí |
| 5 | Diagnósticos CNN (exportar dataset) | Filtros de fecha/versión | No existía | Mismas reglas que desempeño (hasta ≥ desde, ≤ 3 años, versión existente) | Sí |
| 5 | Diagnósticos CNN (exportar dataset) | Contenido del CSV | No existía | Se antepone ' a textos que empiezan con = + - @ (inyección de fórmulas) | Sí |
| 5 | Diagnósticos CNN (exportar dataset) | Sin datos para exportar | No existía | 422 con mensaje claro | Sí |
| 6 | Login | Segundo factor con rostro | /verify-face daba el token con solo correo + descriptor (sin contraseña) | Contraseña primero; el rostro exige el ticket de un solo uso; 3 intentos por ticket y bloqueo por usuario | Sí (navegador + 26 pruebas) |
| 6 | Login | Distancia facial en las respuestas | Se devolvía en éxito y en error | Nunca se devuelve | Sí |
| 6 | Login | Intentos de contraseña | Solo 10/min por IP (contador compartido entre rutas) | 5 fallos por correo+IP bloquean 15 min; limitadores por ruta | Sí |
| 6 | OTP | Intentos y uso único | Sin tope por usuario; consumo no atómico | 5 intentos por código (luego se anula); consumo atómico; un código nuevo reinicia | Sí |
| 6 | OTP | Expiración | Ya existía | Cubierta con prueba | Sí |
| 6 | Login/OTP | Correo inexistente | 404 "Usuario no encontrado" (revela quién tiene cuenta) | Misma respuesta que un código incorrecto | Sí |
| 6 | Login | Usuario desactivado | No entraba por /login, pero un token anterior seguía funcionando | Bloqueo inmediato (middleware) y tokens revocados al desactivar | Sí |
| 6 | Usuarios | Contraseña | Mínimo 8 caracteres | 8–72 con mayúscula, minúscula, número y símbolo (frontend y backend) | Sí |
| 6 | Usuarios | Celular | 8 dígitos y opcional (la BD lo exige NOT NULL: daba 500) | Obligatorio; 8 dígitos y empieza con 6 o 7 | Sí |
| 6 | Usuarios | Correo único | Sensible a mayúsculas | Único sin importar mayúsculas (también frente a datos antiguos) | Sí |
| 6 | Usuarios | CI | Único; extensión opcional | Único; extensión obligatoria al crear/editar | Sí |
| 6 | Usuarios | Desactivarse / cambiarse el rol | Desactivarse ya estaba bloqueado; cambiarse el rol no | Ambos bloqueados (403) | Sí |
| 6 | Usuarios | Editar usuarios antiguos sin CI/sexo/cargo/área | Error 500 | Se pueden editar (y el formulario exige completarlos) | Sí |
| 6 | Usuarios | Permiso gestionar_usuarios | Se comprobaba después de validar | authorize() del FormRequest: 403 antes de validar | Sí |
| 6 | Usuarios (frontend) | Mensajes por campo | Un solo mensaje arriba, solo al enviar | Mensaje bajo cada campo al escribir/salir y al enviar; botón deshabilitado mientras guarda | Sí (navegador) |

## Etapa 8 (módulos restantes)
| Módulo | Campo o regla | Antes | Ahora | Probado |
|---|---|---|---|---|
| Comunidades | latitud/longitud/altitud | -90..90 / -180..180 / ≥0 | Bolivia: -23..-9 / -70..-57 / 0..6600 (front y back) | ModulosAgricolasTest |
| Parcelas | coordenadas y altitud | mundo entero | Bolivia (igual que comunidades) | ModulosAgricolasTest |
| Parcelas | superficie | >0 | 0,01–500 ha, máx. 2 decimales | ModulosAgricolasTest |
| Parcelas | suma de superficies | sin control | ≤ superficie total declarada del productor (si la declaró) | ModulosAgricolasTest |
| Productores | superficie total | ≥0 | 0–5000 ha; mensajes de nombre alineados (mín. 3) | ModulosAgricolasTest |
| Cultivos | cantidad de semilla | >0 | 0,01–100.000 kg | ModulosAgricolasTest |
| Cosechas | cantidad | >0 | 0,001–10.000 t, máx. 3 decimales | ModulosAgricolasTest |
| Productos | precios | ≥0 | 0–9.999.999, 2 decimales; sin stock mínimo ya no da error 500 (se guarda 0) | ComercialTest |
| Movimientos | cantidad | ≥0,001 | 0,001–1.000.000, 3 decimales (stock con bloqueo ya existía) | ComercialTest |
| Ventas/Cotizaciones | fecha de emisión, precio, descuentos, líneas | precio ≥0, emisión libre | emisión no futura, precio ≥0,01, 2 decimales, máx. 100 líneas | ComercialTest |
| Ventas | cambio de estado | cualquiera | Pendiente→Parcial→Pagada; Pagada no retrocede; con bloqueo | ComercialTest |
| Inspecciones | técnico | podía repetir hora | un técnico no tiene dos inspecciones a la misma fecha y hora | InspeccionesAlertasTest |
| Reportes | rango y montos | fin ≥ inicio | además rango ≤ 3 años y monto máximo ≥ mínimo | ComercialTest |
| Parcelas | nombre | opcional | **obligatorio en parcelas nuevas** (3–150 caracteres); las existentes sin nombre se siguen viendo y editando | ParcelasResumenTest |
| Parcelas | código | escrito a mano | sugerido automáticamente al elegir el productor (`GET /api/parcelas/siguiente-codigo`, p. ej. CHI-HYC-03), editable y único | ParcelasResumenTest |
| Reportes fitosanitarios / Desempeño del modelo | permisos | cualquiera de varios | exigen `ver_reportes` **y** `ver_diagnosticos` | PermisosReportesTest |
| Parcelas | nombre | opcional | **no se repite dentro del mismo productor** (sin importar mayúsculas, tildes ni espacios de más); al editar solo se valida si el nombre cambió | NombreParcelaUnicoTest |
| Todos los formularios y filtros | fechas | selector nativo del navegador (formato según el equipo) | campo dd/mm/aaaa con calendario: rechaza fechas inexistentes o incompletas y fuera del mínimo/máximo, con mensaje bajo el campo; no deja guardar ni generar reportes mientras haya error, y en los filtros automáticos una fecha incompleta no filtra (el backend sigue validando igual) | Navegador (Edge) |
| Inspecciones y alertas | horas | selector nativo | campo HH:MM de 24 horas con atajos 08:00, 12:00 y 15:00; si se pide fecha y hora, avisa cuál falta | Navegador (Edge) |

Registros actuales que NO cumplen las reglas nuevas (no se modifican):
- Parcela id 2 (P-SUR-02): latitud 0,0000008 y longitud -0,0000004 (fuera de Bolivia).
- Productor id 4 (Humberto Yucra Colque): declara 1,20 ha y sus parcelas suman 2,70 ha.
- Parcelas con el mismo nombre dentro del mismo productor (no se modifican; se pueden seguir editando sin cambiar el nombre):
  - Eulogia Condori Apaza: «Aynuqa Qullpa» en ANC-01 (id 31) y ANC-02 (id 43).
  - Basilio Huanca Mamani: «Pampa Jawira» en CAR-01 (id 32) y CAR-02 (id 44).

## Decisión: stock vencido (se implementa en la etapa B8, inventario)

Antes no existía ninguna validación de "no vender producto vencido" porque la base no guardaba vencimientos
(`facturas.fecha_vencimiento` es la fecha de pago de un crédito, no del producto). Decisión acordada:

- Se agrega `inventarios.fecha_vencimiento` (migración aditiva, `nullable`, con `down()`): **vencimiento más próximo del stock
  de ese producto en ese almacén**. Los registros existentes quedan en `null` y se muestran como "—".
- Se llena o actualiza al registrar una **entrada** (campo opcional de vencimiento): si la nueva fecha es anterior a la guardada,
  la reemplaza.
- **No se bloquea la venta.** Si el vencimiento más próximo ya pasó, la pantalla muestra un aviso ámbar: «Este almacén tiene
  stock vencido de <producto> (vence <fecha>). Verifica el lote antes de vender» y pide confirmar. La confirmación queda
  registrada en la observación de la venta.
- Al registrar un **ajuste de salida por vencimiento**, el formulario pide la fecha de vencimiento del siguiente lote
  (opcional): reemplaza la guardada, o la deja en `null`.
| Cultivos (B3) | variedad, fechas, semilla, procedencia | un solo mensaje arriba; fecha "hoy" calculada en UTC | mensaje bajo cada campo con los mismos límites del backend (variedad obligatoria ≤ 120 y no solo espacios, siembra no futura según la fecha **local**, cosecha estimada ≥ siembra, semilla 0,01–100.000 kg, procedencia ≤ 150) | Navegador (Edge) + CultivosListadoTest |
| Cultivos (B3) | parcela | se ofrecían todas las activas y se avisaba al guardar | solo parcelas activas sin otro cultivo activo; al editar, la parcela solo se envía si cambió (un cultivo de una parcela que ya no está activa se puede seguir corrigiendo) | Navegador (Edge) |
| Cultivos (B3) | cambio de estado | el servidor rechazaba sin aviso previo | las opciones que el servidor rechazaría (reactivar o marcar perdido/abandonado un cultivo con cosechas) se ven deshabilitadas con el motivo; el servidor sigue decidiendo | Navegador (Edge) |
| Cosechas (B3) | cantidad al **editar** | sin tope ni límite de decimales (solo al crear) | mismo límite que al crear: 0,001–10.000 t, máx. 3 decimales | CosechasListadoTest |
| Cosechas (B3) | precio por quintal e ingreso estimado | solo ≥ 0: un valor enorme daba error 500 de la base (columnas numeric(8,2) y (10,2)) | precio ≤ Bs 999.999,99 e ingreso ≤ Bs 99.999.999,99, 2 decimales; también se rechaza si el ingreso que calcula el servidor (t × 10 qq × precio) no cabe. Ningún registro actual supera esos topes | CosechasListadoTest |
| Cosechas (B3) | formulario | un solo mensaje arriba; fecha por defecto en UTC (después de las 20:00 proponía mañana y el servidor la rechazaba) | mensaje bajo cada campo; fecha por defecto = hoy local; fecha entre la siembra del cultivo y hoy; cultivo obligatorio al crear y opcional al editar las cosechas antiguas que no lo tienen | Navegador (Edge) |
| Historial fitosanitario (B3) | `GET /api/historial-fitosanitario` (nuevo, solo lectura) | no existía (solo por parcela, por año calendario) | exactamente una parcela, un productor o una comunidad (que existan); fechas AAAA-MM-DD con final ≥ inicial y rango ≤ 3 años; época «primera» (ene–jun) o «segunda» (jul–dic); tipos de evento válidos; límite 1–500; mismos permisos que la línea de tiempo de la parcela (403 antes de validar) | HistorialAgregadoTest |
| Historial fitosanitario (B3) | rango de fechas en pantalla | no existía | mismo mensaje bajo el campo («El rango no puede superar 3 años.»); no se consulta mientras haya error | Navegador (Edge) |
| Diagnósticos CNN (B5) | motivo al **rechazar** | opcional | obligatorio, mínimo 10 caracteres («Escribe el motivo del rechazo…»); confirmar y corregir no cambian. Solo afecta a rechazos nuevos | ValidacionDiagnosticoB5Test |
| Diagnósticos CNN (B5) | `GET /api/diagnosticos/{id}/vista-previa-alerta` (nuevo, solo lectura) | no existía | estado obligatorio; enfermedad obligatoria si es «Corregido» (activa); severidad entre los 5 valores; % plantas 0–100; permiso validar_diagnosticos (403 antes de validar). Usa la misma regla que la validación real y no modifica la base (comprobado comparando la base antes y después) | ValidacionDiagnosticoB5Test |
| Diagnósticos CNN (B5) | filtro `con_duda` | no existía | booleano; pendientes con confianza < 70 % o margen entre la 1.ª y la 2.ª clase < 15 pts (config/diagnostico.php) | ValidacionDiagnosticoB5Test |
| Diagnósticos CNN (B5) | lista: `buscar` y `conteos` | los KPI contaban solo la página visible (15 filas) | `buscar` ≤ 80 caracteres (enfermedad, parcela, código o productor; % y _ se buscan literalmente) y `conteos` de toda la tabla por estado y «con duda»; el paginado no cambia | ValidacionDiagnosticoB5Test |
| Enfermedades (B5) | formulario | un solo mensaje arriba; el Agrónomo no podía vincular productos (la lista de productos exige `ver_inventario` y respondía 403) | mensaje bajo cada campo con las reglas de Store/UpdateEnfermedadRequest (nombre ≤ 150, científico ≤ 200, código único ≤ 20 en mayúsculas, tipo y riesgo de la lista); el código de las 3 clases de la CNN no se edita desde la pantalla; nuevo `GET /enfermedades/{id}/productos-recomendados/disponibles` (solo lectura, `gestionar_enfermedades`) | EnfermedadesListadoTest + navegador |
| Inicio (B2) | `GET /api/dashboard/inicio` (nuevo, solo lectura) | el Inicio usaba endpoints que solo piden `ver_dashboard` (cualquier rol con Inicio recibía alertas, visitas y cosechas) | `periodo` ∈ semana, mes, campana; cada indicador y cada tarea solo se calcula si el rol tiene el permiso de ese dato (visitas: ver_inspecciones; aciertos: ver_diagnosticos; ventas: gestionar_ventas; validar: validar_diagnosticos; cotizaciones: gestionar_cotizaciones; stock: ver_alertas_stock o ver_inventario). Los endpoints viejos no cambian | DashboardInicioTest |
| Diagnósticos (B2) | filtro `mios` | no existía | booleano: diagnósticos de las visitas del usuario | ValidacionDiagnosticoB5Test |
| Riesgo por clima (B6) | `GET /api/clima/riesgo-tizon`, `/riesgo-tizon/resumen`, `/actual` (nuevos, solo lectura) | no existían | `comunidad` obligatoria y existente en el endpoint por comunidad; permisos de campo (gestionar_parcelas, ver_inspecciones, ver_diagnosticos o ver_alertas; Comercial y Almacén no lo ven). Si Open-Meteo falla o tarda más de 8 s: `disponible: false` con mensaje, nunca error 500. Días con menos de 20 horas de datos: «sin datos» | RiesgoTizonTest |
| Alertas (B7) | `GET /api/alertas/tablero` (nuevo, solo lectura) | no existía | `ver_alertas`; abiertas + resueltas de 30 días, orden por puntaje; máximo 500; consultas fijas (sin N+1) | AlertasTableroTest |
| Alertas (B7) | `GET /api/alertas?buscar=` | no había búsqueda | texto recortado (máx. 80), solo espacios = sin filtro; busca en título, enfermedad, parcela y productor | AlertasTableroTest |
| Alertas (B7) | modal de seguimiento | el control permitía 100 % y el backend respondía 422 | 0–95 % en el control y mensaje «entre 0 % y 99 %» igual al backend | navegador (flujo completo) |
| Inspecciones (B4) | `GET /api/inspecciones/agenda` (nuevo, solo lectura) | no existía | `ver_inspecciones`; `desde` y `hasta` obligatorios en AAAA-MM-DD, `hasta` ≥ `desde` y máximo 14 días; `id_usuario` opcional y existente | AgendaInspeccionesTest |
| Inspecciones (B4) | choque de horario del técnico | solo bloqueaba la misma hora exacta | bloquea otra visita del mismo técnico a menos de 60 min (09:00 y 09:40 no; 09:00 y 10:00 sí); mensaje «deja al menos 1 hora entre visitas o elige otro técnico»; el formulario lo avisa antes de enviar | AgendaInspeccionesTest + navegador |
| Inspecciones (B4) | «Programar visita» | — | parcela, técnico, fecha (≥ hoy), hora HH:MM y motivo obligatorios, con mensaje bajo cada campo; botón deshabilitado mientras guarda | navegador |
| Inventario (B8) | `POST /inventario/movimientos` | — | `fecha_vencimiento` opcional, AAAA-MM-DD, ≥ hoy y solo en entradas; `por_vencimiento` solo en salidas con motivo Ajuste_salida; `fecha_vencimiento_siguiente` > hoy y obligatoria si queda stock («Quedan N en el almacén: indica la fecha…»); observaciones recortadas | InventarioVencimientoTest + navegador |
| Inventario (B8) | `GET /inventario/resumen` (nuevo, solo lectura) | no existía | `ver_inventario`; 3 indicadores y tabla completa | InventarioVencimientoTest |
| Inventario (B8) | formulario de movimiento | un solo mensaje arriba; cantidad con `type=number` | mensaje bajo cada campo; acepta coma decimal; máximo 3 decimales; salida mayor al stock («Solo hay N en este almacén»); conteo igual al stock («no hay nada que ajustar»); botón deshabilitado al guardar | navegador |
| Ventas (B9) | nueva venta (página) | modal con un solo mensaje arriba | productor y almacén obligatorios; por línea: producto, cantidad > 0 (máx. 3 decimales, ≤ 1.000.000), precio ≥ 0,01 (máx. 2 decimales); la suma de líneas del mismo producto no puede superar el stock del almacén («Solo hay N kg en X. Y tiene M kg»); descuento ≥ 0, máx. 2 decimales y ≤ subtotal; resumen de errores rojo y «Registrar venta» deshabilitado; errores del servidor `detalles.i.campo` bajo cada línea. El total lo recalcula el backend | navegador + ComercialTest |
| Ventas (B9) | anulación | modal propio | ConfirmDialog que lista lo que vuelve a cada almacén («1 kg de Mancozeb 80 % WP a Almacén Betanzos») | navegador + ComercialTest |
| Ventas (B9) | `GET /api/ventas/sugerencias` (nuevo) | no existía | `gestionar_ventas` o `gestionar_cotizaciones`; `id_productor` obligatorio y existente (422 si no) | VentasCotizacionesB9Test |
| Cotizaciones (B9) | `GET /api/cotizaciones/resumen` (nuevo) | no existía | `gestionar_cotizaciones`; por aprobar, por vencer (7 días), vencidas, convertidas (total y del mes) | VentasCotizacionesB9Test |
| Cotizaciones (B9) | rechazo | modal propio | motivo obligatorio, recortado, máximo 500 (igual al backend) | navegador |
| Reportes (B10) | fechas de la pantalla | dos componentes distintos con reglas propias | «Desde» y «Hasta» ≤ hoy; «Hasta» ≥ «Desde» y rango ≤ 3 años (igual al backend); con error, Excel y PDF quedan deshabilitados y no se pide la vista previa | tests/reportes.test.mjs + navegador |
| Reportes (B10) | PDF y Excel | `1234.5`, ids en los filtros y «Critico» sin tilde | formato boliviano, nombres en los filtros, «Crítico» | ReportesFormatoTest |
| Usuarios (B11) | formulario | modal con mensajes arriba | mensajes bajo cada campo (mismo esquema de la etapa 8); rol propio y estado propio bloqueados; errores del servidor mapeados a cada campo; botón deshabilitado al guardar | navegador + UsuariosPerfilB11Test |
| Perfil (B11) | `PUT /api/profile/contrasena` (nuevo) | no existía | contraseña actual correcta; nueva confirmada, segura (8+, mayúscula, minúscula, número, símbolo) y distinta de la actual; 6 intentos por minuto; requisitos visibles con ✓ | UsuariosPerfilB11Test + tests/contrasena.test.mjs + navegador |
| Perfil (B11) | `PUT /api/profile/rostro` (nuevo) | no existía | descriptor de 128 números entre −5 y 5; foto JPEG/PNG en base64 ≤ 700 KB; 10 intentos por minuto | UsuariosPerfilB11Test |
| Usuarios (B11) | `GET /api/users/resumen` (nuevo) | no existía | `gestionar_usuarios` (403 si no) | UsuariosPerfilB11Test |
| Celular (B12) | cámara guiada | no existía | visita en curso o completada, de tipo Cultivo con cultivo activo y sin otra foto pendiente (mismas reglas que `diagnostico_elegible`); la foto pasa por `revisarFoto` (tipo, 5 MB, 160 px) y por las píldoras de nitidez/luz/cercanía; «Usar esta foto» se deshabilita si el archivo no es válido | tests/hoyMovil.test.mjs + CelularTecnicoB12Test + navegador con cámara simulada |
| Celular (B12) | empezar/terminar visita | solo desde Inspecciones | mismo `PATCH /inspecciones/{id}/estado` (`crear_inspecciones`, 403 para otros roles); botón deshabilitado mientras se envía y sin señal | CelularTecnicoB12Test + navegador |

## Seguimiento de alertas

| Módulo | Operación | Antes | Ahora | Probado en |
|---|---|---|---|---|
| Alertas | planificar | texto libre y una fecha | responsable de campo; 1 a 4 productos con dosis > 0 y ≤ 10.000 y unidad kg/ha, L/ha o g/L; 1 a 6 aplicaciones; intervalo 1–60 días; primera aplicación desde hoy; producto no recomendado exige justificación (≥ 10 caracteres) | SeguimientoTest + navegador |
| Alertas | registrar aplicación | no existía | fecha obligatoria, no futura ni anterior a la alerta; dosis con hasta 3 decimales; diferencia mayor al 20 % pide observación; venta del productor o salida de inventario de ese producto (una sola) | SeguimientoTest + navegador |
| Alertas | registrar revisión | sobrescribía la anterior | % de plantas 0–100 y severidad obligatorios; fecha no futura ni anterior a la alerta; foto opcional (JPG, PNG o WEBP, ≤ 5 MB, mínimo 160 px) | SeguimientoTest + navegador |
| Alertas | resolver | sin evidencia | todas las aplicaciones y una revisión de control con afectación ≤ meta; si no, solo Agrónomo, Administrador o Superadmin con justificación ≥ 30 caracteres | SeguimientoTest + navegador |
| Alertas | escalar | — | motivo obligatorio (≥ 10 caracteres) | SeguimientoTest |

Alertas creadas antes de este cambio: no se modifican. Se ven y listan igual; su texto anterior aparece como «Registro anterior».
| Reportes | eficacia de los tratamientos | no existía | mismos permisos y filtros de los reportes de sanidad (`ver_reportes` y `ver_diagnosticos`); sin datos muestra «— (n = 0)» | SeguimientoTest + navegador |
