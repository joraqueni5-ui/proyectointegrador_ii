<template>
  <div class="pagina as">
    <PageHeader titulo="Alertas de stock" :migas="[{ texto: 'Comercial' }, { texto: 'Inventario', to: { name: 'inventario' } }, { texto: 'Alertas de stock' }]" :resumen="resumen" />

    <InventarioPestanas />

    <p v-if="error" class="as__error" role="alert">
      <i class="ti ti-alert-circle" aria-hidden="true"></i>{{ error }}
      <BaseButton variante="fantasma" icono="ti-refresh" @click="cargar">Reintentar</BaseButton>
    </p>

    <FilterBar v-model:busqueda="busqueda" v-model:activo="filtro" placeholder="Buscar producto, código o almacén…" :filtros="filtros" />

    <DataTable
      :columnas="COLUMNAS"
      :filas="pagina"
      :cargando="cargando"
      :pagina="numPagina"
      :por-pagina="POR_PAGINA"
      :total="filtradas.length"
      :mostrar-ver="false"
      clave-fila="id"
      vacio-titulo="Sin alertas de stock"
      vacio-texto="Todo el stock está sobre el mínimo y sin lotes por vencer."
      vacio-icono="ti-circle-check"
      @cambiar-pagina="(p) => (numPagina = p)"
    >
      <template #celda-producto="{ fila }">
        <strong class="as__nombre">{{ fila.producto?.nombre_producto }}</strong>
        <span class="as__sec">{{ [fila.producto?.codigo_producto, fila.producto?.unidad_medida].filter(Boolean).join(' · ') }}</span>
      </template>
      <template #celda-almacen="{ fila }">{{ fila.almacen?.nombre_almacen || 'Sin almacén' }}</template>
      <template #celda-situacion="{ fila }">
        <span class="as__chips">
          <StatusBadge v-for="m in motivos(fila)" :key="m.texto" :tono="m.tono" :texto="m.texto" />
        </span>
      </template>
      <template #celda-stock="{ fila }">
        <span :class="{ 'as__bajo': ['sin_stock', 'bajo_minimo'].includes(fila.estado) }">{{ numero(fila.stock_actual, { decimales: 3 }) }}</span>
        <span class="as__sec">mín. {{ numero(fila.stock_minimo, { decimales: 3 }) }}</span>
      </template>
      <template #celda-vencimiento="{ fila }">
        <template v-if="fila.fecha_vencimiento">{{ fecha(fila.fecha_vencimiento) }}</template>
        <span v-else class="as__sec">Sin dato</span>
      </template>
      <template #celda-accion="{ fila }">
        <span class="as__acciones">
          <BaseButton v-if="puedeMover && fila.vencimiento" variante="secundario" icono="ti-calendar-x" @click="ir(fila, 'vencimiento')">Retirar lo vencido</BaseButton>
          <BaseButton v-if="puedeMover && fila.estado !== 'normal'" variante="secundario" icono="ti-truck-delivery" @click="ir(fila, 'reponer')">Reponer</BaseButton>
        </span>
      </template>
    </DataTable>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FilterBar from '@/components/ui/FilterBar.vue';
import DataTable from '@/components/ui/DataTable.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import InventarioPestanas from '@/components/inventario/InventarioPestanas.vue';
import inventarioService from '@/services/modules/inventarioService';
import { obtenerMensajeError } from '@/services/errorService';
import { tienePermiso, usuarioGuardado } from '@/utils/permisos';
import { fecha, numero } from '@/utils/formato';

// Alertas de stock (B8): sin stock, bajo el mínimo, cerca del mínimo, por vencer (60 días) y vencidos.
const POR_PAGINA = 15;
const COLUMNAS = [
  { clave: 'producto', titulo: 'Producto' },
  { clave: 'almacen', titulo: 'Almacén', ancho: '180px' },
  { clave: 'situacion', titulo: 'Situación', ancho: '200px' },
  { clave: 'stock', titulo: 'Stock', ancho: '120px', align: 'der' },
  { clave: 'vencimiento', titulo: 'Vencimiento', ancho: '130px' },
  { clave: 'accion', titulo: '', ancho: '260px', align: 'der' },
];
const ESTADOS = {
  sin_stock: { texto: 'Sin stock', tono: 'rojo' },
  bajo_minimo: { texto: 'Bajo el mínimo', tono: 'naranja' },
  alerta: { texto: 'Cerca del mínimo', tono: 'ambar' },
};
const VENCE = { vencido: { texto: 'Vencido', tono: 'rojo' }, por_vencer: { texto: 'Por vencer', tono: 'ambar' } };

const router = useRouter();
const usuario = usuarioGuardado();
const puedeMover = tienePermiso(usuario, 'gestionar_movimientos') && tienePermiso(usuario, 'gestionar_inventario');

const alertas = ref([]);
const cargando = ref(true);
const error = ref('');
const busqueda = ref('');
const filtro = ref('');
const numPagina = ref(1);

const motivos = (f) => [ESTADOS[f.estado], VENCE[f.vencimiento]].filter(Boolean);
const coincide = (f, clave) => f.estado === clave || f.vencimiento === clave;

const filtros = computed(() =>
  [
    { valor: '', etiqueta: 'Todas', conteo: alertas.value.length },
    ...['sin_stock', 'bajo_minimo', 'alerta', 'por_vencer', 'vencido'].map((c) => ({
      valor: c,
      etiqueta: (ESTADOS[c] || VENCE[c]).texto,
      conteo: alertas.value.filter((f) => coincide(f, c)).length,
    })),
  ].filter((f) => f.valor === '' || f.conteo),
);

const sinAcentos = (t) => String(t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

const filtradas = computed(() => {
  const q = sinAcentos(busqueda.value.trim());

  return alertas.value.filter(
    (f) => (!filtro.value || coincide(f, filtro.value)) && (!q || sinAcentos(`${f.producto?.nombre_producto} ${f.producto?.codigo_producto} ${f.almacen?.nombre_almacen}`).includes(q)),
  );
});

const pagina = computed(() => filtradas.value.slice((numPagina.value - 1) * POR_PAGINA, numPagina.value * POR_PAGINA));

watch([busqueda, filtro], () => (numPagina.value = 1));

const resumen = computed(() => {
  if (cargando.value) return 'Cargando alertas…';

  const n = alertas.value.length;

  return n ? `${n} ${n === 1 ? 'producto requiere' : 'productos requieren'} atención` : 'Sin alertas de stock';
});

function ir(f, accion) {
  const query = { nuevo: 1, producto: f.producto?.id };

  if (f.almacen?.id) query.almacen = f.almacen.id;

  if (accion === 'vencimiento') Object.assign(query, { clase: 'Ajuste', razon: 'vencimiento' });
  else query.clase = 'Entrada';

  router.push({ name: 'inventario-movimientos', query });
}

async function cargar() {
  cargando.value = true;
  error.value = '';

  try {
    const { data } = await inventarioService.alertas();

    alertas.value = Array.isArray(data) ? data : [];
  } catch (e) {
    error.value = obtenerMensajeError(e, 'No se pudieron cargar las alertas de stock.');
    alertas.value = [];
  } finally {
    cargando.value = false;
  }
}

onMounted(cargar);
</script>

<style scoped>
.as { display: grid; gap: 16px; }
.as__error { display: flex; align-items: center; gap: 8px; margin: 0; padding: 12px 14px; border-radius: 14px; background: var(--f-fef2f2); color: var(--t-b91c1c); font-weight: 600; }
.as__nombre { display: block; font-weight: 800; color: var(--t-111827); }
.as__sec { display: block; font-size: 12px; color: var(--t-4a6070); }
.as__bajo { font-weight: 800; color: var(--t-9a3412); }
.as__chips { display: flex; flex-wrap: wrap; gap: 4px; }
.as__acciones { display: inline-flex; flex-wrap: wrap; gap: 6px; justify-content: flex-end; }
</style>
