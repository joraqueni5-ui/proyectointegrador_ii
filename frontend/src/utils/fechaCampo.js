// Lógica de los campos de fecha (dd/mm/aaaa) y hora (HH:MM, 24 h). El valor interno de una fecha es
// siempre AAAA-MM-DD. Los campos con un texto no válido se registran aquí para que el formulario no
// se envíe con una fecha a medio escribir.

const invalidos = new Map(); // elemento del campo -> mensaje

export function registrarCampoInvalido(elemento, mensaje) {
  if (!elemento) return;

  if (mensaje) invalidos.set(elemento, mensaje);
  else invalidos.delete(elemento);
}

// Primer mensaje de una fecha u hora mal escrita que esté a la vista (o '' si todas están bien).
export function errorDeFechas() {
  for (const [elemento, mensaje] of invalidos) {
    if (!elemento.isConnected) {
      invalidos.delete(elemento);
      continue;
    }

    return mensaje;
  }

  return '';
}

export const isoADma = (iso) => {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(iso ?? ''));

  return m ? `${m[3]}/${m[2]}/${m[1]}` : '';
};

// Deja solo dígitos y pone las barras mientras se escribe: "05112026" -> "05/11/2026".
export function enmascararFecha(texto) {
  const partes = String(texto).split(/[^\d]+/);

  // Si escriben "5/11/2026" con barras, se completa con ceros cada parte ya cerrada.
  const digitos = partes.length > 1
    ? partes.map((p, i) => (i < 2 && i < partes.length - 1 ? p.padStart(2, '0').slice(-2) : p)).join('')
    : partes[0];
  const d = digitos.slice(0, 8);

  if (d.length <= 2) return d;
  if (d.length <= 4) return `${d.slice(0, 2)}/${d.slice(2)}`;

  return `${d.slice(0, 2)}/${d.slice(2, 4)}/${d.slice(4)}`;
}

// "31/02/2026" -> null (no existe); "05/11/2026" -> "2026-11-05".
export function dmaAIso(texto) {
  const m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(String(texto ?? '').trim());

  if (!m) return null;

  const [, d, mes, a] = m.map(Number);
  const f = new Date(Date.UTC(a, mes - 1, d));

  if (a < 1900 || f.getUTCFullYear() !== a || f.getUTCMonth() !== mes - 1 || f.getUTCDate() !== d) return null;

  return `${m[3]}-${m[2]}-${m[1]}`;
}

// Mensaje en español según el texto escrito y el rango permitido (min/max en AAAA-MM-DD).
export function errorDeFecha(texto, { min = '', max = '' } = {}) {
  const t = String(texto ?? '').trim();

  if (t === '') return '';

  if (t.length < 10) return 'Completa la fecha con el formato día/mes/año (por ejemplo 05/11/2026).';

  const iso = dmaAIso(t);

  if (!iso) return 'Esa fecha no existe. Revisa el día y el mes (formato día/mes/año).';
  if (min && iso < min) return `La fecha no puede ser anterior al ${isoADma(min)}.`;
  if (max && iso > max) return `La fecha no puede ser posterior al ${isoADma(max)}.`;

  return '';
}

export function enmascararHora(texto) {
  const partes = String(texto).split(/[^\d]+/);
  const digitos = partes.length > 1 ? partes[0].padStart(2, '0').slice(-2) + partes.slice(1).join('') : partes[0];
  const d = digitos.slice(0, 4);

  return d.length <= 2 ? d : `${d.slice(0, 2)}:${d.slice(2)}`;
}

export function errorDeHora(texto) {
  const t = String(texto ?? '').trim();

  if (t === '') return '';

  return /^([01]\d|2[0-3]):[0-5]\d$/.test(t) ? '' : 'Escribe la hora en formato de 24 horas (por ejemplo 08:30 o 15:00).';
}
