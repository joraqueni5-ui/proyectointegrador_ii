// Tablero de alertas: columnas, siguiente paso y plazos, calculados desde estado_seguimiento.
// Las transiciones y las reglas están en el backend (SeguimientoService); aquí solo se decide
// qué botón mostrar.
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

// Siguiente paso según el estado. 'atender' abre su diálogo; el resto abre la ficha de la alerta.
// `rol` indica quién puede hacerlo: planificar y resolver son de la dirección técnica.
const PASOS = {
  Nueva: { accion: 'atender', texto: 'Iniciar revisión', icono: 'ti-eye-check', rol: 'registrar' },
  En_revision: { accion: 'ficha', texto: 'Planificar tratamiento', icono: 'ti-clipboard-text', rol: 'planificar' },
  Escalada: { accion: 'ficha', texto: 'Planificar tratamiento', icono: 'ti-clipboard-text', rol: 'planificar' },
  Reincidente: { accion: 'ficha', texto: 'Planificar tratamiento', icono: 'ti-clipboard-text', rol: 'planificar' },
  Planificada: { accion: 'ficha', texto: 'Registrar aplicación', icono: 'ti-spray', rol: 'registrar' },
  En_tratamiento: { accion: 'ficha', texto: 'Registrar avance', icono: 'ti-notes', rol: 'registrar' },
  En_seguimiento: { accion: 'ficha', texto: 'Revisar y resolver', icono: 'ti-circle-check', rol: 'registrar' },
};

export function siguientePaso(alerta) {
  return PASOS[alerta?.estado_seguimiento ?? 'Nueva'] ?? null;
}

// Planifican, escalan y resuelven el agrónomo y la administración; registran además los técnicos.
export function puedeEnAlertas(rol) {
  const direccion = ['Superadmin', 'Administrador', 'Agrónomo'].includes(rol);

  return { planificar: direccion, registrar: direccion || rol === 'Técnico' };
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

// Semáforo del plazo de la próxima revisión: a tiempo, vence hoy o atrasada.
export function semaforoPlazo(alerta, hoy = hoyIso()) {
  if (['Resuelta', 'Descartada'].includes(alerta?.estado_seguimiento)) return null;

  const fin = fechaLocal(alerta?.proxima_revision);

  if (!fin) return null;

  const d = diasEntre(hoy, fin);

  if (d < 0) return { texto: `Atrasada ${-d} ${-d === 1 ? 'día' : 'días'}`, tono: 'peligro', icono: 'ti-clock-exclamation' };
  if (d === 0) return { texto: 'Vence hoy', tono: 'aviso', icono: 'ti-clock-hour-4' };

  return { texto: 'A tiempo', tono: 'bien', icono: 'ti-clock-check' };
}

// Afectación inicial → última revisión, para la tarjeta del tablero.
export function evolucionDe(alerta) {
  const inicial = alerta?.diagnostico?.inspeccion?.pct_plantas_afectadas;
  const actual = alerta?.ultima_revision?.pct_plantas_afectadas;

  if (inicial === null || inicial === undefined || inicial === '' || actual === null || actual === undefined) return null;

  return { inicial: Number(inicial), actual: Number(actual) };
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
