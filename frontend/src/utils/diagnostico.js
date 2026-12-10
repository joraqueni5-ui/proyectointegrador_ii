// Lectura de lo que calculó la CNN para un diagnóstico (top-3, margen, calidad) y textos de la
// validación. Todo sale de los datos guardados; si un dato no existe, se devuelve null y la
// pantalla oculta ese elemento.

import { referenciaDe } from '@/config/referenciasEnfermedades';

// Mismos umbrales que backend/config/diagnostico.php (filtro «Con duda»).
export const DUDA_CONFIANZA = 70;
export const DUDA_MARGEN = 15;

const num = (v) => (v === null || v === undefined || v === '' || !Number.isFinite(Number(v)) ? null : Number(v));

// [{ nombre, codigo, confianza }] ordenado de mayor a menor (máx. 3).
export function top3De(d) {
  const datos = d?.top3_predicciones;

  if (!Array.isArray(datos)) return [];

  return datos
    .map((p) => ({ nombre: p.nombre || p.enfermedad || p.clase || 'Sin nombre', codigo: p.codigo_enfermedad || null, confianza: num(p.confianza ?? p.probabilidad) ?? 0 }))
    .sort((a, b) => b.confianza - a.confianza)
    .slice(0, 3);
}

// Margen entre la 1.ª y la 2.ª clase (puntos). Guardado por la CNN o, si no, calculado del top-3.
export function margenDe(d) {
  const guardado = num(d?.detalle_inferencia?.validacion_prediccion?.margen);

  if (guardado !== null) return guardado;

  const t = top3De(d);

  return t.length >= 2 ? t[0].confianza - t[1].confianza : null;
}

export function tieneDuda(d) {
  if (d?.estado_validacion !== 'Pendiente') return false;

  const confianza = num(d?.porcentaje_confianza);
  const margen = num(d?.detalle_inferencia?.validacion_prediccion?.margen);

  return (confianza !== null && confianza < DUDA_CONFIANZA) || (margen !== null && margen < DUDA_MARGEN);
}

// Píldoras de calidad (nitidez y luz) para mostrar sobre la foto. [] si la CNN no las informó.
export function calidadDe(d) {
  const det = d?.detalle_inferencia;
  const calidad = det?.calidad_imagen;

  if (!calidad) return [];

  const lista = [];
  const nitidez = num(calidad.nitidez ?? det?.validacion_nitidez?.nitidez);
  const umbral = num(det?.validacion_nitidez?.umbral) ?? 0.42;

  if (nitidez !== null) {
    const tono = nitidez >= 0.6 ? 'verde' : nitidez >= umbral ? 'ambar' : 'rojo';

    lista.push({ clave: 'nitidez', texto: `Nitidez ${tono === 'verde' ? 'buena' : tono === 'ambar' ? 'regular' : 'baja'}`, tono, ayuda: `Valor ${nitidez.toLocaleString('es-BO', { maximumFractionDigits: 2 })} (mínimo ${umbral.toLocaleString('es-BO')}).` });
  }

  const brillo = num(calidad.brillo);

  if (brillo !== null) {
    const ideal = brillo >= 90 && brillo <= 180;
    const aceptable = brillo >= 35 && brillo <= 220;

    lista.push({ clave: 'luz', texto: `Luz ${ideal ? 'buena' : aceptable ? 'regular' : brillo < 90 ? 'escasa' : 'excesiva'}`, tono: ideal ? 'verde' : aceptable ? 'ambar' : 'rojo', ayuda: `Brillo ${Math.round(brillo)} de 255 (ideal entre 90 y 180).` });
  }

  return lista;
}

// Color de una enfermedad: el de su foto de referencia o, si no, según su riesgo base.
export function colorEnfermedad(enfermedad) {
  const ref = referenciaDe(enfermedad?.codigo_enfermedad);

  if (ref) return ref.color;

  return { Critico: 'var(--enf-critico)', Crítico: 'var(--enf-critico)', Alto: 'var(--enf-alto)', Medio: 'var(--enf-medio)' }[enfermedad?.nivel_riesgo_base] || 'var(--enf-sana)';
}

// Severidad: 3 tarjetas que guardan los valores existentes (sin cambiar la base ni el cálculo de
// alertas) y «Otra severidad» para Sin afección y Muy severa.
export const SEVERIDADES_PRINCIPALES = [
  { valor: 'Leve', titulo: 'Baja', descripcion: 'Menos del 5 % de plantas afectadas.' },
  { valor: 'Moderada', titulo: 'Media', descripcion: 'Entre 5 y 25 %.' },
  { valor: 'Severa', titulo: 'Alta', descripcion: 'Más del 25 %.' },
];

export const SEVERIDADES_OTRAS = [
  { valor: 'Sin_afeccion', titulo: 'Sin afección', descripcion: 'No se observan síntomas en campo.' },
  { valor: 'Muy_severa', titulo: 'Muy severa', descripcion: 'Daño generalizado en la parcela.' },
];

export const textoSeveridad = (v) => [...SEVERIDADES_PRINCIPALES, ...SEVERIDADES_OTRAS].find((s) => s.valor === v)?.titulo || (v ? String(v).replace(/_/g, ' ') : '');

// Severidad sugerida por el % de plantas afectadas (solo para preseleccionar la tarjeta).
export function severidadPorPorcentaje(pct) {
  const n = num(pct);

  if (n === null) return null;
  if (n < 5) return 'Leve';
  if (n <= 25) return 'Moderada';

  return 'Severa';
}

export const nombreTecnico = (u) => [u?.name, u?.paterno].filter(Boolean).join(' ');
