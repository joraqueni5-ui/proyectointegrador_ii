# Sistema PROINPA — Entrega final del rediseño «Versión 2»

Proyecto de grado: sistema web para la gestión agrícola de la Fundación PROINPA, con diagnóstico de enfermedades foliares de la papa mediante una CNN (ResNet50, transfer learning).

| Servicio | Tecnología | Puerto |
|---|---|---|
| Frontend | Vue 3 + Vite | 5173 |
| Backend | Laravel 12 + PostgreSQL (`backend_db`) | 8000 |
| Servicio CNN | FastAPI + TensorFlow/Keras, modelo activo `PROINPA-ResNet50-v2.1-prototipo` | 8001 |

---

## 1. Cómo iniciar el sistema

**Con el script (Windows):**

```powershell
powershell -ExecutionPolicy Bypass -File .\iniciar.ps1
```

El script:
1. Comprueba el entorno virtual de `cnn_service`, el `backend/.env` y las dependencias del frontend.
2. Abre tres ventanas («PROINPA - Servicio CNN», «PROINPA - Backend Laravel» y «PROINPA - Frontend Vue»).
3. Espera a que respondan `http://127.0.0.1:8001/health`, `http://127.0.0.1:8000/up` y `http://localhost:5173`.
4. Muestra el modelo activo y abre el navegador.

Si un puerto ya está ocupado, avisa y no abre otra copia. Para detener el sistema, cierra las tres ventanas.

**A mano:** ver «Ejecución del Sistema en Entorno Local» en el [README](../README.md).

**Requisitos:** PostgreSQL encendido con la base `backend_db`, PHP 8.2+, Node 20+ y Python con el entorno virtual de `cnn_service`.

---

## 2. Usuarios de prueba y roles

Todos usan la contraseña `Proinpa123*`. Con `OTP_DEBUG=true`, el código OTP se muestra en la pantalla de verificación.

| Rol | Correo | Menú (verificado en el E2E) | Qué ve al entrar |
|---|---|---|---|
| Superadmin | `superadmin@proinpa.test` | Inicio · Campo · Visitas · Diagnóstico · Alertas · Inventario · Ventas · Reportes · Usuarios | Todo el sistema, incluida la guía de componentes |
| Administrador | `admin@proinpa.test` | Igual que Superadmin | Inicio agronómico; no puede tocar las cuentas de Superadmin |
| Agrónomo | `agronomo@proinpa.test` | Inicio · Campo · Visitas · Diagnóstico · Alertas · Reportes | Inicio agronómico, validación, enfermedades y desempeño del modelo |
| Técnico | `tecnico@proinpa.test` | Inicio · Campo · Visitas · Diagnóstico · Alertas · Reportes (celular: Hoy · Diagnosticar · Mapa · Más) | «Hoy» con sus visitas; en el celular, orden de ruta y cámara guiada |
| Agricultor | `agricultor@proinpa.test` | Inicio · Diagnóstico · Alertas | Sus diagnósticos y alertas |
| Comercial | `comercial@proinpa.test` | Inicio · Inventario · Ventas · Reportes | Inicio comercial, ventas, cotizaciones y reportes comerciales |
| Encargado de almacén | `almacen@proinpa.test` | Inicio · Inventario · Reportes | Inicio comercial e inventario completo |

Los permisos viven en `roles.permisos`. El menú, las rutas del navegador y la API aplican la misma regla (`tienePermiso` en el frontend y `checkPermiso` en el backend).

---

## 3. Cómo probarlo paso a paso

1. Ejecuta `iniciar.ps1` y entra como **Agrónomo**. En el Inicio están:
   - el mapa de sanidad;
   - «Para hoy»;
   - los diagnósticos por validar;
   - la tarjeta «Riesgo de tizón tardío» (marcada como referencial).
2. **Diagnóstico → Validación**: compara la foto y el mapa de calor (Grad-CAM). Confirma con la tecla `1`, corrige con `2` y rechaza con `3`. Antes de guardar, mira la vista previa de la alerta.
3. **Alertas**: tablero de 4 columnas. Cada tarjeta tiene su siguiente paso; prueba planificar e iniciar un tratamiento.
4. Entra como **Técnico** desde el celular (o reduce la ventana a menos de 768 px):
   - «Hoy» muestra las visitas en orden de ruta y la distancia (con https o `localhost`).
   - «Empezar visita» abre la cámara guiada. Las píldoras dicen si la foto está enfocada, con buena luz y con la hoja cerca.
   - «Usar esta foto» la analiza con la IA.
5. **Visitas**: agenda semanal; las visitas que chocan (menos de 1 hora entre sí) salen en rojo. Prueba «Programar visita».
6. Entra como **Encargado de almacén**: en **Inventario**, registra una salida mayor al stock (el formulario la impide) y después un conteo físico.
7. Entra como **Comercial**:
   - En **Ventas → Nueva venta**, «Agregar tratamiento recomendado» sugiere productos según las alertas del productor.
   - Anula una venta: el diálogo dice qué stock vuelve a cada almacén.
8. **Reportes**: elige un reporte y usa los atajos «Este mes», «Campaña» y «Todo». Revisa la vista previa y descarga el PDF y el Excel (formato boliviano: 1.234,50 y dd/mm/aaaa).
9. Entra como **Administrador**:
   - En **Usuarios**: crea un usuario (las validaciones aparecen bajo cada campo) y desactiva otro con confirmación.
   - En **Mi perfil**: cambia la contraseña (los requisitos se marcan con ✓) y registra tu rostro.
10. Prueba un permiso negado: como Agricultor, escribe `http://localhost:5173/dashboard/ventas` en la barra; vuelve al Inicio.

---

## 4. Recorrido E2E por rol (B13)

Prueba automática con Playwright sobre la copia `proinpa_visual`, nunca sobre la base real. Para cada uno de los 7 roles comprueba:
- **Menú**: el menú dibujado coincide con el esperado según los permisos.
- **Pantallas permitidas**, en 1440, 1024 y 390 px:
  - la página se queda en su ruta;
  - no hay desborde horizontal ni errores de consola;
  - no aparecen «Invalid Date», «NaN», «undefined» ni números con punto decimal (formato en inglés).
- **Pantallas prohibidas por URL directa**: redirigen al Inicio.
- **API**: 16 endpoints de lista. Con permiso responden 200; sin permiso, 403.

**Resultado: 0 fallas.**

| Rol | Menú dibujado = esperado | Pantallas permitidas sin problemas (rutas × 3 anchos) | URL prohibidas que vuelven al Inicio | API (200 con permiso / 403 sin permiso) |
|---|---|---|---|---|
| Superadmin | Sí | 78 / 78 | — (puede entrar a todo) | 16 / 16 |
| Administrador | Sí | 78 / 78 | — (puede entrar a todo) | 16 / 16 |
| Agrónomo | Sí | 48 / 48 | 10 / 10 | 16 / 16 |
| Técnico | Sí | 42 / 42 | 12 / 12 | 16 / 16 |
| Agricultor | Sí | 12 / 12 | 22 / 22 | 16 / 16 |
| Comercial | Sí | 21 / 21 | 19 / 19 | 16 / 16 |
| Encargado de almacén | Sí | 24 / 24 | 18 / 18 | 16 / 16 |
| **Total** | 7 / 7 | **303 / 303** | **81 / 81** | **112 / 112** |

Qué encontró el recorrido y se corrigió:
- «99.56%» en la vista previa del reporte de diagnósticos, ahora «99,6 %».
- Un id no numérico en la URL de la API (visto al probar la cámara de B12) daba error 500; ahora responde 404.

El script está en [`docs/e2e/e2e_por_rol.mjs`](e2e/e2e_por_rol.mjs). Necesita `playwright-core`, Microsoft Edge y el backend sobre `proinpa_visual` en el puerto 8002.

El detalle está en `docs/e2e_resumen_b13.json` y las capturas en [`docs/capturas/final/`](capturas/final/):
- todas las pantallas del Superadmin en 1440 y 390 px;
- el Inicio de cada rol.

---

## 5. Pruebas automáticas

| Conjunto | Cómo se ejecuta | Resultado |
|---|---|---|
| Backend (PHPUnit, base `proinpa_test`) | `cd backend && php artisan test` | 237 pruebas, 1.514 verificaciones, todas en verde |
| Frontend (utilidades puras, `node --test`) | `cd frontend && npm test` | 20 pruebas en verde |
| Compilación | `cd frontend && npm run build` | sin errores |
| E2E por rol (Playwright) | ver sección 4 | 0 fallas (303 pantallas, 81 bloqueos, 112 llamadas a la API) |

Las pruebas del backend nunca usan la base real:
- `phpunit.xml` fuerza `DB_DATABASE=proinpa_test`;
- `tests/TestCase.php` aborta si la base tiene otro nombre.

**Tamaño de la carga inicial** (JS + CSS que descarga el navegador al abrir el sistema):

| | Archivos | Tamaño | Comprimido (gzip) |
|---|---|---|---|
| Antes de B13 | 67 | 2.342 KB | 621 KB |
| Después de B13 | 17 | 437 KB | 120 KB |

El cambio:
- Todas las pantallas del panel se cargan de forma diferida (`() => import(...)`); solo el login, el OTP y el marco del panel se cargan de entrada.
- La cámara facial del login (face-api + TensorFlow.js, ~1,3 MB) se descarga solo cuando se usa.

---

## 6. Datos y respaldo

- **Respaldo previo a la única migración:** `backups/backend_db_antes_B8_20261208_211230.dump`.
  - Formato personalizado de `pg_dump`, 31 tablas, verificado con `pg_restore -l`.
  - La carpeta `backups/` está en `.gitignore`.
- **Única migración nueva:** `inventarios.fecha_vencimiento`.
  - Tipo `date`, `nullable` y aditiva, con `down()` funcional.
  - Las 114 filas existentes quedaron en NULL («Sin dato»).
- No se ejecutaron seeders ni `migrate:fresh/refresh/reset`, y no se borraron ni modificaron registros de `backend_db`. Las pruebas en el navegador se hicieron sobre la copia `proinpa_visual`.

---

## 7. Decisiones

Las decisiones menores están en [docs/decisiones.md](decisiones.md), con su fecha y motivo. Las más relevantes:
- **Modelo CNN:** se mantiene v2b (ResNet50 v2.1) con umbrales de 55 % de confianza y 8 puntos de margen. El análisis A2 está en `cnn_service/artifacts_v2c/umbrales/`.
- **Permisos nuevos:** se resuelven por nombre de rol, sin modificar el JSON `roles.permisos` de la base.
- **Nombre legible de la parcela:** viene de un accessor (`nombre_visible`) sin cambiar la base. El código automático se genera solo para parcelas nuevas.
- **Fechas:** se usa siempre la hora de La Paz (`App\Support\Fecha` y `src/utils/fechas.js`). Antes, algunas fechas se mostraban con el día anterior.
- **Sin conexión:** no se implementa (decisión del usuario). El diseño propuesto (IndexedDB + reenvío) está en el README.
- **Ids en la URL:** deben ser números. `/api/inspecciones/undefined` responde 404 y no un error 500 de PostgreSQL.
- **Teléfonos:** se agregó `<meta name="viewport">` en `index.html`. Sin ella, los teléfonos reales mostraban la versión de escritorio.

---

## 8. Pendientes

| Pendiente | Por qué quedó así | Qué haría falta |
|---|---|---|
| Trabajo sin conexión del técnico | Decisión del usuario: solo documentarlo | Cola IndexedDB + reenvío con `Idempotency-Key` (diseño en el README) |
| «Último acceso» de los usuarios | Los tokens se borran al cerrar sesión; no hay dato confiable | Columna `ultimo_acceso` nullable (requiere aprobar una migración) |
| Motivo de la visita | Se guarda en la primera línea de las observaciones | Columna `motivo` nullable (requiere aprobar una migración) |
| Tablas de Productos y Almacenes | Funcionan y están validadas; pasarlas a `DataTable` es pulido visual | Migrarlas al componente `DataTable` |
| Cámara en vivo y GPS en el celular por la red local | El navegador los exige con https | Servir el frontend con https (certificado local o proxy) |
| Distancia por camino | Hoy es en línea recta | Un servicio de rutas (OSRM u otro) |
| Login facial | No se puede probar sin cámara real en la prueba automática | Prueba manual con cámara (cubierto en el backend por pruebas de API) |
| Commits `b73f05f` y `5a9241d` | Ya estaban publicados y conservan la línea `Co-Authored-By` | Reescribir requeriría forzar el push (no se hizo) |

---

## 9. Cambios por módulo

| Módulo | Qué cambió | Por qué ayuda | Principio de UX |
|---|---|---|---|
| Base (B1) | Colores, tipografía Plus Jakarta Sans, formato boliviano en todo el sistema, menú compacto de 88 px, barra superior con buscador (Ctrl K), barra inferior en el celular, componentes base y guía `/dashboard/guia-ui` | Todas las pantallas se ven y se usan igual; números y fechas como se leen en Bolivia | Consistencia y estándares (Nielsen 4) |
| Inicio (B2) | Un inicio por rol: mapa de sanidad, «Para hoy», indicadores por periodo, diagnósticos por validar; «Hoy» para el técnico; inicio comercial | Cada rol ve primero lo que tiene que hacer hoy | Reconocer antes que recordar (Nielsen 6) |
| Campo (B3) | Comunidades, productores, parcelas (lista + mapa + ficha), cultivos con barra del ciclo, cosechas con indicadores, historial fitosanitario | El técnico ubica las parcelas por nombre y en el mapa, no por códigos | Correspondencia con el mundo real (Nielsen 2) |
| Visitas (B4) | Agenda semanal por técnico, choques a menos de 1 hora en rojo, visita en curso con pasos, «Programar visita» | Evita dos visitas a la misma hora y muestra las parcelas sin visita | Prevención de errores (Nielsen 5) |
| Diagnóstico (B5) | Nuevo diagnóstico en 3 pasos, validación con Grad-CAM y atajos 1/2/3, vista previa de la alerta, lista con indicadores, enfermedades, desempeño del modelo | El agrónomo decide más rápido y ve en qué se fijó la IA; los rechazos dicen el motivo y qué hacer | Flexibilidad y eficiencia (Nielsen 7); ayudar a recuperarse de errores (Nielsen 9) |
| Riesgo por clima (B6) | Riesgo de tizón tardío de 7 días por comunidad (Open-Meteo, criterio de Hutton, caché de 3 h), marcado como «Referencial» | Permite prevenir antes de ver la enfermedad | Visibilidad del estado del sistema (Nielsen 1) |
| Alertas (B7) | Tablero de 4 columnas con el siguiente paso de cada alerta, «día X de Y», vista Lista y vista Mapa, sin saltarse transiciones | Se ve qué falta y en qué orden | Visibilidad del estado y control del usuario (Nielsen 1 y 3) |
| Inventario (B8) | Pestañas con conteo, stock con barras frente al mínimo, vencimiento por almacén, movimiento con stock resultante en vivo y conteo físico | No se registran salidas imposibles; lo por vencer se ve antes | Prevención de errores (Nielsen 5) |
| Ventas (B9) | Nueva venta a pantalla completa con sugerencia según alertas, stock por línea con aviso de otro almacén, aviso de stock vencido, anulación que dice qué stock vuelve | Vender lo que hay y anular sabiendo las consecuencias | Prevención de errores y control del usuario (Nielsen 5 y 3) |
| Reportes (B10) | Una sola pantalla con grupos Sanidad y Comercial, atajos de fechas, vista previa tipo documento, PDF y Excel con formato boliviano y nombres legibles | Se ve el reporte antes de descargarlo | Diseño minimalista y visibilidad (Nielsen 8 y 1) |
| Usuarios y perfil (B11) | Indicadores (activos, por rol, sin rostro), formulario en panel lateral, cambio de contraseña con requisitos visibles y registro de rostro propio | El usuario sabe qué le falta a su contraseña antes de enviarla; nadie se quita el rol a sí mismo | Prevención de errores (Nielsen 5) |
| Celular del técnico (B12) | «Hoy» en orden de ruta con distancia y botones de 54 px; cámara guiada con marco y control de nitidez, luz y cercanía; barra Hoy · Diagnosticar · Mapa | Menos fotos rechazadas por la IA y menos toques en el campo | Ley de Fitts (objetivos grandes); prevención de errores |
| Cierre (B13) | Carga diferida de pantallas (carga inicial de 2,3 MB a 437 KB), ids numéricos en la API, `iniciar.ps1`, recorrido E2E por rol | El sistema abre más rápido en conexiones rurales | Eficiencia de uso; rendimiento percibido |
