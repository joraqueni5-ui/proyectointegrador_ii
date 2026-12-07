// Ciclo de un cultivo de papa: día desde la siembra, largo del ciclo y etapa que corresponde por los
// días según el catálogo de etapas fenológicas (dias_desde_siembra_min / max). La etapa "según los días"
// es referencial: la etapa real es la que registra el técnico.

import { diaDeCultivo } from '@/utils/sanidad';
import { diasEntre } from '@/utils/fechas';

export { diaDeCultivo };

export const ESTADOS_CULTIVO = ['Activo', 'Cosechado', 'Perdido', 'Abandonado'];

export const etapaDe = (c) => c?.etapa_fenologica || c?.etapaFenologica || null;

// Largo del ciclo en días: hasta la cosecha estimada si la hay; si no, el máximo del catálogo.
export function diasDelCiclo(cultivo, etapas = []) {
  const estimado = cultivo?.fecha_estimada_cosecha ? diasEntre(cultivo.fecha_siembra, cultivo.fecha_estimada_cosecha) : null;

  if (estimado !== null && estimado > 0) return { dias: estimado, fuente: 'estimada' };

  const maximo = Math.max(0, ...etapas.map((e) => Number(e.dias_desde_siembra_max) || 0));

  return maximo > 0 ? { dias: maximo, fuente: 'catalogo' } : null;
}

// Etapa más avanzada (por orden) cuyo mínimo de días ya se alcanzó.
export function etapaSegunDias(dia, etapas = []) {
  if (!dia || !etapas.length) return null;

  const transcurridos = dia - 1;
  const alcanzadas = etapas.filter((e) => e.dias_desde_siembra_min !== null && e.dias_desde_siembra_min !== undefined && Number(e.dias_desde_siembra_min) <= transcurridos);

  return alcanzadas.sort((a, b) => Number(b.orden) - Number(a.orden))[0] || null;
}

// Resumen para la barra: porcentaje recorrido, días que faltan (negativo si ya pasó) y textos.
export function progresoCultivo(cultivo, etapas = []) {
  const dia = cultivo?.estado === 'Activo' ? diaDeCultivo(cultivo) : null;
  const ciclo = diasDelCiclo(cultivo, etapas);
  const porcentaje = dia && ciclo ? Math.min(100, Math.round(((dia - 1) / ciclo.dias) * 100)) : cultivo?.estado === 'Activo' ? 0 : 100;
  const faltan = dia && ciclo ? ciclo.dias - (dia - 1) : null;

  return { dia, ciclo, porcentaje, faltan, segunDias: etapaSegunDias(dia, etapas) };
}
