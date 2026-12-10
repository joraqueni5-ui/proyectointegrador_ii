<template>
  <div class="pagina vt">
    <PageHeader titulo="Ventas" :migas="[{ texto: 'Comercial' }, { texto: 'Ventas' }]" resumen="Cada venta descuenta stock del almacén; al anularla, el stock vuelve.">
      <BaseButton icono="ti-shopping-cart-plus" @click="router.push({ name: 'nueva-venta' })">Nueva venta</BaseButton>
    </PageHeader>

    <div class="vt__kpis">
      <KpiCard etiqueta="Ventas del mes" :valor="cargandoKpis ? '…' : bolivianos(kpis.ventas_mes)" contexto="Sin contar anuladas" icono="ti-cash" />
      <KpiCard etiqueta="Número de ventas" :valor="cargandoKpis ? '…' : numero(kpis.facturas_emitidas, { decimales: 0 })" contexto="Emitidas este mes" icono="ti-receipt" />
      <KpiCard etiqueta="Ticket promedio" :valor="cargandoKpis ? '…' : bolivianos(kpis.ticket_promedio)" contexto="Total del mes ÷ número de ventas" icono="ti-chart-bar" />
    </div>

    <p v-if="error" class="vt__error" role="alert">
      <i class="ti ti-alert-circle" aria-hidden="true"></i>{{ error }}
      <BaseButton variante="fantasma" icono="ti-refresh" @click="cargarVentas">Reintentar</BaseButton>
    </p>

    <FilterBar v-model:busqueda="busqueda" v-model:activo="filtro" placeholder="Buscar por número de factura o cliente…" :filtros="FILTROS" />

    <DataTable
      :columnas="COLUMNAS"
      :filas="ventas"
      :cargando="cargando"
      :pagina="pagina"
      :por-pagina="POR_PAGINA"
      :total="total"
      :acciones="accionesDe"
      :resaltar-id="resaltar"
      vacio-titulo="Sin ventas"
      vacio-texto="No hay ventas con esos filtros."
      vacio-icono="ti-receipt-off"
      @ver="verDetalle"
      @accion="alAccion"
      @cambiar-pagina="cambiarPagina"
    >
      <template #celda-nro_factura="{ fila }">
        <strong>#{{ fila.nro_factura }}</strong>
        <span class="vt__sec">{{ fila.detalles?.length || 0 }} producto(s)</span>
      </template>
      <template #celda-cliente="{ fila }">
        <strong class="vt__nombre">{{ fila.productor?.nombre_completo || 'Sin cliente' }}</strong>
        <span class="vt__sec">{{ fila.productor?.telefono || 'Sin teléfono' }}</span>
      </template>
      <template #celda-fecha="{ fila }">
        {{ fecha(fila.fecha_emision) }}
        <span v-if="fila.fecha_vencimiento && fila.estado !== 'Pagada' && fila.estado !== 'Anulada'" class="vt__sec">Vence {{ fecha(fila.fecha_vencimiento) }}</span>
      </template>
      <template #celda-metodo="{ fila }">{{ METODO[fila.metodo_pago] || fila.metodo_pago }}</template>
      <template #celda-total="{ fila }"><strong>{{ bolivianos(fila.monto_total) }}</strong></template>
      <template #celda-estado="{ fila }"><StatusBadge :texto="fila.estado" :tono="TONO[fila.estado] || 'gris'" /></template>
    </DataTable>

    <DetailDrawer v-model="drawer" :titulo="detalle ? `Venta #${detalle.nro_factura}` : 'Venta'" subtitulo="Detalle de la venta">
      <template #estado><StatusBadge v-if="detalle" :texto="detalle.estado" :tono="TONO[detalle.estado] || 'gris'" /></template>
      <p v-if="cargandoDetalle" class="vt__sec">Cargando detalle…</p>
      <DocumentoComercialPanel v-else :doc="detalle" tipo="venta" />
      <template #acciones>
        <BaseButton v-if="detalle && detalle.estado !== 'Anulada'" variante="peligro" icono="ti-ban" @click="pedirAnulacion(detalle)">Anular venta</BaseButton>
        <BaseButton v-if="detalle" variante="secundario" icono="ti-printer" @click="abrirComprobante(detalle)">Comprobante</BaseButton>
      </template>
    </DetailDrawer>

    <ConfirmDialog
      v-model="confirmarAnulacion"
      :titulo="aAnular ? `¿Anular la venta #${aAnular.nro_factura}?` : 'Anular venta'"
      texto-confirmar="Sí, anular la venta"
      texto-cargando="Anulando…"
      :cargando="anulando"
      @confirmar="anular"
    >
      <p class="vt__confirm">La venta queda como <strong>Anulada</strong> (no se borra) y el stock vuelve al almacén:</p>
      <ul class="vt__devuelve">
        <li v-for="d in devoluciones" :key="d.clave">{{ d.texto }}</li>
        <li v-if="!devoluciones.length">No se encontraron salidas de stock de esta venta.</li>
      </ul>
      <p v-if="errorAnulacion" class="vt__error-dialogo" role="alert">{{ errorAnulacion }}</p>
    </ConfirmDialog>

    <VentaComprobanteModal v-if="comprobante" :venta="comprobante" @close="comprobante = null" />
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import KpiCard from '@/components/ui/KpiCard.vue';
import FilterBar from '@/components/ui/FilterBar.vue';
import DataTable from '@/components/ui/DataTable.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import DetailDrawer from '@/components/ui/DetailDrawer.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import DocumentoComercialPanel from '@/components/comercial/DocumentoComercialPanel.vue';
import VentaComprobanteModal from '@/components/ventas/VentaComprobanteModal.vue';
import ventaService from '@/services/modules/ventaService';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { normalizeList } from '@/utils/datos';
import { bolivianos, fecha, numero } from '@/utils/formato';
import '@/styles/ventas.css';

const POR_PAGINA = 15;
const COLUMNAS = [
  { clave: 'nro_factura', titulo: 'Factura', ancho: '130px' },
  { clave: 'cliente', titulo: 'Cliente' },
  { clave: 'fecha', titulo: 'Fecha', ancho: '130px' },
  { clave: 'metodo', titulo: 'Pago', ancho: '120px' },
  { clave: 'total', titulo: 'Total', ancho: '130px', align: 'der' },
  { clave: 'estado', titulo: 'Estado', ancho: '120px' },
];
const FILTROS = [
  { valor: '', etiqueta: 'Todas' },
  { valor: 'Pagada', etiqueta: 'Pagadas' },
  { valor: 'Pendiente', etiqueta: 'Pendientes' },
  { valor: 'Parcial', etiqueta: 'Parciales' },
  { valor: 'Anulada', etiqueta: 'Anuladas' },
];
const TONO = { Pagada: 'verde', Pendiente: 'ambar', Parcial: 'azul', Anulada: 'rojo' };
const METODO = { Credito: 'Crédito' };

const route = useRoute();
const router = useRouter();
const toast = useToast();

const ventas = ref([]);
const total = ref(0);
const pagina = ref(1);
const cargando = ref(true);
const error = ref('');
const busqueda = ref('');
const filtro = ref('');
const resaltar = ref(null);

const kpis = ref({ ventas_mes: 0, facturas_emitidas: 0, ticket_promedio: 0 });
const cargandoKpis = ref(true);

const drawer = ref(false);
const detalle = ref(null);
const cargandoDetalle = ref(false);
const comprobante = ref(null);

const confirmarAnulacion = ref(false);
const aAnular = ref(null);
const anulando = ref(false);
const errorAnulacion = ref('');

// Lo que vuelve a cada almacén al anular: las salidas registradas por la venta.
const devoluciones = computed(() =>
  (aAnular.value?.movimientos || [])
    .filter((m) => m.tipo === 'Salida')
    .map((m) => ({
      clave: m.id,
      texto: `${numero(m.cantidad, { decimales: 3 })} ${m.producto?.unidad_medida || ''} de ${m.producto?.nombre_producto || 'producto'} a ${m.almacen?.nombre_almacen || 'su almacén'}`.replace(/\s+/g, ' '),
    })),
);

const accionesDe = (fila) => [
  { id: 'comprobante', etiqueta: 'Ver comprobante', icono: 'ti-printer' },
  ...(fila.estado !== 'Anulada' ? [{ id: 'anular', etiqueta: 'Anular venta', icono: 'ti-ban', peligro: true }] : []),
];

async function cargarKpis() {
  cargandoKpis.value = true;

  try {
    const { data } = await ventaService.dashboard();

    kpis.value = { ventas_mes: data?.ventas_mes ?? 0, facturas_emitidas: data?.facturas_emitidas ?? 0, ticket_promedio: data?.ticket_promedio ?? 0 };
  } catch {
    // Los indicadores son un resumen: si fallan, la lista sigue disponible.
  } finally {
    cargandoKpis.value = false;
  }
}

async function cargarVentas() {
  cargando.value = true;
  error.value = '';

  try {
    const params = { page: pagina.value, per_page: POR_PAGINA };
    const texto = busqueda.value.trim();

    if (texto) params.busqueda = texto.slice(0, 80);
    if (filtro.value) params.estado = filtro.value;

    const { data } = await ventaService.listar(params);

    ventas.value = normalizeList(data);
    total.value = Number(data?.total ?? data?.meta?.total ?? ventas.value.length);
  } catch (e) {
    error.value = obtenerMensajeError(e, 'No se pudieron cargar las ventas.');
    ventas.value = [];
    total.value = 0;
  } finally {
    cargando.value = false;
  }
}

function cambiarPagina(p) {
  pagina.value = p;
  cargarVentas();
}

let espera = null;

watch(busqueda, () => {
  clearTimeout(espera);
  espera = setTimeout(() => {
    pagina.value = 1;
    cargarVentas();
  }, 350);
});

watch(filtro, () => {
  pagina.value = 1;
  cargarVentas();
});

async function obtener(id) {
  const { data } = await ventaService.obtener(id);

  return data;
}

async function verDetalle(fila) {
  drawer.value = true;
  detalle.value = fila;
  cargandoDetalle.value = true;

  try {
    detalle.value = await obtener(fila.id);
  } catch (e) {
    toast.error(obtenerMensajeError(e, 'No se pudo cargar el detalle de la venta.'));
    drawer.value = false;
  } finally {
    cargandoDetalle.value = false;
  }
}

async function abrirComprobante(fila) {
  try {
    comprobante.value = fila.movimientos ? fila : await obtener(fila.id);
  } catch (e) {
    toast.error(obtenerMensajeError(e, 'No se pudo cargar el comprobante.'));
  }
}

async function pedirAnulacion(fila) {
  errorAnulacion.value = '';

  try {
    aAnular.value = fila.movimientos ? fila : await obtener(fila.id);
    confirmarAnulacion.value = true;
  } catch (e) {
    toast.error(obtenerMensajeError(e, 'No se pudo cargar la venta.'));
  }
}

function alAccion({ id, fila }) {
  if (id === 'comprobante') abrirComprobante(fila);
  if (id === 'anular') pedirAnulacion(fila);
}

async function anular() {
  if (!aAnular.value || anulando.value) return;

  anulando.value = true;
  errorAnulacion.value = '';

  try {
    const { data } = await ventaService.cambiarEstado(aAnular.value.id, 'Anulada');

    toast.exito(`Venta #${aAnular.value.nro_factura} anulada. El stock volvió al almacén.`);
    confirmarAnulacion.value = false;

    if (drawer.value && detalle.value?.id === aAnular.value.id) detalle.value = data;

    aAnular.value = null;
    await Promise.all([cargarVentas(), cargarKpis()]);
  } catch (e) {
    errorAnulacion.value = obtenerMensajeError(e, 'No se pudo anular la venta.');
  } finally {
    anulando.value = false;
  }
}

onMounted(async () => {
  await Promise.all([cargarVentas(), cargarKpis()]);

  // Al volver de «Nueva venta» se abre el comprobante de la venta recién registrada.
  const id = Number(route.query.comprobante);

  if (id) {
    resaltar.value = id;
    router.replace({ name: 'ventas' });
    abrirComprobante({ id });
  }
});
</script>

<style scoped>
.vt { display: grid; gap: 16px; }
.vt__kpis { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
.vt__sec { display: block; font-size: 12px; color: var(--t-4a6070); }
.vt__nombre { display: block; overflow-wrap: anywhere; }
.vt__error { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0; padding: 10px 14px; border-radius: 14px; background: var(--f-fef2f2); color: var(--t-b91c1c); }
.vt__confirm { margin: 0 0 6px; }
.vt__devuelve { margin: 0; padding-left: 18px; display: grid; gap: 4px; color: var(--t-111827); font-weight: 600; }
.vt__error-dialogo { margin: 10px 0 0; color: var(--t-b91c1c); font-size: 13px; }
@media (max-width: 900px) { .vt__kpis { grid-template-columns: minmax(0, 1fr); } }
</style>
