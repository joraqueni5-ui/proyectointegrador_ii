// Ayudantes de fechas que llegan del backend (YYYY-MM-DD o ISO).
// Se usa solo la parte de fecha para evitar desfases por zona horaria.

const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

export function partesFecha(valor) {
  const coincide = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(valor ?? ''));

  if (!coincide) {
    return null;
  }

  return { anio: Number(coincide[1]), mes: Number(coincide[2]), dia: Number(coincide[3]) };
}

export function mesCorto(valor) {
  const partes = partesFecha(valor);

  return partes ? MESES[partes.mes - 1] : '';
}

// Días desde hoy: 0 = hoy, 1 = mañana, -1 = ayer. null si la fecha no es válida.
export function diasDesdeHoy(valor) {
  const partes = partesFecha(valor);

  if (!partes) {
    return null;
  }

  const hoy = partesLaPaz();
  const fecha = Date.UTC(partes.anio, partes.mes - 1, partes.dia);
  const actual = Date.UTC(hoy.anio, hoy.mes - 1, hoy.dia);

  return Math.round((fecha - actual) / 86400000);
}

export function fechaRelativa(valor) {
  const dias = diasDesdeHoy(valor);

  if (dias === null) return '';
  if (dias === 0) return 'Hoy';
  if (dias === 1) return 'Mañana';
  if (dias === -1) return 'Ayer';

  return dias > 0 ? `En ${dias} días` : `Hace ${-dias} días`;
}

// «Hoy» y «ahora» SIEMPRE en America/La_Paz (la zona del backend, APP_TIMEZONE), sin importar el
// reloj o la zona del equipo. Nunca usar toISOString() para «hoy»: devuelve la fecha UTC, que en
// Bolivia ya es «mañana» desde las 20:00, y el servidor la rechaza como fecha futura.
export const ZONA_HORARIA = 'America/La_Paz';

const formatoLaPaz = new Intl.DateTimeFormat('en-CA', {
  timeZone: ZONA_HORARIA,
  year: 'numeric',
  month: '2-digit',
  day: '2-digit',
  hour: '2-digit',
  minute: '2-digit',
  second: '2-digit',
  hourCycle: 'h23',
});

// { anio, mes, dia, hora, minuto, segundo } de un instante (por defecto, ahora) en La Paz.
export function partesLaPaz(instante = new Date()) {
  const p = Object.fromEntries(formatoLaPaz.formatToParts(instante).map((x) => [x.type, x.value]));

  return { anio: Number(p.year), mes: Number(p.month), dia: Number(p.day), hora: Number(p.hour) % 24, minuto: Number(p.minute), segundo: Number(p.second) };
}

const dos = (n) => String(n).padStart(2, '0');

// Hoy en La Paz como AAAA-MM-DD.
export function hoyIso(instante = new Date()) {
  const p = partesLaPaz(instante);

  return `${p.anio}-${dos(p.mes)}-${dos(p.dia)}`;
}

// Ahora en La Paz como AAAA-MM-DDTHH:MM:SS (sin zona, igual que guarda el backend).
export function ahoraIsoLaPaz(instante = new Date()) {
  const p = partesLaPaz(instante);

  return `${hoyIso(instante)}T${dos(p.hora)}:${dos(p.minuto)}:${dos(p.segundo)}`;
}

export const horaLaPaz = (instante = new Date()) => partesLaPaz(instante).hora;

// «Buenos días / Buenas tardes / Buenas noches» según la hora de La Paz.
export function saludoLaPaz(instante = new Date()) {
  const h = horaLaPaz(instante);

  return h < 12 ? 'Buenos días' : h < 19 ? 'Buenas tardes' : 'Buenas noches';
}

// Suma días a una fecha AAAA-MM-DD sin pasar por la zona horaria.
export function sumarDias(iso, dias) {
  const p = partesFecha(iso);

  if (!p) return '';

  const f = new Date(Date.UTC(p.anio, p.mes - 1, p.dia + dias));

  return f.toISOString().slice(0, 10);
}

// Días entre dos fechas AAAA-MM-DD (b - a). null si alguna no es válida.
export function diasEntre(a, b) {
  const x = partesFecha(a);
  const y = partesFecha(b);

  if (!x || !y) return null;

  return Math.round((Date.UTC(y.anio, y.mes - 1, y.dia) - Date.UTC(x.anio, x.mes - 1, x.dia)) / 86400000);
}
