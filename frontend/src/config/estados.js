// Un color fijo por estado en TODO el sistema (StatusBadge).
//   verde: terminado o sano · gris: sin actividad · ámbar: a la espera · azul: en marcha
//   naranja: requiere atención · rojo: problema o rechazo

export const TONOS = {
  verde: { fondo: 'var(--tono-verde-fondo)', texto: 'var(--tono-verde-texto)', punto: '#2e7d5a' },
  gris: { fondo: 'var(--tono-gris-fondo)', texto: 'var(--tono-gris-texto)', punto: '#8ba3b5' },
  ambar: { fondo: 'var(--tono-ambar-fondo)', texto: 'var(--tono-ambar-texto)', punto: '#d97706' },
  azul: { fondo: 'var(--tono-azul-fondo)', texto: 'var(--tono-azul-texto)', punto: '#2563eb' },
  naranja: { fondo: 'var(--tono-naranja-fondo)', texto: 'var(--tono-naranja-texto)', punto: '#f07a2a' },
  rojo: { fondo: 'var(--tono-rojo-fondo)', texto: 'var(--tono-rojo-texto)', punto: '#dc2626' },
};

const POR_TONO = {
  verde: [
    'activo', 'activa', 'sano', 'sana', 'confirmado', 'confirmada', 'completada', 'completado', 'resuelta', 'resuelto',
    'aprobada', 'aprobado', 'pagada', 'pagado', 'validada', 'validado', 'atendida', 'cosechado', 'convertida', 'disponible',
  ],
  gris: ['inactivo', 'inactiva', 'en descanso', 'cancelada', 'cancelado', 'anulada', 'anulado', 'ignorada', 'abandonado', 'descartada', 'archivada'],
  ambar: ['pendiente', 'programada', 'programado', 'por vencer', 'borrador', 'parcial', 'nueva', 'en mantenimiento', 'por validar'],
  azul: ['en curso', 'en proceso', 'en tratamiento', 'planificada', 'planificado', 'en revision', 'en seguimiento'],
  naranja: ['con alerta', 'corregido', 'corregida', 'escalada', 'reincidente'],
  rojo: ['rechazado', 'rechazada', 'vencido', 'vencida', 'sin stock', 'perdido', 'no realizada', 'critico', 'crítico'],
};

const INDICE = {};

for (const [tono, estados] of Object.entries(POR_TONO)) {
  for (const e of estados) INDICE[e] = tono;
}

export function normalizarEstado(valor) {
  return String(valor ?? '')
    .replace(/_/g, ' ')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .trim()
    .toLowerCase();
}

export function tonoDeEstado(valor) {
  return INDICE[normalizarEstado(valor)] || 'gris';
}

// "En_proceso" -> "En proceso"
export function etiquetaDeEstado(valor) {
  const texto = String(valor ?? '').replace(/_/g, ' ').trim();

  return texto ? texto.charAt(0).toUpperCase() + texto.slice(1) : '';
}

// Prioridad de alertas por puntaje.
export function nivelPrioridad(puntaje) {
  const n = Number(puntaje);

  if (!Number.isFinite(n)) return null;
  if (n >= 80) return { nivel: 'Urgente', fondo: '#b91c1c', texto: '#ffffff' };
  if (n >= 60) return { nivel: 'Alta', fondo: '#f07a2a', texto: '#111827' };
  if (n >= 40) return { nivel: 'Media', fondo: '#fde68a', texto: '#111827' };

  return { nivel: 'Baja', fondo: 'var(--prio-baja-fondo)', texto: 'var(--prio-baja-texto)' };
}
