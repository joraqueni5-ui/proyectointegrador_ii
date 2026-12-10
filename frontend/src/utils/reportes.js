// Catálogo de reportes (B10): una sola pantalla con 2 grupos. Cada reporte sabe a qué endpoint va,
// con qué parámetro de tipo y qué filtros propios muestra. Los permisos son los del backend:
//   Sanidad   → ver_reportes Y ver_diagnosticos (ReporteFitosanitarioController)
//   Comercial → ver_reportes (ruta) Y (gestionar_ventas O gestionar_inventario) (ReporteController)
import { tienePermiso } from './permisos.js';
import { hoyIso } from './fechas.js';

export const GRUPOS = [
  { id: 'sanidad', titulo: 'Sanidad', icono: 'ti-plant-2' },
  { id: 'comercial', titulo: 'Comercial', icono: 'ti-receipt' },
];

export const REPORTES = [
  { id: 'general', grupo: 'sanidad', titulo: 'General', descripcion: 'Inspecciones, diagnósticos y alertas en una sola tabla.', filtros: ['productor', 'tecnico'] },
  { id: 'inspecciones', grupo: 'sanidad', titulo: 'Inspecciones', descripcion: 'Visitas técnicas con su estado.', filtros: ['productor', 'tecnico', 'estado_inspeccion'] },
  { id: 'diagnosticos', grupo: 'sanidad', titulo: 'Diagnósticos', descripcion: 'Enfermedad, confianza y validación de cada foto.', filtros: ['productor', 'enfermedad', 'estado_validacion'] },
  { id: 'por_parcela', grupo: 'sanidad', titulo: 'Por parcela', descripcion: 'Enfermedades, alertas y acciones de cada parcela.', filtros: ['productor'] },
  { id: 'por_tecnico', grupo: 'sanidad', titulo: 'Por técnico', descripcion: 'Trabajo realizado y parcelas atendidas.', filtros: ['tecnico'] },
  { id: 'por_enfermedad', grupo: 'sanidad', titulo: 'Por enfermedad', descripcion: 'Enfermedades detectadas y parcelas afectadas.', filtros: ['enfermedad'] },
  { id: 'alertas', grupo: 'sanidad', titulo: 'Alertas', descripcion: 'Alertas con su riesgo y lo que se hizo.', filtros: ['productor', 'nivel_riesgo'] },
  { id: 'no_realizadas', grupo: 'sanidad', titulo: 'Visitas no realizadas', descripcion: 'Inspecciones que no se hicieron y su motivo.', filtros: ['tecnico'] },
  { id: 'pre_siembra', grupo: 'sanidad', titulo: 'Pre siembra', descripcion: 'Inspecciones antes de registrar el cultivo.', filtros: ['productor'] },
  { id: 'eficacia', grupo: 'sanidad', titulo: 'Eficacia de tratamientos', descripcion: 'Qué productos bajan más la afectación y cuánto tardan las alertas.', filtros: ['productor', 'enfermedad'] },
  { id: 'ventas', grupo: 'comercial', titulo: 'Ventas', descripcion: 'Ventas con su estado, pago y total.', filtros: ['productor', 'estado_venta', 'metodo_pago'] },
  { id: 'cotizaciones', grupo: 'comercial', titulo: 'Cotizaciones', descripcion: 'Cotizaciones y si se convirtieron en venta.', filtros: ['productor', 'estado_cotizacion'] },
  { id: 'movimientos', grupo: 'comercial', titulo: 'Movimientos de inventario', descripcion: 'Entradas, salidas y ajustes por almacén.', filtros: ['producto', 'almacen', 'tipo_movimiento'] },
  { id: 'inventario', grupo: 'comercial', titulo: 'Inventario actual', descripcion: 'Stock por producto y almacén.', filtros: ['almacen', 'categoria'], sinFechas: true },
  { id: 'productos', grupo: 'comercial', titulo: 'Productos', descripcion: 'Catálogo con precio y stock total.', filtros: ['categoria'], sinFechas: true },
  { id: 'alertas_stock', grupo: 'comercial', titulo: 'Alertas de stock', descripcion: 'Productos bajo el mínimo o sin stock.', filtros: ['almacen'], sinFechas: true },
];

// Filtro de la pantalla → nombre del parámetro que espera cada backend.
export const PARAMETROS = {
  productor: 'id_productor',
  tecnico: 'id_usuario',
  enfermedad: 'id_enfermedad',
  producto: 'id_producto',
  almacen: 'id_almacen',
  estado_inspeccion: 'estado_inspeccion',
  estado_validacion: 'estado_validacion',
  nivel_riesgo: 'nivel_riesgo',
  estado_venta: 'estado',
  estado_cotizacion: 'estado',
  metodo_pago: 'metodo_pago',
  tipo_movimiento: 'tipo_movimiento',
  categoria: 'categoria',
};

const op = (lista) => lista.map(([valor, etiqueta]) => ({ valor, etiqueta: etiqueta ?? valor }));

export const OPCIONES_FIJAS = {
  estado_inspeccion: op([['Pendiente'], ['En_proceso', 'En proceso'], ['Completada'], ['Validada'], ['No_realizada', 'No realizada']]),
  estado_validacion: op([['Pendiente'], ['Confirmado'], ['Corregido'], ['Rechazado']]),
  nivel_riesgo: op([['Bajo'], ['Medio'], ['Alto'], ['Critico', 'Crítico']]),
  estado_venta: op([['Pagada'], ['Pendiente'], ['Parcial'], ['Anulada']]),
  estado_cotizacion: op([['Pendiente', 'Por aprobar'], ['Aprobada'], ['Convertida'], ['Rechazada'], ['Anulada']]),
  metodo_pago: op([['Efectivo'], ['Transferencia'], ['QR'], ['Credito', 'Crédito'], ['Otro']]),
  tipo_movimiento: op([['Entrada'], ['Salida']]),
  categoria: op([['Semilla'], ['Bioinsumo'], ['Agroquimico', 'Agroquímico'], ['Fertilizante'], ['Equipo'], ['Otro']]),
};

export const ETIQUETA_FILTRO = {
  productor: 'Productor',
  tecnico: 'Técnico',
  enfermedad: 'Enfermedad',
  producto: 'Producto',
  almacen: 'Almacén',
  estado_inspeccion: 'Estado de la inspección',
  estado_validacion: 'Validación',
  nivel_riesgo: 'Nivel de riesgo',
  estado_venta: 'Estado',
  estado_cotizacion: 'Estado',
  metodo_pago: 'Método de pago',
  tipo_movimiento: 'Tipo',
  categoria: 'Categoría',
};

export function gruposPermitidos(usuario) {
  const verReportes = tienePermiso(usuario, 'ver_reportes');

  return {
    sanidad: verReportes && tienePermiso(usuario, 'ver_diagnosticos'),
    comercial: verReportes && tienePermiso(usuario, ['gestionar_ventas', 'gestionar_inventario']),
  };
}

export function reportesPermitidos(usuario) {
  const g = gruposPermitidos(usuario);

  return REPORTES.filter((r) => g[r.grupo]);
}

// Parámetros para el endpoint: tipo (o tipo_reporte), fechas y solo los filtros de ese reporte.
export function parametros(reporte, filtros) {
  const p = reporte.grupo === 'sanidad' ? { tipo_reporte: reporte.id } : { tipo: reporte.id };

  if (!reporte.sinFechas) {
    if (filtros.desde) p.fecha_inicio = filtros.desde;
    if (filtros.hasta) p.fecha_fin = filtros.hasta;
  }

  for (const f of reporte.filtros) {
    const v = filtros[f];

    if (v !== null && v !== undefined && v !== '') p[PARAMETROS[f]] = v;
  }

  return p;
}

// Validación de fechas igual al backend: hasta ≥ desde y como máximo 3 años (1096 días).
export function errorRango(desde, hasta) {
  if (desde && hasta && hasta < desde) return 'La fecha «Hasta» debe ser igual o posterior a «Desde».';

  if (desde && hasta) {
    const dias = (Date.parse(`${hasta}T00:00:00Z`) - Date.parse(`${desde}T00:00:00Z`)) / 86400000;

    if (dias > 1096) return 'El rango no puede superar los 3 años. Acorta las fechas.';
  }

  return '';
}

export function esteMes(hoy = hoyIso()) {
  return { desde: `${hoy.slice(0, 8)}01`, hasta: hoy };
}

// «reporte-de-ventas_08-12-2026.pdf»
export function nombreArchivo(titulo, extension, hoy = hoyIso()) {
  const slug = String(titulo || 'reporte')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-|-$/g, '');
  const [a, m, d] = hoy.split('-');

  return `${slug}_${d}-${m}-${a}.${extension}`;
}

// Claves del resumen del backend → etiqueta legible (espejo de App\Support\FormatoReporte).
const ETIQUETAS_RESUMEN = {
  total_facturas: 'Ventas',
  total_vendido: 'Total vendido (Bs)',
  total_pendiente: 'Por cobrar (Bs)',
  parcelas_evaluadas: 'Parcelas evaluadas',
  productores_atendidos: 'Productores atendidos',
  diagnosticos: 'Diagnósticos',
  riesgo_alto_critico: 'Riesgo alto o crítico',
  enfermedad_principal: 'Enfermedad principal',
  riesgo_principal: 'Riesgo principal',
  estado_predominante: 'Estado predominante',
  alertas_tratadas: 'Alertas tratadas',
  tiempo_medio_resolucion: 'Tiempo medio de resolución',
  resueltas_a_tiempo: 'Resueltas a tiempo',
  cerradas_sin_evidencia: 'Cerradas sin evidencia completa',
  reincidencia: 'Reincidencia',
};

export function etiquetaResumen(clave) {
  const t = ETIQUETAS_RESUMEN[clave] ?? String(clave).replace(/_/g, ' ');

  return t.charAt(0).toUpperCase() + t.slice(1);
}

// Montos en bolivianos (los conteos como total_facturas no).
export const esMonto = (clave) => /^(total|subtotal|descuento|total_vendido|total_pendiente)$|monto|valor|precio|costo/.test(String(clave));
