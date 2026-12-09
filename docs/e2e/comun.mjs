// Sesión y navegador para las pruebas visuales. API 8002 = backend sobre la copia proinpa_visual;
// el frontend (5173) apunta a 8000, así que esas peticiones se redirigen a 8002.
import { chromium } from 'playwright-core';

export const API = 'http://localhost:8002/api';
export const WEB = 'http://localhost:5173';
const h = { 'Content-Type': 'application/json', Accept: 'application/json' };

export async function sesion(email = 'superadmin@proinpa.test') {
  const l = await (await fetch(`${API}/login`, { method: 'POST', headers: h, body: JSON.stringify({ email, password: 'Proinpa123*' }) })).json();
  const v = await (await fetch(`${API}/verify-otp`, { method: 'POST', headers: h, body: JSON.stringify({ email, otp_code: l.debug_otp }) })).json();

  if (!v.token) throw new Error('sin token: ' + JSON.stringify(v).slice(0, 200));

  return v;
}

export const navegador = () => chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe' });

export async function pagina(nav, { email, w = 1440, h: alto = 900, avisos = [], extra = {} } = {}) {
  const s = await sesion(email);
  const c = await nav.newContext({ viewport: { width: w, height: alto }, locale: 'es-BO', ...extra });

  await c.addInitScript(([t, u]) => { localStorage.setItem('user_token', t); localStorage.setItem('user_data', JSON.stringify(u)); }, [s.token, s.user]);
  await c.route('http://localhost:8000/**', (r) => r.continue({ url: r.request().url().replace('localhost:8000', 'localhost:8002') }));

  const p = await c.newPage();

  p.on('console', (m) => {
    const x = m.text();

    if (x.includes('[modal]') || x.includes('Vue warn') || (m.type() === 'error' && !/tile|ERR_|Failed to load resource|favicon/.test(x))) {
      avisos.push(x.replace(/\s+/g, ' ').slice(0, 260));
    }
  });
  p.on('pageerror', (e) => avisos.push('PAGEERROR ' + e.message.slice(0, 260)));

  return [c, p];
}

// Navega y espera a que la pantalla se asiente (sin "networkidle": las teselas del mapa no terminan).
export async function ir(p, ruta, ms = 1800) {
  await p.goto(WEB + ruta, { waitUntil: 'load', timeout: 45000 });
  await p.waitForTimeout(ms);
}
