<template>
  <div v-if="doc" class="dc">
    <dl class="dc__datos">
      <div><dt>Cliente</dt><dd>{{ doc.productor?.nombre_completo || 'Sin cliente' }}<small v-if="doc.productor?.telefono">{{ doc.productor.telefono }}</small></dd></div>
      <div><dt>Emitida</dt><dd>{{ fecha(doc.fecha_emision) }}</dd></div>
      <div><dt>{{ tipo === 'cotizacion' ? 'Válida hasta' : 'Vence el pago' }}</dt><dd>{{ doc.fecha_vencimiento ? fecha(doc.fecha_vencimiento) : 'Sin fecha' }}</dd></div>
      <div><dt>Método de pago</dt><dd>{{ METODO[doc.metodo_pago] || doc.metodo_pago || 'Sin dato' }}</dd></div>
      <div><dt>Registrado por</dt><dd>{{ nombreUsuario(doc.usuario) }}</dd></div>
      <div v-if="doc.aprobador"><dt>Aprobada por</dt><dd>{{ nombreUsuario(doc.aprobador) }}</dd></div>
      <div v-if="doc.factura"><dt>Venta generada</dt><dd>Factura #{{ doc.factura.nro_factura }}</dd></div>
      <div v-if="doc.motivo_rechazo" class="dc__ancho"><dt>Motivo del rechazo</dt><dd>{{ doc.motivo_rechazo }}</dd></div>
    </dl>

    <section>
      <h3>Productos</h3>
      <ul class="dc__lineas">
        <li v-for="d in doc.detalles || []" :key="d.id">
          <div>
            <strong>{{ d.producto?.nombre_producto || 'Producto' }}</strong>
            <small>{{ numero(d.cantidad, { decimales: 3 }) }} {{ d.producto?.unidad_medida || '' }} × {{ bolivianos(d.precio_unitario) }}<template v-if="d.almacen"> · {{ d.almacen.nombre_almacen }}</template></small>
          </div>
          <span>{{ bolivianos(d.subtotal) }}</span>
        </li>
        <li v-if="!doc.detalles?.length" class="dc__vacio">Sin productos.</li>
      </ul>
    </section>

    <dl class="dc__totales">
      <div><dt>Subtotal</dt><dd>{{ bolivianos(doc.subtotal) }}</dd></div>
      <div><dt>Descuento</dt><dd>{{ bolivianos(doc.descuento) }}</dd></div>
      <div class="dc__total"><dt>Total</dt><dd>{{ bolivianos(doc.monto_total) }}</dd></div>
    </dl>

    <section v-if="doc.movimientos?.length">
      <h3>Movimientos de inventario</h3>
      <ul class="dc__lineas">
        <li v-for="m in doc.movimientos" :key="m.id">
          <div>
            <strong :class="m.tipo === 'Entrada' ? 'dc__entrada' : 'dc__salida'">{{ m.tipo === 'Entrada' ? 'Devolución' : 'Salida' }} · {{ m.producto?.nombre_producto || 'Producto' }}</strong>
            <small>{{ m.almacen?.nombre_almacen || 'Almacén' }}</small>
          </div>
          <span>{{ numero(m.cantidad, { decimales: 3 }) }} {{ m.producto?.unidad_medida || '' }}</span>
        </li>
      </ul>
    </section>

    <p v-if="doc.observaciones" class="dc__obs"><strong>Observaciones:</strong> {{ doc.observaciones }}</p>
  </div>
</template>

<script setup>
import { bolivianos, fecha, numero } from '@/utils/formato';

// Detalle de una venta o una cotización, para el panel lateral (B9).
defineProps({
  doc: { type: Object, default: null },
  tipo: { type: String, default: 'venta' },
});

const METODO = { Credito: 'Crédito' };

function nombreUsuario(u) {
  return u ? [u.name, u.paterno, u.materno].filter(Boolean).join(' ') : 'Sin dato';
}
</script>

<style scoped>
.dc { display: grid; gap: 18px; }
.dc h3 { margin: 0 0 8px; font-size: 14px; font-weight: 800; color: var(--t-111827); }
.dc__datos { margin: 0; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
.dc__datos dt { font-size: 12px; color: var(--t-4a6070); font-weight: 600; }
.dc__datos dd { margin: 2px 0 0; font-weight: 700; color: var(--t-111827); display: grid; overflow-wrap: anywhere; }
.dc__datos small { font-weight: 500; color: var(--t-4a6070); }
.dc__ancho { grid-column: 1 / -1; }
.dc__lineas { list-style: none; margin: 0; padding: 0; display: grid; gap: 6px; }
.dc__lineas li { display: flex; justify-content: space-between; gap: 10px; padding: 10px 12px; border: 1px solid var(--b-e3ebe6); border-radius: 12px; }
.dc__lineas li > div { display: grid; min-width: 0; }
.dc__lineas small { color: var(--t-4a6070); font-size: 12px; }
.dc__lineas span { font-weight: 700; white-space: nowrap; }
.dc__vacio { color: var(--t-4a6070); }
.dc__entrada { color: var(--t-1a5c3e); }
.dc__salida { color: var(--t-c2410c); }
.dc__totales { margin: 0; display: grid; gap: 6px; padding: 12px 14px; background: var(--f-f6f9f7); border-radius: 14px; }
.dc__totales div { display: flex; justify-content: space-between; }
.dc__totales dt { color: var(--t-4a6070); }
.dc__totales dd { margin: 0; font-weight: 700; }
.dc__total dt, .dc__total dd { font-size: 18px; font-weight: 800; color: var(--t-0d3d2b); }
.dc__obs { margin: 0; font-size: 13px; color: var(--t-4a6070); }
@media (max-width: 480px) { .dc__datos { grid-template-columns: minmax(0, 1fr); } }
</style>
