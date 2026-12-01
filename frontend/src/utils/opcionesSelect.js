// Plantillas de opciones para BaseSelect: una función por entidad, para que "una parcela" se vea
// igual en todos los formularios y filtros. Cada una devuelve
//   { valor, etiqueta (título), detalle (subtítulo), chip (código), grupo, detalleTono, cursiva }.

import { fecha, hectareas, numero } from '@/utils/formato';

const nombreCompleto = (u) => [u?.name, u?.paterno, u?.materno].filter(Boolean).join(' ') || u?.nombre_completo || u?.nombre || '';

export const nombreCortoProductor = (p) => {
  if (!p) return '';

  return [String(p.nombres || '').split(' ')[0], p.apellido_paterno].filter(Boolean).join(' ') || p.nombre_completo || '';
};

const ciProductor = (p) => `CI ${p.carnet_identidad ?? ''}${p.complemento_ci ? `-${p.complemento_ci}` : ''} ${p.ci_extension ?? ''}`.trim();
const plural = (n, uno, varios) => `${numero(n, { decimales: 0 })} ${n === 1 ? uno : varios}`;

// ---------- Parcela
// título: nombre visible · subtítulo: productor · superficie · cultivo y etapa · chip: código · grupo: comunidad
export function opcionParcela(p, { cultivo = p.cultivo_activo } = {}) {
  const etapa = cultivo?.etapa_fenologica?.nombre || cultivo?.etapaFenologica?.nombre;
  const partes = [
    nombreCortoProductor(p.productor),
    p.superficie_ha !== null && p.superficie_ha !== undefined ? hectareas(p.superficie_ha) : null,
    // undefined = la pantalla no cargó el cultivo (no se afirma nada); null = sin cultivo activo
    cultivo === undefined ? null : cultivo ? [cultivo.variedad_papa, etapa].filter(Boolean).join(', ') : 'sin cultivo activo',
  ];
  const comunidad = p.productor?.comunidad;

  return {
    valor: p.id,
    etiqueta: p.nombre_visible || p.nombre_referencial || p.codigo_parcela,
    detalle: partes.filter(Boolean).join(' · '),
    chip: p.codigo_parcela,
    grupo: comunidad ? [comunidad.nombre_comunidad, comunidad.municipio].filter(Boolean).join(' · ') : 'Sin comunidad',
  };
}

// ---------- Productor
export function opcionProductor(p) {
  return {
    valor: p.id,
    etiqueta: p.nombre_completo || nombreCompleto(p),
    detalle: [ciProductor(p), p.comunidad?.nombre_comunidad, p.parcelas_count !== undefined ? plural(p.parcelas_count, 'parcela', 'parcelas') : null].filter(Boolean).join(' · '),
  };
}

// ---------- Técnico / usuario
export function opcionTecnico(u) {
  const cargo = u.cargo || u.rol?.nombre || u.rol || '';
  const visitas = u.visitas_semana !== undefined && u.visitas_semana !== null ? plural(Number(u.visitas_semana), 'visita esta semana', 'visitas esta semana') : null;

  return { valor: u.id, etiqueta: nombreCompleto(u), detalle: [cargo, visitas].filter(Boolean).join(' · ') };
}

export const opcionUsuario = opcionTecnico;

// ---------- Cultivo (siembra)
// `conParcela`: cuando la lista mezcla varias parcelas, el subtítulo empieza con el nombre de la parcela.
export function opcionCultivo(c, { conParcela = false } = {}) {
  const etapa = c.etapa_fenologica?.nombre || c.etapaFenologica?.nombre;
  const parcela = conParcela ? c.parcela?.nombre_visible || c.parcela?.nombre_referencial || c.parcela?.codigo_parcela : null;

  return {
    valor: c.id,
    etiqueta: c.variedad_papa,
    detalle: [parcela, c.fecha_siembra ? `sembrado el ${fecha(c.fecha_siembra)}` : null, etapa].filter(Boolean).join(' · '),
    chip: `#${c.id}`,
  };
}

// ---------- Producto
// `stock`: número disponible en el almacén elegido (undefined = no se sabe); sin stock se avisa en ámbar.
export function opcionProducto(p, { almacen = '', stock } = {}) {
  const base = [p.categoria];
  const sinStock = stock !== undefined && Number(stock) <= 0;

  if (stock !== undefined && !sinStock) base.push(`stock ${numero(stock, { decimales: 2 })}${p.unidad_medida ? ` ${p.unidad_medida}` : ''}${almacen ? ` en ${almacen}` : ''}`);

  return {
    valor: p.id,
    etiqueta: p.nombre_producto,
    detalle: sinStock ? `Sin stock${almacen ? ` en ${almacen}` : ''}` : base.filter(Boolean).join(' · '),
    detalleTono: sinStock ? 'ambar' : 'normal',
    chip: p.codigo_producto,
  };
}

// ---------- Almacén
export function opcionAlmacen(a) {
  return { valor: a.id, etiqueta: a.nombre_almacen, detalle: [a.ubicacion, a.departamento].filter(Boolean).join(' · ') };
}

// ---------- Comunidad
export function opcionComunidad(c) {
  return { valor: c.id, etiqueta: c.nombre_comunidad, detalle: [c.municipio, c.provincia].filter(Boolean).join(' · ') };
}

// ---------- Enfermedad
export function opcionEnfermedad(e) {
  return { valor: e.id, etiqueta: e.nombre_comun, detalle: e.nombre_cientifico || '', cursiva: true, chip: e.codigo_enfermedad || undefined };
}

// ---------- Etapa fenológica
export function opcionEtapa(e) {
  return { valor: e.id, etiqueta: e.nombre, detalle: e.descripcion || '' };
}

// ---------- Opciones simples
// opcionesSimples(['Cultivo', 'Suelo']) o opcionesSimples([['M', 'Masculino'], ['F', 'Femenino']])
export const opcionesSimples = (lista) => lista.map((x) => (Array.isArray(x) ? { valor: x[0], etiqueta: x[1] } : { valor: x, etiqueta: String(x) }));

export const SI_NO = [
  { valor: true, etiqueta: 'Sí' },
  { valor: false, etiqueta: 'No' },
];

// Si dos opciones tienen el mismo título, se les agrega un chip para distinguirlas.
export function marcarRepetidas(opciones, chip = (o) => `#${o.valor}`) {
  const veces = new Map();

  for (const o of opciones) veces.set(o.etiqueta, (veces.get(o.etiqueta) || 0) + 1);

  return opciones.map((o) => (veces.get(o.etiqueta) > 1 && !o.chip ? { ...o, chip: chip(o) } : o));
}

// ---------- Inspección: título = parcela; subtítulo = "Inspección #id · fecha · estado"; chip = #id
export function opcionInspeccion(i) {
  const parcela = i.parcela?.nombre_visible || i.parcela?.nombre_referencial || i.parcela?.codigo_parcela || 'Sin parcela';

  return {
    valor: i.id,
    etiqueta: parcela,
    detalle: [i.fecha_visita ? fecha(i.fecha_visita) : null, i.estado ? String(i.estado).replace(/_/g, ' ') : null].filter(Boolean).join(' · '),
    chip: `#${i.id}`,
  };
}

// Los filtros de las pantallas actuales guardan ids como texto (así llegaban del <select> nativo).
export const comoTexto = (opcion) => ({ ...opcion, valor: String(opcion.valor) });
