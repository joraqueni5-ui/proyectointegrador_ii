// Textos de cabecera de un diagnóstico (validación y resultado del nuevo diagnóstico).
import { fecha, fechaRelativa, numero } from '@/utils/formato';
import { nombreTecnico } from '@/utils/diagnostico';
import { nombreCortoProductor } from '@/utils/opcionesSelect';

const dos = (n) => String(n).padStart(2, '0');

// created_at llega en UTC ("…Z"): se pasa a la hora local del navegador. "hoy 09:42", "hace 3 días, 15:10".
export function momentoLocal(iso) {
  const d = new Date(iso);

  if (!iso || Number.isNaN(d.getTime())) return '';

  const dia = `${d.getFullYear()}-${dos(d.getMonth() + 1)}-${dos(d.getDate())}`;
  const rel = fechaRelativa(dia);

  return `${/^\d/.test(rel) ? fecha(dia) : rel.toLowerCase()} ${dos(d.getHours())}:${dos(d.getMinutes())}`;
}

// "<Parcela> · <Productor> · <Comunidad>"
export function tituloDiagnostico(d) {
  const p = d?.inspeccion?.parcela;

  return [p?.nombre_visible || p?.nombre_referencial || p?.codigo_parcela, nombreCortoProductor(p?.productor), p?.productor?.comunidad?.nombre_comunidad].filter(Boolean).join(' · ') || `Diagnóstico #${d?.id}`;
}

// "Foto de <técnico> · hoy 09:42 · <variedad> en <etapa> · -16,3012, -68,5123"
export function subtituloDiagnostico(d, momento = momentoLocal) {
  const i = d?.inspeccion;
  const cultivo = i?.cultivo;
  const etapa = i?.etapa_fenologica?.nombre || cultivo?.etapa_fenologica?.nombre;
  const p = i?.parcela;
  const coords = p?.latitud && p?.longitud ? `${numero(p.latitud, { decimales: 4 })}, ${numero(p.longitud, { decimales: 4 })}` : '';

  return [
    i?.usuario ? `Foto de ${nombreTecnico(i.usuario)}` : 'Foto',
    momento(d?.created_at),
    cultivo?.variedad_papa ? `${cultivo.variedad_papa}${etapa ? ` en ${etapa.toLowerCase()}` : ''}` : '',
    coords,
  ]
    .filter(Boolean)
    .join(' · ');
}
