// Agenda semanal de inspecciones (B4): semanas, choques de horario y motivo de la visita.
import { partesFecha, sumarDias } from './fechas.js';

const DIAS = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

// Lunes de la semana de una fecha AAAA-MM-DD (sin pasar por la zona horaria del equipo).
export function lunesDe(iso) {
  const p = partesFecha(iso);

  if (!p) return '';

  const dia = new Date(Date.UTC(p.anio, p.mes - 1, p.dia)).getUTCDay(); // 0 = domingo

  return sumarDias(iso, dia === 0 ? -6 : 1 - dia);
}

export function diasDeSemana(lunes) {
  return DIAS.map((nombre, i) => {
    const iso = sumarDias(lunes, i);

    return { iso, nombre, numero: partesFecha(iso).dia, finDeSemana: i >= 5 };
  });
}

// «Semana del 7 al 13 de diciembre» / «del 29 de diciembre al 4 de enero».
export function textoSemana(lunes) {
  const a = partesFecha(lunes);
  const b = partesFecha(sumarDias(lunes, 6));

  if (!a || !b) return '';

  return a.mes === b.mes
    ? `Semana del ${a.dia} al ${b.dia} de ${MESES[b.mes - 1]}`
    : `Semana del ${a.dia} de ${MESES[a.mes - 1]} al ${b.dia} de ${MESES[b.mes - 1]}`;
}

export const minutos = (hora) => {
  const m = /^(\d{1,2}):(\d{2})/.exec(String(hora ?? ''));

  return m ? Number(m[1]) * 60 + Number(m[2]) : null;
};

export const horaCorta = (hora) => (minutos(hora) === null ? '' : String(hora).slice(0, 5));

// Choques: visitas del mismo técnico, el mismo día, a menos de 60 minutos (la misma regla que el backend).
// Devuelve Map<idVisita, visitaConLaQueChoca>.
export function choques(visitas) {
  const resultado = new Map();
  const activas = visitas.filter((v) => v.estado !== 'No_realizada' && minutos(v.hora_visita) !== null);

  for (let i = 0; i < activas.length; i++) {
    for (let j = i + 1; j < activas.length; j++) {
      const a = activas[i];
      const b = activas[j];

      if (a.id_usuario !== b.id_usuario || String(a.fecha_visita).slice(0, 10) !== String(b.fecha_visita).slice(0, 10)) continue;

      if (Math.abs(minutos(a.hora_visita) - minutos(b.hora_visita)) < 60) {
        if (!resultado.has(a.id)) resultado.set(a.id, b);
        if (!resultado.has(b.id)) resultado.set(b.id, a);
      }
    }
  }

  return resultado;
}

// Motivo: no existe una columna en la base; se guarda como primera línea de las observaciones
// («Motivo: Rutina.») y se lee de ahí. Las visitas antiguas no lo tienen.
export const MOTIVOS = [
  { valor: 'Rutina', titulo: 'Rutina', descripcion: 'Visita periódica de control', icono: 'ti-route' },
  { valor: 'Seguimiento de alerta', titulo: 'Seguimiento de alerta', descripcion: 'Revisar una alerta abierta de la parcela', icono: 'ti-bell' },
  { valor: 'Tratamiento', titulo: 'Tratamiento', descripcion: 'Aplicar o revisar un tratamiento', icono: 'ti-flask' },
];

const PREFIJO = /^Motivo:\s*([^.\n]+)\.?\s*\n?/;

export function motivoDe(visita) {
  const m = PREFIJO.exec(String(visita?.observaciones ?? ''));

  return m ? m[1].trim() : null;
}

export function observacionesConMotivo(motivo, observaciones = '') {
  const resto = String(observaciones ?? '').replace(PREFIJO, '').trim();

  return [`Motivo: ${motivo}.`, resto].filter(Boolean).join('\n');
}

// Pasos de una visita en curso.
export function pasosVisita(v) {
  const completada = ['Completada', 'Validada'].includes(v?.estado);

  return [
    { clave: 'llegada', texto: 'Llegada a la parcela', hecho: Boolean(v?.fecha_inicio) || completada || v?.estado === 'En_proceso' },
    { clave: 'plantas', texto: 'Plantas revisadas', hecho: v?.pct_plantas_afectadas !== null && v?.pct_plantas_afectadas !== undefined },
    { clave: 'foto', texto: 'Foto y diagnóstico IA', hecho: Number(v?.diagnosticos_count ?? 0) > 0 },
    { clave: 'cierre', texto: 'Observaciones y cierre', hecho: completada },
  ];
}

export function nombreTecnico(u) {
  return u ? [u.name, u.paterno].filter(Boolean).join(' ') : 'Sin técnico';
}
