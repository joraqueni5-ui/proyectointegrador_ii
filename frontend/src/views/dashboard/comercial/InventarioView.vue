<template>
  <div class="pagina inv">
    <PageHeader titulo="Inventario" :migas="[{ texto: 'Comercial' }, { texto: 'Inventario' }]" :resumen="resumenTexto">
      <BaseButton v-if="puedeMover" icono="ti-plus" @click="irAMovimiento({})">Registrar movimiento</BaseButton>
    </PageHeader>

    <InventarioPestanas />

    <p v-if="error" class="inv__error" role="alert">
      <i class="ti ti-alert-circle" aria-hidden="true"></i>{{ error }}
      <BaseButton variante="fantasma" icono="ti-refresh" @click="cargar">Reintentar</BaseButton>
    </p>

    <section class="inv__kpis" aria-label="Indicadores de stock">
      <KpiCard
        etiqueta="Stock bajo el mínimo"
        :valor="cargando ? '…' : kpis.bajo_minimo.total"
        :contexto="kpis.bajo_minimo.total ? listaCorta(kpis.bajo_minimo.productos, kpis.bajo_minimo.total) : 'Todo el stock está sobre el mínimo'"
        :alerta="kpis.bajo_minimo.total > 0"
        icono="ti-trending-down"
      />
      <KpiCard
        :etiqueta="`Vencen en ${diasPorVencer} días`"
        :valor="cargando ? '…' : kpis.por_vencer.total"
        :contexto="contextoVencimiento"
        :alerta="kpis.vencidos.total > 0"
        icono="ti-calendar-time"
      />
      <KpiCard
        etiqueta="Recomendados por alertas activas"
        :valor="cargando ? '…' : kpis.recomendados.total"
        :contexto="kpis.recomendados.total ? listaCorta(kpis.recomendados.productos.map((p) => p.nombre_producto), kpis.recomendados.total) : 'Ninguna alerta abierta tiene productos recomendados'"
        icono="ti-first-aid-kit"
      />
    </section>

    <FilterBar v-model:busqueda="busqueda" v-model:activo="filtro" placeholder="Buscar producto, código o almacén…" :filtros="filtros" />

    <DataTable
      :columnas="COLUMNAS"
      :filas="pagina"
      :cargando="cargando"
      :pagina="numPagina"
      :por-pagina="POR_PAGINA"
      :total="filtradas.length"
      :mostrar-ver="false"
      :acciones="acciones"
      vacio-titulo="No hay stock con estos filtros"
      vacio-texto="Cambia la búsqueda o el filtro."
      vacio-icono="ti-packages"
      @accion="alAccion"
      @cambiar-pagina="(p) => (numPagina = p)"
    >
      <template #celda-producto="{ fila }">
        <strong class="inv__nombre">{{ fila.producto?.nombre_producto }}</strong>
        <span class="inv__sec">{{ [CATEGORIAS[fila.producto?.categoria] || fila.producto?.categoria, fila.producto?.unidad_medida].filter(Boolean).join(' · ') }}</span>
      </template>
      <template #celda-almacen="{ fila }">{{ fila.almacen?.nombre_almacen || '—' }}</template>
      <template #celda-stock="{ fila }">
        <div class="inv__stock" :class="{ 'inv__stock--bajo': bajo(fila) }">
          <span class="inv__cant">{{ numero(fila.stock_actual, { decimales: 3 }) }} <small>{{ fila.producto?.unidad_medida }}</small></span>
          <span class="inv__barra" :title="`Mínimo: ${numero(fila.stock_minimo, { decimales: 3 })}`"><i :style="{ width: `${anchoBarra(fila)}%` }"></i><b :style="{ left: `${posMinimo(fila)}%` }"></b></span>
          <small>mín. {{ numero(fila.stock_minimo, { decimales: 3 }) }}</small>
        </div>
      </template>
      <template #celda-vencimiento="{ fila }">
        <span v-if="fila.fecha_vencimiento" :class="`inv__vence inv__vence--${fila.vencimiento || 'ok'}`">
          {{ fecha(fila.fecha_vencimiento) }}
          <small v-if="fila.vencimiento === 'vencido'">Vencido</small>
          <small v-else-if="fila.vencimiento === 'por_vencer'">{{ fechaRelativa(fila.fecha_vencimiento) }}</small>
        </span>
        <span v-else class="inv__sec">Sin dato</span>
      </template>
      <template #celda-precio="{ fila }">{{ bolivianos(fila.producto?.precio_unitario) }}</template>
      <template #celda-accion="{ fila }">
        <BaseButton v-if="puedeMover && bajo(fila)" variante="secundario" icono="ti-truck-delivery" @click="irAMovimiento({ clase: 'Entrada', id_producto: fila.producto?.id, id_almacen: fila.almacen?.id })">
          Reponer
        </BaseButton>
      </template>
    </DataTable>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import KpiCard from '@/components/ui/KpiCard.vue';
import FilterBar from '@/components/ui/FilterBar.vue';
import DataTable from '@/components/ui/DataTable.vue';
import InventarioPestanas from '@/components/inventario/InventarioPestanas.vue';
import inventarioService from '@/services/modules/inventarioService';
import { obtenerMensajeError } from '@/services/errorService';
import { tienePermiso, usuarioGuardado } from '@/utils/permisos';
import { bolivianos, fecha, fechaRelativa, numero } from '@/utils/formato';

const POR_PAGINA = 15;
const CATEGORIAS = { Semilla: 'Semilla', Bioinsumo: 'Bioinsumo', Agroquimico: 'Agroquímico', Fertilizante: 'Fertilizante', Equipo: 'Equipo', Otro: 'Otro' };
const COLUMNAS = [
  { clave: 'producto', titulo: 'Producto' },
  { clave: 'almacen', titulo: 'Almacén', ancho: '190px' },
  { clave: 'stock', titulo: 'Stock', ancho: '220px' },
  { clave: 'vencimiento', titulo: 'Vencimiento', ancho: '140px' },
  { clave: 'precio', titulo: 'Precio', ancho: '110px', align: 'der' },
  { clave: 'accion', titulo: '', ancho: '130px', align: 'der' },
];

const router = useRouter();
const usuario = usuarioGuardado();
const puedeMover = tienePermiso(usuario, 'gestionar_movimientos') && tienePermiso(usuario, 'gestionar_inventario');

const datos = ref({ filas: [], kpis: null, dias_por_vencer: 60 });
const cargando = ref(true);
const error = ref('');
const busqueda = ref('');
const filtro = ref('');
const numPagina = ref(1);

const kpis = computed(
  () => datos.value.kpis || { bajo_minimo: { total: 0, productos: [] }, por_vencer: { total: 0 }, vencidos: { total: 0 }, recomendados: { total: 0, productos: [] } },
);
const diasPorVencer = computed(() => datos.value.dias_por_vencer || 60);

const bajo = (f) => ['sin_stock', 'bajo_minimo'].includes(f.estado);

const filtros = computed(() => {
  const filas = datos.value.filas;

  return [
    { valor: '', etiqueta: 'Todo', conteo: filas.length },
    { valor: 'bajo', etiqueta: 'Bajo el mínimo', conteo: filas.filter(bajo).length },
    { valor: 'por_vencer', etiqueta: 'Por vencer', conteo: filas.filter((f) => f.vencimiento === 'por_vencer').length },
    { valor: 'vencido', etiqueta: 'Vencidos', conteo: filas.filter((f) => f.vencimiento === 'vencido').length },
  ].filter((f) => f.valor === '' || f.conteo);
});

const sinAcentos = (t) => String(t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

const filtradas = computed(() => {
  const q = sinAcentos(busqueda.value.trim());

  return datos.value.filas.filter((f) => {
    if (filtro.value === 'bajo' && !bajo(f)) return false;
    if (['por_vencer', 'vencido'].includes(filtro.value) && f.vencimiento !== filtro.value) return false;

    return !q || sinAcentos(`${f.producto?.nombre_producto} ${f.producto?.codigo_producto} ${f.almacen?.nombre_almacen}`).includes(q);
  });
});

const pagina = computed(() => filtradas.value.slice((numPagina.value - 1) * POR_PAGINA, numPagina.value * POR_PAGINA));

watch([busqueda, filtro], () => (numPagina.value = 1));

const resumenTexto = computed(() => {
  if (cargando.value) return 'Cargando stock…';

  const filas = datos.value.filas;
  const almacenes = new Set(filas.map((f) => f.almacen?.id).filter(Boolean)).size;
  const productos = new Set(filas.map((f) => f.producto?.id)).size;

  return `${productos} ${productos === 1 ? 'producto' : 'productos'} en ${almacenes} ${almacenes === 1 ? 'almacén' : 'almacenes'}`;
});

const contextoVencimiento = computed(() => {
  const v = kpis.value.vencidos.total;
  const conFecha = datos.value.filas.filter((f) => f.fecha_vencimiento).length;

  if (v) return `${v} ${v === 1 ? 'lote ya vencido' : 'lotes ya vencidos'}`;

  return conFecha ? 'Según la fecha registrada en las entradas' : 'Aún no hay fechas de vencimiento registradas';
});

function listaCorta(nombres, total) {
  const primeros = nombres.slice(0, 2).join(', ');

  return total > 2 ? `${primeros} y ${total - 2} más` : primeros;
}

function anchoBarra(f) {
  const tope = Math.max(Number(f.stock_minimo) * 2, Number(f.stock_actual), 1);

  return Math.min(100, Math.round((Number(f.stock_actual) / tope) * 100));
}

function posMinimo(f) {
  const tope = Math.max(Number(f.stock_minimo) * 2, Number(f.stock_actual), 1);

  return Math.min(100, Math.round((Number(f.stock_minimo) / tope) * 100));
}

function acciones(f) {
  if (!puedeMover || !f.vencimiento) return [];

  return [{ id: 'vencido', etiqueta: 'Retirar lo vencido', icono: 'ti-calendar-x' }];
}

function alAccion({ id, fila }) {
  if (id === 'vencido') irAMovimiento({ clase: 'Ajuste', razonAjuste: 'vencimiento', id_producto: fila.producto?.id, id_almacen: fila.almacen?.id });
}

function irAMovimiento(inicial) {
  const query = { nuevo: 1 };

  if (inicial.clase) query.clase = inicial.clase;
  if (inicial.id_producto) query.producto = inicial.id_producto;
  if (inicial.id_almacen) query.almacen = inicial.id_almacen;
  if (inicial.razonAjuste) query.razon = inicial.razonAjuste;

  router.push({ name: 'inventario-movimientos', query });
}

async function cargar() {
  cargando.value = true;
  error.value = '';

  try {
    const { data } = await inventarioService.resumen();

    datos.value = { filas: data?.filas ?? [], kpis: data?.kpis ?? null, dias_por_vencer: data?.dias_por_vencer ?? 60 };
  } catch (e) {
    error.value = obtenerMensajeError(e, 'No se pudo cargar el stock.');
  } finally {
    cargando.value = false;
  }
}

onMounted(cargar);
</script>

<style scoped>
.inv { display: grid; gap: 16px; }
.inv__error { display: flex; align-items: center; gap: 8px; margin: 0; padding: 12px 14px; border-radius: 14px; background: var(--f-fef2f2); color: var(--t-b91c1c); font-weight: 600; }
.inv__kpis { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
.inv__nombre { display: block; font-weight: 800; color: var(--t-111827); }
.inv__sec { display: block; font-size: 12px; color: var(--t-4a6070); }
.inv__stock { display: grid; gap: 4px; min-width: 150px; }
.inv__cant { font-weight: 800; color: var(--t-111827); }
.inv__cant small { font-weight: 600; color: var(--t-4a6070); }
.inv__stock > small { font-size: 11px; color: var(--t-4a6070); }
.inv__barra { position: relative; display: block; height: 8px; border-radius: 99px; background: var(--f-eef3f0); }
.inv__barra i { display: block; height: 100%; border-radius: 99px; background: var(--f-2f8a5f); }
.inv__barra b { position: absolute; top: -3px; width: 2px; height: 14px; background: var(--f-111827); border-radius: 1px; }
.inv__stock--bajo .inv__barra i { background: var(--f-f07a2a); }
.inv__stock--bajo .inv__cant { color: var(--t-9a3412); }
.inv__vence { display: grid; gap: 2px; }
.inv__vence small { font-size: 11px; font-weight: 700; }
.inv__vence--por_vencer { color: var(--t-92400e); }
.inv__vence--vencido { color: var(--t-b91c1c); font-weight: 700; }
@media (max-width: 900px) { .inv__kpis { grid-template-columns: minmax(0, 1fr); } }
</style>
