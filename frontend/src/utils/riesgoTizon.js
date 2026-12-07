// Riesgo de tizón tardío por clima (B6): colores, textos y la recomendación. Los niveles los
// calcula el backend (criterio de Hutton, config/riesgo_tizon.php); aquí solo se presentan.

import { tienePermiso, usuarioGuardado } from '@/utils/permisos';

export const COLOR_RIESGO = { Alto: '#f07a2a', Medio: '#fde68a', Bajo: 'rgba(255, 255, 255, 0.22)' };
// En fondos claros (mapas y fichas) el «Bajo» va en verde.
export const COLOR_RIESGO_CLARO = { Alto: '#f07a2a', Medio: '#d97706', Bajo: '#2e7d5a', sin: '#8ba3b5' };

const CORTO = { domingo: 'Dom', lunes: 'Lun', martes: 'Mar', miércoles: 'Mié', jueves: 'Jue', viernes: 'Vie', sábado: 'Sáb' };

export const diaCorto = (dia) => CORTO[dia] || dia;

// Mismos permisos que exige /api/clima.
export const puedeVerClima = () => ['gestionar_parcelas', 'ver_inspecciones', 'ver_diagnosticos', 'ver_alertas'].some((p) => tienePermiso(usuarioGuardado(), p));

function listaDias(dias) {
  const n = dias.map((d) => d.dia);

  return n.length <= 1 ? n.join('') : `${n.slice(0, -1).join(', ')} y ${n.at(-1)}`;
}

// «Alto viernes y sábado» / «Medio lunes» / «Bajo los próximos 7 días».
export function resumenRiesgo(dias) {
  for (const nivel of ['Alto', 'Medio']) {
    const conNivel = dias.filter((d) => d.nivel === nivel);

    if (conNivel.length) return `${nivel} ${listaDias(conNivel)}`;
  }

  return dias.some((d) => d.nivel) ? `Bajo los próximos ${dias.length} días` : 'Sin datos de pronóstico';
}

const DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

// Recomendación con el conteo real de cultivos. Se consideran las comunidades con riesgo alto o medio
// en algún día; si las de riesgo no tienen cultivos activos, se dice así (no se inventa nada).
export function recomendacion(dias, comunidades) {
  const enRiesgo = (c) => c.dias.some((d) => d.nivel === 'Alto' || d.nivel === 'Medio');
  const expuestas = comunidades.filter(enRiesgo);

  if (!expuestas.length) return 'No se espera un periodo favorable al tizón tardío según el criterio usado. Sigue con el monitoreo de rutina.';

  const conCultivos = expuestas.filter((c) => c.cultivos_activos > 0);

  if (!conCultivos.length) {
    const donde = expuestas.length === 1 ? expuestas[0].nombre : `${expuestas.length} comunidades`;

    return `Hay días de riesgo en ${donde}, pero allí no hay cultivos activos registrados.`;
  }

  // Primer día con riesgo entre las comunidades que sí tienen cultivos.
  const fechas = conCultivos.flatMap((c) => c.dias.filter((d) => d.nivel === 'Alto' || d.nivel === 'Medio'));
  const primero = fechas.sort((a, b) => a.fecha.localeCompare(b.fecha))[0];
  const nivel = fechas.some((d) => d.nivel === 'Alto') ? 'alto' : 'medio';
  const indice = dias.findIndex((d) => d.fecha === primero.fecha);
  const cuando = indice <= 0 ? 'hoy' : `el ${DIAS[(DIAS.indexOf(primero.dia) + 6) % 7]}`;
  const cultivos = conCultivos.reduce((s, c) => s + c.cultivos_activos, 0);
  const flor = conCultivos.reduce((s, c) => s + c.en_floracion, 0);
  const donde = conCultivos.length === 1 ? conCultivos[0].nombre : `${conCultivos.length} comunidades`;
  const parcelas = cultivos === 1 ? 'la parcela con cultivo activo' : `las ${cultivos} parcelas con cultivo activo`;

  return `Conviene aplicar fungicida preventivo ${cuando} en ${parcelas} de ${donde}${flor ? ` (${flor} en floración)` : ''}: riesgo ${nivel} desde el ${primero.dia}.`;
}
