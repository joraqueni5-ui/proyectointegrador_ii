// Estado sanitario de las parcelas: colores del mapa, etiquetas y textos de la lista.
// El backend (Parcela::estado_sanitario) distingue descanso, alerta y sin visita; lo demás lo llama
// «sana». Aquí solo se llama sana a la parcela cuyo último diagnóstico validado salió sano.

import { diasDesdeHoy } from '@/utils/fechas';
import { fechaRelativa } from '@/utils/formato';

export const ESTADOS_SANIDAD = {
  alerta: { clave: 'alerta', etiqueta: 'Con alerta activa', color: '#f07a2a', tono: 'naranja' },
  sana: { clave: 'sana', etiqueta: 'Sana', color: '#2e7d5a', tono: 'verde' },
  sin_visita: { clave: 'sin_visita', etiqueta: 'Sin visita hace más de 30 días', color: '#d97706', tono: 'ambar' },
  descanso: { clave: 'descanso', etiqueta: 'En descanso o inactiva', color: '#8ba3b5', tono: 'gris' },
  enfermedad: { clave: 'enfermedad', etiqueta: 'Enfermedad sin alerta activa', color: '#b91c1c', tono: 'rojo', opcional: true },
  sin_diagnostico: { clave: 'sin_diagnostico', etiqueta: 'Sin diagnóstico validado', color: '#475569', tono: 'gris' },
};

const VALIDADOS = ['Confirmado', 'Corregido'];

export function claveSanidad(parcela) {
  const base = parcela?.estado_sanitario;

  if (base === 'descanso' || base === 'alerta') return base;
  if (base !== 'sana') return 'sin_visita';
  if (!VALIDADOS.includes(parcela.ultimo_diagnostico_estado)) return 'sin_diagnostico';

  return parcela.ultimo_diagnostico_codigo === 'CNN-SANA' ? 'sana' : 'enfermedad';
}

export const sanidadDe = (parcela) => ESTADOS_SANIDAD[claveSanidad(parcela)];

// Todas las categorías con su conteo (las opcionales solo si tienen parcelas). Suman la lista entera.
export function conteoSanidad(parcelas) {
  return Object.values(ESTADOS_SANIDAD)
    .map((e) => ({ ...e, total: parcelas.filter((p) => claveSanidad(p) === e.clave).length }))
    .filter((e) => !e.opcional || e.total > 0);
}

// Radio del círculo en el mapa: raíz cuadrada de la superficie, entre 7 y 16 px.
export function radioParcela(hectareas) {
  const ha = Number(hectareas) || 0;

  return Math.min(16, Math.max(7, Math.round(Math.sqrt(ha) * 8)));
}

const sinEtapa = (c) => c?.etapa_fenologica?.nombre || null;

// Día del cultivo desde la siembra (día 1 = fecha de siembra).
export function diaDeCultivo(cultivo) {
  const dias = cultivo?.fecha_siembra ? diasDesdeHoy(cultivo.fecha_siembra) : null;

  return dias === null ? null : Math.max(1, -dias + 1);
}

export function resumenCultivo(parcela) {
  const c = parcela?.cultivo_activo;

  if (!c) return '';

  const partes = [c.variedad_papa, sinEtapa(c)].filter(Boolean);

  return partes.join(', ');
}

// Línea de estado de la tarjeta: "Tizón tardío · 85 · Waych'a, floración" o "Sana · visita hace 5 días".
export function lineaEstado(parcela) {
  switch (claveSanidad(parcela)) {
    case 'alerta':
      return [parcela.alerta_enfermedad || 'Alerta activa', parcela.alerta_puntaje, resumenCultivo(parcela)].filter(Boolean).join(' · ');
    case 'sana':
      return `Sana · visita ${fechaRelativa(parcela.ultima_visita)}`;
    case 'enfermedad':
      return `${parcela.ultimo_diagnostico_nombre || 'Enfermedad detectada'} · sin alerta activa`;
    case 'sin_diagnostico':
      return `Sin diagnóstico validado · visita ${fechaRelativa(parcela.ultima_visita)}`;
    case 'descanso':
      return parcela.estado === 'Inactiva' ? 'Inactiva' : 'En descanso';
    default:
      return parcela?.ultima_visita ? `Sin visita desde ${fechaRelativa(parcela.ultima_visita)}` : 'Aún sin visitas registradas';
  }
}
