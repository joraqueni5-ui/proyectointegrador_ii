// Cosechas: color fijo por calidad y por destino (StatusBadge) para tablas, detalle y filtros.

const TONO_CALIDAD = { Primera: 'verde', Segunda: 'azul', Tercera: 'ambar', Descarte: 'gris' };

export const CALIDADES = ['Primera', 'Segunda', 'Tercera', 'Descarte'];
export const DESTINOS = ['Venta', 'Semilla', 'Autoconsumo', 'Mixto'];

export const tonoCalidad = (calidad) => TONO_CALIDAD[calidad] || 'gris';
