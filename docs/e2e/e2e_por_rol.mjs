// Recorrido E2E por rol sobre la copia proinpa_visual (API en 8002).
// Por cada rol: menú esperado vs. dibujado, cada ruta (permitida → se queda; prohibida → vuelve a /dashboard),
// en 1440/1024/390: desborde, errores de consola, «Invalid Date»/NaN/undefined y números con punto decimal;
// y la API: 200 con permiso, 403 sin permiso.
// Uso: node e2e_por_rol.mjs [roles separados por coma]
import fs from 'node:fs';
import { chromium } from 'playwright-core';
import { sesion, API, WEB } from './comun.mjs';

const RAIZ = decodeURIComponent(new URL('../..', import.meta.url).pathname).replace(/^\/([A-Za-z]:)/, '$1').replace(/\/$/, '');
const { tienePermiso } = await import(`file:///${RAIZ}/frontend/src/utils/permisos.js`);
const { menuVisible } = await import(`file:///${RAIZ}/frontend/src/config/menu.js`);
const DIR = `${RAIZ}/docs/capturas/final`;
fs.mkdirSync(DIR, { recursive: true });

const ROLES = {
  superadmin: 'superadmin@proinpa.test', administrador: 'admin@proinpa.test', agronomo: 'agronomo@proinpa.test', tecnico: 'tecnico@proinpa.test',
  agricultor: 'agricultor@proinpa.test', comercial: 'comercial@proinpa.test', almacen: 'almacen@proinpa.test',
};
const elegidos = process.argv[2] ? process.argv[2].split(',') : Object.keys(ROLES);

const RUTAS = [
  ['/dashboard', null], ['/dashboard/perfil', null],
  ['/dashboard/comunidades', 'gestionar_productores'], ['/dashboard/productores', 'gestionar_productores'], ['/dashboard/parcelas', 'gestionar_parcelas'],
  ['/dashboard/cultivos', 'gestionar_parcelas'], ['/dashboard/cosechas', 'registrar_cosechas'], ['/dashboard/historial-fitosanitario', 'gestionar_parcelas'],
  ['/dashboard/inspecciones', 'ver_inspecciones'], ['/dashboard/diagnosticos', 'ver_diagnosticos'], ['/dashboard/diagnosticos/nuevo', 'crear_diagnosticos'],
  ['/dashboard/diagnosticos/validar', 'validar_diagnosticos'], ['/dashboard/enfermedades', 'gestionar_enfermedades'],
  ['/dashboard/desempeno-modelo', { todos: ['ver_diagnosticos', 'ver_reportes'] }], ['/dashboard/alertas', 'ver_alertas'],
  ['/dashboard/inventario', 'ver_inventario'], ['/dashboard/inventario/productos', 'gestionar_productos'], ['/dashboard/inventario/almacenes', 'gestionar_almacenes'],
  ['/dashboard/inventario/movimientos', 'gestionar_movimientos'], ['/dashboard/inventario/alertas-stock', 'ver_alertas_stock'],
  ['/dashboard/ventas', 'gestionar_ventas'], ['/dashboard/ventas/nueva', ['gestionar_ventas', 'gestionar_cotizaciones']], ['/dashboard/cotizaciones', 'gestionar_cotizaciones'],
  ['/dashboard/reportes', 'ver_reportes'], ['/dashboard/usuarios', 'gestionar_usuarios'], ['/dashboard/guia-ui', 'solo_superadmin'],
];

const APIS = [
  ['/users', 'gestionar_usuarios'], ['/users/resumen', 'gestionar_usuarios'], ['/comunidades', 'gestionar_productores'],
  ['/productores', ['ver_productores', 'gestionar_productores']], ['/parcelas', ['gestionar_parcelas', 'ver_inspecciones', 'ver_diagnosticos', 'ver_alertas', 'ver_reportes']],
  ['/cultivo-variedades', 'gestionar_parcelas'], ['/cosechas', 'registrar_cosechas'], ['/inspecciones', 'ver_inspecciones'],
  ['/diagnosticos', 'ver_diagnosticos'], ['/alertas', 'ver_alertas'], ['/enfermedades', ['ver_diagnosticos', 'gestionar_enfermedades', 'ver_reportes']],
  ['/inventario/productos', 'ver_inventario'], ['/inventario/almacenes', 'ver_inventario'], ['/inventario/movimientos', 'gestionar_inventario'],
  ['/ventas', 'gestionar_ventas'], ['/cotizaciones', 'gestionar_cotizaciones'],
];

// Capturas: todas las pantallas del superadmin en 1440 y 390; del resto, su inicio.
const capturar = (rol, ruta, w) => w !== 1024 && (rol === 'superadmin' || ruta === '/dashboard' || (rol === 'tecnico' && ruta === '/dashboard/inspecciones'));
const nombre = (ruta) => (ruta.replace('/dashboard', '').replace(/^\//, '').replace(/\//g, '-') || 'inicio');

const nav = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe' });
const resumen = [];
let fallas = 0;
const fallo = (txt) => { fallas += 1; console.log('  ✗ ' + txt); };

for (const rol of elegidos) {
  const s = await sesion(ROLES[rol]);
  const user = s.user;
  const puede = (p) => p === null || tienePermiso(user, p);
  console.log(`\n=== ${rol} (${user.rol?.nombre || user.rol}) ===`);
  let rutasOk = 0, rutasBloq = 0, apiOk = 0;
  const fallasAntes = fallas;

  // API
  for (const [ruta, perm] of APIS) {
    const r = await fetch(`${API}${ruta}?per_page=1`, { headers: { Authorization: `Bearer ${s.token}`, Accept: 'application/json' } });
    const esperado = puede(perm) ? 200 : 403;
    if (r.status !== esperado) fallo(`API ${ruta}: ${r.status} (esperado ${esperado})`); else apiOk += 1;
  }

  for (const w of [1440, 1024, 390]) {
    const c = await nav.newContext({ viewport: { width: w, height: w < 600 ? 844 : 900 }, locale: 'es-BO' });
    await c.addInitScript(([t, u]) => { localStorage.setItem('user_token', t); localStorage.setItem('user_data', JSON.stringify(u)); }, [s.token, user]);
    await c.route('http://localhost:8000/**', (r) => r.continue({ url: r.request().url().replace('localhost:8000', 'localhost:8002') }));
    const p = await c.newPage();
    let avisos = [];
    p.on('console', (m) => { const x = m.text(); if (x.includes('Vue warn') || (m.type() === 'error' && !/tile|ERR_|Failed to load resource|favicon/.test(x))) avisos.push(x.replace(/\s+/g, ' ').slice(0, 200)); });
    p.on('pageerror', (e) => avisos.push('PAGEERROR ' + e.message.slice(0, 200)));

    // Menú (solo escritorio: etiquetas de primer nivel)
    if (w === 1440) {
      await p.goto(WEB + '/dashboard', { waitUntil: 'load' });
      await p.waitForSelector('.menu-nav', { timeout: 20000 }).catch(() => {});
      await p.waitForTimeout(2500);
      const esperado = menuVisible((perm) => tienePermiso(user, perm)).map((i) => i.etiqueta);
      await p.waitForFunction((n) => document.querySelectorAll('.menu-nav .menu-item').length >= n, esperado.length, { timeout: 15000 }).catch(() => {});
      const dibujado = (await p.locator('.menu-nav .menu-item').allInnerTexts()).map((t) => t.replace(/\d+\+?$/, '').trim());
      if (JSON.stringify(dibujado) !== JSON.stringify(esperado)) fallo(`menú ${JSON.stringify(dibujado)} ≠ ${JSON.stringify(esperado)}`);
      else console.log(`  menú: ${dibujado.join(' · ')}`);
    }

    for (const [ruta, perm] of RUTAS) {
      const permitida = puede(perm);
      if (!permitida && w !== 1440) continue; // la redirección se comprueba una vez
      avisos = [];
      try {
        await p.goto(WEB + ruta, { waitUntil: 'load', timeout: 45000 });
        await p.waitForFunction(() => !document.querySelector('[class*=esqueleto],[class*=skeleton]') && !document.body.innerText.includes('Cargando'), null, { timeout: 25000 }).catch(() => {});
        await p.waitForTimeout(1200);
        const r = await p.evaluate(() => {
          const t = document.body.innerText.replace(/CC BY(-[A-Z]+)* \d\.\d/g, '');
          const raro = t.match(/.{0,30}(Invalid Date|NaN|undefined|\[object Object\]).{0,30}/);
          const punto = t.match(/.{0,25}(?<![\w.,/:-])\d{1,3}(?:,\d{3})*\.\d{1,2}(?![\d.]).{0,25}/);
          return { url: location.pathname, desborde: document.documentElement.scrollWidth - window.innerWidth, raro: raro?.[0] || '', punto: punto?.[0] || '' };
        });
        if (!permitida) {
          if (r.url !== '/dashboard') fallo(`${ruta} debía redirigir y quedó en ${r.url}`); else rutasBloq += 1;
          continue;
        }
        const problemas = [];
        if (r.url !== ruta && !r.url.startsWith(ruta + '/')) problemas.push(`redirige a ${r.url}`);
        if (r.desborde > 1) problemas.push(`desborde ${r.desborde}px`);
        if (r.raro) problemas.push(`texto «${r.raro.trim()}»`);
        if (r.punto) problemas.push(`punto decimal «${r.punto.trim()}»`);
        if (avisos.length) problemas.push(`consola: ${[...new Set(avisos)].slice(0, 2).join(' || ')}`);
        if (problemas.length) fallo(`${w}px ${ruta}: ${problemas.join('; ')}`); else rutasOk += 1;
        if (capturar(rol, ruta, w)) await p.screenshot({ path: `${DIR}/${rol}-${nombre(ruta)}-${w}.png` });
      } catch (e) {
        fallo(`${w}px ${ruta}: ${e.message.split('\n')[0].slice(0, 120)}`);
      }
    }
    await c.close();
  }
  const linea = { rol, pantallas_ok: rutasOk, bloqueadas_ok: rutasBloq, api_ok: `${apiOk}/${APIS.length}`, fallas_rol: fallas - fallasAntes };
  resumen.push(linea);
  console.log('  ' + JSON.stringify(linea));
}

await nav.close();
const archivo = `${DIR}/../../e2e/resumen.json`;
const previo = fs.existsSync(archivo) ? JSON.parse(fs.readFileSync(archivo, 'utf8')) : { resumen: [] };
const porRol = Object.fromEntries((previo.resumen || []).map((r) => [r.rol, r]));
for (const r of resumen) porRol[r.rol] = { ...r, fallas_rol: r.fallas_rol ?? 0 };
const todos = Object.keys(ROLES).filter((r) => porRol[r]).map((r) => porRol[r]);
fs.writeFileSync(archivo, JSON.stringify({ fecha: new Date().toISOString(), fallas: todos.reduce((s, r) => s + (r.fallas_rol || 0), 0), resumen: todos }, null, 2));
console.log(`\nFALLAS: ${fallas}`);
process.exit(fallas ? 1 : 0);
