<template>
  <section class="inventario-page movimientos-page fade-in">
    <PageHeader titulo="Movimientos de inventario" :migas="[{ texto: 'Comercial' }, { texto: 'Inventario', to: { name: 'inventario' } }, { texto: 'Movimientos' }]" resumen="Entradas, salidas y ajustes por almacén. Cada movimiento actualiza el stock real.">
      <BaseButton v-if="puedeGestionar" icono="ti-plus" @click="openModal('Entrada')">Registrar movimiento</BaseButton>
    </PageHeader>

    <InventarioPestanas />

    <!-- ERROR GENERAL -->
    <div v-if="pageError" class="inventario-error movimientos-page-error">
      {{ pageError }}
    </div>

    <!-- KPIS -->
    <MovimientosKpis
      v-if="!loading"
      :total-movimientos="totalMovimientos"
      :total-entradas="totalEntradas"
      :total-salidas="totalSalidas"
      :movimientos-mes="movimientosMes"
    />

    <!-- PANEL PRINCIPAL -->
    <div class="inventario-panel movimientos-panel">
      <MovimientosFiltros
        v-model:id-producto="filtros.id_producto"
        v-model:id-almacen="filtros.id_almacen"
        v-model:tipo="filtros.tipo"
        :productos="productos"
        :almacenes="almacenes"
        @buscar="buscarMovimientos"
        @limpiar="limpiarFiltros"
      />

      <div v-if="loading" class="inventario-loading movimientos-loading">
        <div class="movimientos-spinner"></div>
        <span>Cargando movimientos...</span>
      </div>

      <template v-else>
        <MovimientosTabla
          :movimientos="movimientos"
          @view="openDetalle"
        />

        <MovimientosPaginacion
          :pagination="pagination"
          @change-page="cambiarPagina"
        />
      </template>
    </div>

    <!-- REGISTRAR MOVIMIENTO (panel lateral) -->
    <MovimientoFormDrawer
      v-model="showFormModal"
      :productos="productos"
      :almacenes="almacenes"
      :inicial="inicialForm"
      @guardado="alGuardar"
    />

    <!-- MODAL DETALLE -->
    <MovimientoViewModal
      v-if="showDetalleModal"
      :movimiento="selectedMovimiento"
      @close="closeDetalleModal"
    />
  </section>
</template>

<script setup>
import { partesLaPaz } from '@/utils/fechas';
import { ref, computed, onMounted, provide } from 'vue';
import { CATALOGOS_CARGANDO } from '@/utils/catalogos';

import '@/styles/inventario.css';

import movimientoService from '@/services/modules/movimientoService';
import productoService from '@/services/modules/productoService';
import almacenService from '@/services/modules/almacenService';
import { obtenerMensajeError } from '@/services/errorService';
import { tienePermiso, usuarioGuardado } from '@/utils/permisos';

import MovimientosKpis from '@/components/movimientos/MovimientosKpis.vue';
import MovimientosFiltros from '@/components/movimientos/MovimientosFiltros.vue';
import MovimientosTabla from '@/components/movimientos/MovimientosTabla.vue';
import MovimientoFormDrawer from '@/components/movimientos/MovimientoFormDrawer.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import InventarioPestanas, { invalidarConteoAlertasStock } from '@/components/inventario/InventarioPestanas.vue';
import { useToast } from '@/composables/useToast';
import { useRoute, useRouter } from 'vue-router';
import MovimientoViewModal from '@/components/movimientos/MovimientoViewModal.vue';
import MovimientosPaginacion from '@/components/movimientos/MovimientosPaginacion.vue';

const movimientos = ref([]);
const productos = ref([]);
const almacenes = ref([]);

const loading = ref(true);
provide(CATALOGOS_CARGANDO, loading);

const pageError = ref('');

const pagination = ref(null);
const paginaActual = ref(1);

const showFormModal = ref(false);
const showDetalleModal = ref(false);

const selectedMovimiento = ref(null);
const inicialForm = ref({});
const route = useRoute();
const router = useRouter();
const toast = useToast();

const filtros = ref({
  id_producto: '',
  id_almacen: '',
  tipo: '',
});

// Mismo permiso que exige el backend para modificar.
const puedeGestionar = tienePermiso(usuarioGuardado(), 'gestionar_inventario');

const totalMovimientos = computed(() => {
  return pagination.value?.total ?? movimientos.value.length;
});

const totalEntradas = computed(() => {
  return movimientos.value.filter((mov) => mov.tipo === 'Entrada').length;
});

const totalSalidas = computed(() => {
  return movimientos.value.filter((mov) => mov.tipo === 'Salida').length;
});

const movimientosMes = computed(() => {
  const ahora = partesLaPaz();
  const mes = ahora.mes - 1;
  const anio = ahora.anio;

  return movimientos.value.filter((mov) => {
    if (!mov.fecha_movimiento) {
      return false;
    }

    const fecha = new Date(mov.fecha_movimiento);

    return fecha.getMonth() === mes && fecha.getFullYear() === anio;
  }).length;
});

onMounted(async () => {
  await cargarTodo();
  abrirDesdeConsulta();
});

async function cargarTodo() {
  loading.value = true;
  pageError.value = '';

  try {
    await Promise.all([
      fetchMovimientos(),
      fetchProductos(),
      fetchAlmacenes(),
    ]);
  } catch (err) {
    console.error(err);
    pageError.value = obtenerMensajeError(err, 'No se pudo cargar la información de movimientos.');
  } finally {
    loading.value = false;
  }
}

async function fetchMovimientos() {
  const params = {
    page: paginaActual.value,
    per_page: 15,
  };

  if (filtros.value.id_producto) {
    params.id_producto = filtros.value.id_producto;
  }

  if (filtros.value.id_almacen) {
    params.id_almacen = filtros.value.id_almacen;
  }

  if (filtros.value.tipo) {
    params.tipo = filtros.value.tipo;
  }

  const { data } = await movimientoService.listar(params);

  movimientos.value = Array.isArray(data)
    ? data
    : data.data ?? [];

  pagination.value = data.current_page
    ? {
        current_page: data.current_page,
        last_page: data.last_page,
        total: data.total,
      }
    : null;
}

async function fetchProductos() {
  const { data } = await productoService.listar({
    todos: true,
  });

  productos.value = Array.isArray(data)
    ? data
    : data.data ?? [];
}

async function fetchAlmacenes() {
  const { data } = await almacenService.listar({
    todos: true,
  });

  almacenes.value = Array.isArray(data)
    ? data
    : data.data ?? [];
}

function buscarMovimientos() {
  paginaActual.value = 1;
  loading.value = true;
  pageError.value = '';

  fetchMovimientos()
    .catch((err) => {
      console.error(err);
      pageError.value = obtenerMensajeError(err, 'No se pudieron filtrar los movimientos.');
    })
    .finally(() => {
      loading.value = false;
    });
}

function cambiarPagina(pagina) {
  paginaActual.value = pagina;
  loading.value = true;
  pageError.value = '';

  fetchMovimientos()
    .catch((err) => {
      console.error(err);
      pageError.value = obtenerMensajeError(err, 'No se pudo cambiar de página.');
    })
    .finally(() => {
      loading.value = false;
    });
}

function limpiarFiltros() {
  filtros.value = {
    id_producto: '',
    id_almacen: '',
    tipo: '',
  };

  paginaActual.value = 1;
  buscarMovimientos();
}

function openModal(tipo = 'Entrada', extra = {}) {
  inicialForm.value = { clase: tipo, ...extra };
  pageError.value = '';
  showFormModal.value = true;
}

async function alGuardar() {
  toast.exito('Movimiento registrado.');
  invalidarConteoAlertasStock();
  await Promise.all([fetchMovimientos(), fetchProductos(), fetchAlmacenes()]);
}

// Desde «Stock» («Reponer» o «Retirar lo vencido») el formulario llega ya completado.
function abrirDesdeConsulta() {
  const q = route.query;

  if (!q.nuevo || !puedeGestionar) return;

  const extra = {};

  if (q.producto) extra.id_producto = Number(q.producto);
  if (q.almacen) extra.id_almacen = Number(q.almacen);
  if (q.razon === 'vencimiento') extra.razonAjuste = 'vencimiento';

  openModal(['Entrada', 'Salida', 'Ajuste'].includes(q.clase) ? q.clase : 'Entrada', extra);
  router.replace({ query: {} });
}

function openDetalle(movimiento) {
  selectedMovimiento.value = movimiento;
  showDetalleModal.value = true;
}

function closeDetalleModal() {
  showDetalleModal.value = false;
  selectedMovimiento.value = null;
}
</script>