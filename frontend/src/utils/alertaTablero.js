// Tablero de alertas (B7): columnas, siguiente paso y avisos, calculados desde estado_seguimiento.
// Las transiciones son las del backend (AlertaSeguimientoService::TRANSICIONES); aquí solo se decide
// qué botón mostrar, nunca se cambia de estado sin pasar por el modal que ya valida cada paso.
import { diasEntre, hoyIso } from './fechas.js';

export const COLUMNAS = [
  { clave: 'pendientes', titulo: 'Pendientes', estados: ['Nueva', 'En_revision', 'Escalada', 'Reincidente'], color: '#f07a2a' },
  { clave: 'planificadas', titulo: 'Planificadas', estados: ['Planificada'], color: '#2563eb' },
  { clave: 'tratamiento', titulo: 'En tratamiento', estados: ['En_tratamiento', 'En_seguimiento'], color: '#d97706' },
  { clave: 'resueltas', titulo: 'Resueltas (30 días)', estados: ['Resuelta'], color: '#1a5c3e' },
];

export function columnaDe(alerta) {
  return COLUMNAS.find((c) => c.estados.includes(alerta?.estado_seguimiento ?? 'Nueva'))?.clave ?? null;
}

// Siguiente paso según el estado: { accion, texto, icono } — accion es el modal que se abre.
const PASOS = {
  Nueva: { accion: 'atender', texto: 'Iniciar revisión', icono: 'ti-eye-check' },
  En_revision: { accion: 'planificar', texto: 'Planificar tratamiento', icono: 'ti-clipboard-text' },
  Escalada: { accion: 'planificar', texto: 'Planificar tratamiento', icono: 'ti-clipboard-text' },
  Reincidente: { accion: 'planificar', texto: 'Planificar tratamiento', icono: 'ti-clipboard-text' },
  Planificada: { accion: 'tratamiento', texto: 'Iniciar tratamiento', icono: 'ti-player-play' },
  En_tratamiento: { accion: 'seguimiento', texto: 'Registrar seguimiento', icono: 'ti-notes' },
  En_seguimiento: { accion: 'resolver', texto: 'Resolver', icono: 'ti-circle-check' },
};

export function siguientePaso(alerta) {
  return PASOS[alerta?.estado_seguimiento ?? 'Nueva'] ?? null;
}

export const ETIQUETA_SEGUIMIENTO = {
  Nueva: 'Nueva',
  En_revision: 'En revisión',
  Planificada: 'Planificada',
  En_tratamiento: 'En tratamiento',
  En_seguimiento: 'En seguimiento',
  Escalada: 'Escalada',
  Reincidente: 'Reincidente',
  Resuelta: 'Resuelta',
  Descartada: 'Descartada',
};

// Fecha (AAAA-MM-DD) en La Paz de un valor del backend: fecha simple o instante ISO.
export function fechaLocal(valor) {
  if (!valor) return null;

  const texto = String(valor);

  if (/^\d{4}-\d{2}-\d{2}$/.test(texto)) return texto;

  const instante = new Date(texto);

  return Number.isFinite(instante.getTime()) ? hoyIso(instante) : texto.slice(0, 10);
}

// «día 4 de 10»: desde el inicio del tratamiento hasta la próxima revisión programada.
export function progresoDias(alerta, hoy = hoyIso()) {
  const inicio = fechaLocal(alerta?.fecha_inicio_tratamiento);
  const fin = fechaLocal(alerta?.proxima_revision);

  if (!inicio || !fin) return null;

  const total = Math.max(1, diasEntre(inicio, fin) + 1); // el día de la revisión cuenta
  const dia = Math.max(1, diasEntre(inicio, hoy) + 1);

  return { dia, total, pct: Math.min(100, Math.round((Math.min(dia, total) / total) * 100)), excedido: dia > total };
}

// Aviso del seguimiento: vencido, vence hoy o vence mañana (null si falta más).
export function avisoSeguimiento(alerta, hoy = hoyIso()) {
  if (['Resuelta', 'Descartada'].includes(alerta?.estado_seguimiento)) return null;

  const fin = fechaLocal(alerta?.proxima_revision);

  if (!fin) return null;

  const d = diasEntre(hoy, fin);

  if (d < 0) return { texto: `Seguimiento vencido hace ${-d} ${-d === 1 ? 'día' : 'días'}`, tono: 'peligro' };
  if (d === 0) return { texto: 'Seguimiento vence hoy', tono: 'peligro' };
  if (d === 1) return { texto: 'Seguimiento vence mañana', tono: 'aviso' };

  return null;
}

// Reincidencia: inspecciones previas con la misma enfermedad (dato que guardó el cálculo de prioridad).
export function reincidencias(alerta) {
  const motivo = (alerta?.motivos_prioridad ?? []).find((m) => String(m?.factor ?? '').startsWith('Reincidencia'));
  const n = parseInt(String(motivo?.valor ?? ''), 10);

  return Number.isFinite(n) ? n : null;
}

export function parcelaDe(alerta) {
  return alerta?.diagnostico?.inspeccion?.parcela ?? null;
}

export function lugarDe(alerta) {
  const parcela = parcelaDe(alerta);

  if (!parcela) return 'Sin parcela registrada';

  const productor = parcela.productor;
  const nombreProductor =
    productor?.nombre_completo || [productor?.nombres, productor?.apellido_paterno].filter(Boolean).join(' ');

  return [parcela.nombre_visible || parcela.codigo_parcela, nombreProductor, productor?.comunidad?.nombre_comunidad]
    .filter(Boolean)
    .join(' · ');
}

export function nombreEnfermedad(alerta) {
  return alerta?.diagnostico?.enfermedad?.nombre_comun || alerta?.titulo || 'Alerta fitosanitaria';
}

export function nombreUsuario(u) {
  return u ? [u.name, u.paterno].filter(Boolean).join(' ') : '';
}
