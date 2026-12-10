<template>
  <div class="pagina ct">
    <PageHeader titulo="Cotizaciones" :migas="[{ texto: 'Comercial' }, { texto: 'Cotizaciones' }]" :resumen="`No descuentan stock. Vencen a los ${resumen.dias_validez} días y se convierten en venta una sola vez.`">
      <BaseButton icono="ti-file-plus" @click="router.push({ name: 'nueva-venta', query: { tipo: 'cotizacion' } })">Nueva cotización</BaseButton>
    </PageHeader>

    <div class="ct__kpis">
      <KpiCard etiqueta="Por aprobar" :valor="cargandoResumen ? '…' : numero(resumen.por_aprobar, { decimales: 0 })" contexto="Esperan aprobación" icono="ti-hourglass" :alerta="resumen.por_aprobar > 0" />
      <KpiCard etiqueta="Por vencer" :valor="cargandoResumen ? '…' : numero(resumen.por_vencer, { decimales: 0 })" :contexto="resumen.vencidas ? `En 7 días · ${numero(resumen.vencidas, { decimales: 0 })} ya vencidas` : 'En los próximos 7 días'" icono="ti-calendar-time" :alerta="resumen.por_vencer > 0" />
      <KpiCard etiqueta="Convertidas en venta" :valor="cargandoResumen ? '…' : numero(resumen.convertidas, { decimales: 0 })" :contexto="`${numero(resumen.convertidas_mes, { decimales: 0 })} este mes`" icono="ti-receipt" />
    </div>

    <p v-if="error" class="ct__error" role="alert">
      <i class="ti ti-alert-circle" aria-hidden="true"></i>{{ error }}
      <BaseButton variante="fantasma" icono="ti-refresh" @click="cargar">Reintentar</BaseButton>
    </p>

    <FilterBar v-model:busqueda="busqueda" v-model:activo="filtro" placeholder="Buscar por número o cliente…" :filtros="FILTROS" />

    <DataTable
      :columnas="COLUMNAS"
      :filas="cotizaciones"
      :cargando="cargando"
      :pagina="pagina"
      :por-pagina="POR_PAGINA"
      :total="total"
      :acciones="accionesDe"
      vacio-titulo="Sin cotizaciones"
      vacio-texto="No hay cotizaciones con esos filtros."
      vacio-icono="ti-file-invoice"
      @ver="verDetalle"
      @accion="alAccion"
      @cambiar-pagina="cambiarPagina"
    >
      <template #celda-nro_cotizacion="{ fila }">
        <strong>{{ fila.nro_cotizacion || `COT-${fila.id}` }}</strong>
        <span class="ct__sec">{{ fila.detalles?.length || 0 }} producto(s)</span>
      </template>
      <template #celda-cliente="{ fila }">
        <strong class="ct__nombre">{{ fila.productor?.nombre_completo || 'Sin cliente' }}</strong>
        <span class="ct__sec">{{ fila.productor?.telefono || 'Sin teléfono' }}</span>
      </template>
      <template #celda-fecha="{ fila }">
        {{ fecha(fila.fecha_emision) }}
        <span v-if="fila.fecha_vencimiento" class="ct__sec" :class="{ 'ct__vencida': vencida(fila) }">{{ vencida(fila) ? 'Venció' : 'Vence' }} {{ fecha(fila.fecha_vencimiento) }}</span>
      </template>
      <template #celda-total="{ fila }"><strong>{{ bolivianos(fila.monto_total) }}</strong></template>
      <template #celda-estado="{ fila }">
        <StatusBadge :texto="fila.estado" :tono="TONO[fila.estado] || 'gris'" />
        <span v-if="fila.factura" class="ct__sec">Venta #{{ fila.factura.nro_factura }}</span>
      </template>
    </DataTable>

    <DetailDrawer v-model="drawer" :titulo="detalle ? detalle.nro_cotizacion || `COT-${detalle.id}` : 'Cotización'" subtitulo="Detalle de la cotización">
      <template #estado><StatusBadge v-if="detalle" :texto="detalle.estado" :tono="TONO[detalle.estado] || 'gris'" /></template>
      <p v-if="cargandoDetalle" class="ct__sec">Cargando detalle…</p>
      <DocumentoComercialPanel v-else :doc="detalle" tipo="cotizacion" />
      <template #acciones>
        <BaseButton v-for="a in (detalle ? accionesDe(detalle) : [])" :key="a.id" :variante="a.peligro ? 'peligro' : a.id === 'convertir' || a.id === 'aprobar' ? 'primario' : 'secundario'" :icono="a.icono" @click="alAccion({ id: a.id, fila: detalle })">{{ a.etiqueta }}</BaseButton>
      </template>
    </DetailDrawer>

    <ConfirmDialog
      v-model="confirmar"
      :titulo="textos.titulo"
      :texto-confirmar="textos.boton"
      :peligro="accion === 'anular' || accion === 'rechazar'"
      :cargando="trabajando"
      @confirmar="ejecutar"
    >
      <p class="ct__confirm">{{ textos.mensaje }}</p>
      <ul v-if="accion === 'convertir' && objetivo?.detalles?.length" class="ct__lista">
        <li v-for="d in objetivo.detalles" :key="d.id">{{ numero(d.cantidad, { decimales: 3 }) }} {{ d.producto?.unidad_medida || '' }} de {{ d.producto?.nombre_producto || 'producto' }}<template v-if="d.almacen"> de {{ d.almacen.nombre_almacen }}</template></li>
      </ul>
      <BaseInput
        v-if="accion === 'rechazar'"
        v-model="motivo"
        etiqueta="Motivo del rechazo"
        obligatorio
        multilinea
        :filas="3"
        :maxlength="500"
        placeholder="Ejemplo: el cliente pidió otro producto"
        :error="errorMotivo"
        :mostrar-errores="intentoMotivo"
      />
      <p v-if="errorAccion" class="ct__error-dialogo" role="alert">{{ errorAccion }}</p>
    </ConfirmDialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import KpiCard from '@/components/ui/KpiCard.vue';
import FilterBar from '@/components/ui/FilterBar.vue';
import DataTable from '@/components/ui/DataTable.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import DetailDrawer from '@/components/ui/DetailDrawer.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import DocumentoComercialPanel from '@/components/comercial/DocumentoComercialPanel.vue';
import cotizacionService from '@/services/modules/cotizacionService';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { normalizeList } from '@/utils/datos';
import { bolivianos, fecha, numero } from '@/utils/formato';
import { hoyIso } from '@/utils/fechas';
import { tienePermiso, usuarioGuardado } from '@/utils/permisos';

const POR_PAGINA = 15;
const COLUMNAS = [
  { clave: 'nro_cotizacion', titulo: 'Cotización', ancho: '150px' },
  { clave: 'cliente', titulo: 'Cliente' },
  { clave: 'fecha', titulo: 'Fecha', ancho: '140px' },
  { clave: 'total', titulo: 'Total', ancho: '130px', align: 'der' },
  { clave: 'estado', titulo: 'Estado', ancho: '140px' },
];
const FILTROS = [
  { valor: '', etiqueta: 'Todas' },
  { valor: 'Pendiente', etiqueta: 'Por aprobar' },
  { valor: 'Aprobada', etiqueta: 'Aprobadas' },
  { valor: 'Convertida', etiqueta: 'Convertidas' },
  { valor: 'Rechazada', etiqueta: 'Rechazadas' },
  { valor: 'Anulada', etiqueta: 'Anuladas' },
];
const TONO = { Pendiente: 'ambar', Aprobada: 'azul', Convertida: 'verde', Rechazada: 'naranja', Anulada: 'rojo' };

const router = useRouter();
const toast = useToast();
const puedeVender = tienePermiso(usuarioGuardado(), 'gestionar_ventas');
const hoy = hoyIso();

const cotizaciones = ref([]);
const total = ref(0);
const pagina = ref(1);
const cargando = ref(true);
const error = ref('');
const busqueda = ref('');
const filtro = ref('');

const resumen = ref({ por_aprobar: 0, por_vencer: 0, vencidas: 0, convertidas: 0, convertidas_mes: 0, dias_validez: 15 });
const cargandoResumen = ref(true);

const drawer = ref(false);
const detalle = ref(null);
const cargandoDetalle = ref(false);

const confirmar = ref(false);
const accion = ref('');
const objetivo = ref(null);
const trabajando = ref(false);
const errorAccion = ref('');
const motivo = ref('');
const intentoMotivo = ref(false);
const errorMotivo = computed(() => (!motivo.value.trim() ? 'Escribe el motivo del rechazo.' : motivo.value.trim().length > 500 ? 'Máximo 500 caracteres.' : ''));

const vencida = (c) => ['Pendiente', 'Aprobada'].includes(c.estado) && c.fecha_vencimiento && String(c.fecha_vencimiento).slice(0, 10) < hoy;

// Mismas transiciones que el backend: Pendiente → Aprobada/Rechazada; Aprobada → Convertida (una sola vez).
function accionesDe(c) {
  const lista = [];

  if (c.estado === 'Pendiente') {
    lista.push({ id: 'aprobar', etiqueta: 'Aprobar', icono: 'ti-thumb-up' });
    lista.push({ id: 'rechazar', etiqueta: 'Rechazar', icono: 'ti-circle-x' });
  }

  if (c.estado === 'Aprobada') lista.push({ id: 'convertir', etiqueta: 'Convertir en venta', icono: 'ti-receipt' });
  if (['Pendiente', 'Aprobada', 'Rechazada'].includes(c.estado)) lista.push({ id: 'anular', etiqueta: 'Anular', icono: 'ti-ban', peligro: true });

  return lista;
}

const textos = computed(() => {
  const n = objetivo.value?.nro_cotizacion || `COT-${objetivo.value?.id ?? ''}`;

  return {
    aprobar: { titulo: `¿Aprobar ${n}?`, mensaje: 'Queda lista para convertirse en venta. Aprobar no descuenta stock.', boton: 'Sí, aprobar' },
    rechazar: { titulo: `¿Rechazar ${n}?`, mensaje: 'La cotización no podrá aprobarse ni convertirse en venta.', boton: 'Sí, rechazar' },
    convertir: { titulo: `¿Convertir ${n} en venta?`, mensaje: 'Se registra la venta con fecha de hoy y se descuenta del stock. Una cotización se convierte una sola vez:', boton: 'Sí, convertir en venta' },
    anular: { titulo: `¿Anular ${n}?`, mensaje: 'La cotización queda anulada (no se borra) y ya no podrá continuar.', boton: 'Sí, anular' },
  }[accion.value] || { titulo: 'Confirmar', mensaje: '', boton: 'Sí, continuar' };
});

async function cargarResumen() {
  cargandoResumen.value = true;

  try {
    const { data } = await cotizacionService.resumen();

    resumen.value = { ...resumen.value, ...data };
  } catch {
    // El resumen es informativo: si falla, la lista sigue disponible.
  } finally {
    cargandoResumen.value = false;
  }
}

async function cargar() {
  cargando.value = true;
  error.value = '';

  try {
    const params = { page: pagina.value, per_page: POR_PAGINA };
    const texto = busqueda.value.trim();

    if (texto) params.busqueda = texto.slice(0, 80);
    if (filtro.value) params.estado = filtro.value;

    const { data } = await cotizacionService.listar(params);

    cotizaciones.value = normalizeList(data);
    total.value = Number(data?.total ?? data?.meta?.total ?? cotizaciones.value.length);
  } catch (e) {
    error.value = obtenerMensajeError(e, 'No se pudieron cargar las cotizaciones.');
    cotizaciones.value = [];
    total.value = 0;
  } finally {
    cargando.value = false;
  }
}

function cambiarPagina(p) {
  pagina.value = p;
  cargar();
}

let espera = null;

watch(busqueda, () => {
  clearTimeout(espera);
  espera = setTimeout(() => {
    pagina.value = 1;
    cargar();
  }, 350);
});

watch(filtro, () => {
  pagina.value = 1;
  cargar();
});

async function verDetalle(fila) {
  drawer.value = true;
  detalle.value = fila;
  cargandoDetalle.value = true;

  try {
    const { data } = await cotizacionService.obtener(fila.id);

    detalle.value = data;
  } catch (e) {
    toast.error(obtenerMensajeError(e, 'No se pudo cargar el detalle de la cotización.'));
    drawer.value = false;
  } finally {
    cargandoDetalle.value = false;
  }
}

function alAccion({ id, fila }) {
  accion.value = id;
  objetivo.value = fila;
  errorAccion.value = '';
  motivo.value = '';
  intentoMotivo.value = false;
  confirmar.value = true;
}

async function ejecutar() {
  if (!objetivo.value || trabajando.value) return;

  if (accion.value === 'rechazar') {
    intentoMotivo.value = true;

    if (errorMotivo.value) return;
  }

  trabajando.value = true;
  errorAccion.value = '';

  const id = objetivo.value.id;
  const n = objetivo.value.nro_cotizacion || `COT-${id}`;

  try {
    if (accion.value === 'aprobar') await cotizacionService.aprobar(id);
    if (accion.value === 'rechazar') await cotizacionService.rechazar(id, motivo.value.trim());
    if (accion.value === 'anular') await cotizacionService.anular(id);

    if (accion.value === 'convertir') {
      const { data } = await cotizacionService.convertirVenta(id);
      const idVenta = data?.convertida_factura_id ?? data?.factura?.id;

      toast.exito(`${n} se convirtió en venta.`, idVenta && puedeVender ? { texto: 'Ver comprobante', to: { name: 'ventas', query: { comprobante: idVenta } } } : null);
    } else {
      toast.exito({ aprobar: `${n} aprobada.`, rechazar: `${n} rechazada.`, anular: `${n} anulada.` }[accion.value]);
    }

    confirmar.value = false;

    if (drawer.value && detalle.value?.id === id) verDetalle({ id });

    await Promise.all([cargar(), cargarResumen()]);
  } catch (e) {
    errorAccion.value = obtenerMensajeError(e, 'No se pudo completar la acción.');
  } finally {
    trabajando.value = false;
  }
}

onMounted(() => Promise.all([cargar(), cargarResumen()]));
</script>

<style scoped>
.ct { display: grid; gap: 16px; }
.ct__kpis { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
.ct__sec { display: block; font-size: 12px; color: var(--t-4a6070); }
.ct__vencida { color: var(--t-b91c1c); font-weight: 700; }
.ct__nombre { display: block; overflow-wrap: anywhere; }
.ct__error { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0; padding: 10px 14px; border-radius: 14px; background: var(--f-fef2f2); color: var(--t-b91c1c); }
.ct__confirm { margin: 0 0 8px; }
.ct__lista { margin: 0 0 8px; padding-left: 18px; display: grid; gap: 4px; font-weight: 600; color: var(--t-111827); }
.ct__error-dialogo { margin: 10px 0 0; color: var(--t-b91c1c); font-size: 13px; }
@media (max-width: 900px) { .ct__kpis { grid-template-columns: minmax(0, 1fr); } }
</style>
