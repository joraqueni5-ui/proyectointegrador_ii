<template>
  <div class="pagina">
    <PageHeader
      titulo="Diagnósticos"
      :resumen="resumen"
      :migas="[{ texto: 'Inicio', to: '/dashboard' }, { texto: 'Diagnóstico' }, { texto: 'Diagnósticos' }]"
    >
      <div class="pagina-acciones">
        <BaseButton v-if="puedeExportarDataset" variante="secundario" icono="ti-database-export" :cargando="exportando" texto-cargando="Preparando ZIP…" title="ZIP con las fotos confirmadas o corregidas, para reentrenar la CNN" @click="exportarDataset">Exportar dataset validado</BaseButton>
        <BaseButton v-if="puedeValidar && conteos.Pendiente" variante="secundario" icono="ti-checks" @click="router.push({ name: 'validacion-diagnosticos' })">Validar pendientes ({{ conteos.Pendiente }})</BaseButton>
        <BaseButton v-if="puedeCrear" icono="ti-camera-plus" @click="router.push({ name: 'nuevo-diagnostico' })">Nuevo diagnóstico</BaseButton>
      </div>
    </PageHeader>

    <p v-if="errorPagina" class="aviso-error" role="alert">{{ errorPagina }}</p>

    <div class="rejilla-kpi">
      <KpiCard etiqueta="Por validar" :valor="numero(conteos.Pendiente, { decimales: 0 })" :contexto="conteos.con_duda ? `${conteos.con_duda} con duda` : 'ninguno con duda'" :alerta="conteos.Pendiente > 0" icono="ti-hourglass" />
      <KpiCard etiqueta="Confirmados" :valor="numero(conteos.Confirmado, { decimales: 0 })" :contexto="textoPorcentaje(conteos.Confirmado)" icono="ti-circle-check" />
      <KpiCard etiqueta="Corregidos" :valor="numero(conteos.Corregido, { decimales: 0 })" :contexto="textoPorcentaje(conteos.Corregido)" icono="ti-edit" />
      <KpiCard etiqueta="Rechazados" :valor="numero(conteos.Rechazado, { decimales: 0 })" :contexto="textoPorcentaje(conteos.Rechazado)" icono="ti-circle-x" />
    </div>

    <FilterBar v-model:busqueda="busqueda" v-model:activo="filtro" placeholder="Enfermedad, parcela, código o productor" :filtros="pildoras" />

    <DataTable
      :columnas="columnas"
      :filas="filas"
      :cargando="cargando"
      :pagina="pagina"
      :por-pagina="POR_PAGINA"
      :total="total"
      :acciones="accionesFila"
      vacio-icono="ti-microscope"
      :vacio-titulo="hayFiltro ? 'Ningún diagnóstico coincide' : 'Todavía no hay diagnósticos'"
      :vacio-texto="hayFiltro ? 'Prueba con otra palabra o elige otro filtro.' : 'Los diagnósticos aparecen cuando un técnico analiza una foto.'"
      @ver="abrirDetalle"
      @accion="alAccion"
      @cambiar-pagina="cambiarPagina"
    >
      <template #celda-foto="{ fila }">
        <span class="vd-foto">
          <img v-if="fila.ruta_fotografia && !fotosRotas.has(fila.id)" :src="urlArchivo(fila.ruta_fotografia)" alt="" loading="lazy" @error="fotosRotas.add(fila.id)" />
          <i v-else class="ti ti-photo-off" aria-hidden="true"></i>
        </span>
      </template>
      <template #celda-enfermedad="{ fila }">
        <strong class="vd-nombre" :style="{ color: colorEnfermedad(fila.enfermedad) }">{{ fila.enfermedad?.nombre_comun || 'Sin resultado' }}</strong>
        <span class="vd-sec">
          {{ fila.porcentaje_confianza !== null && fila.porcentaje_confianza !== undefined ? `${porcentaje(fila.porcentaje_confianza, 1)} de confianza` : '' }}
          <StatusBadge v-if="tieneDuda(fila)" tono="ambar" texto="Con duda" class="vd-duda" />
        </span>
      </template>
      <template #celda-parcela="{ fila }">
        <span class="vd-nombre">{{ fila.inspeccion?.parcela?.nombre_visible || fila.inspeccion?.parcela?.codigo_parcela || '—' }}</span>
        <span class="vd-sec">{{ [nombreCortoProductor(fila.inspeccion?.parcela?.productor), fila.inspeccion?.parcela?.productor?.comunidad?.nombre_comunidad].filter(Boolean).join(' · ') }}</span>
      </template>
      <template #celda-fecha="{ fila }">
        {{ momentoLocal(fila.created_at) }}
        <span class="vd-sec">{{ fila.inspeccion?.usuario ? `Foto de ${nombreTecnico(fila.inspeccion.usuario)}` : '' }}</span>
      </template>
      <template #celda-estado="{ fila }">
        <StatusBadge :estado="fila.estado_validacion" />
        <span v-if="fila.validado_por && typeof fila.validado_por === 'object'" class="vd-sec">por {{ nombreTecnico(fila.validado_por) }}</span>
      </template>
      <template #celda-severidad="{ fila }">{{ textoSeveridad(fila.nivel_severidad) || '—' }}</template>
    </DataTable>

    <DiagnosticoDetailDrawer
      v-model="detalleAbierto"
      :diagnostico="detalle"
      :cargando="cargandoDetalle"
      :puede-validar="puedeValidar"
      @validar="(d) => router.push({ name: 'validacion-diagnosticos', params: { id: d.id } })"
    />
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import KpiCard from '@/components/ui/KpiCard.vue';
import FilterBar from '@/components/ui/FilterBar.vue';
import DataTable from '@/components/ui/DataTable.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import DiagnosticoDetailDrawer from '@/components/diagnosticos/DiagnosticoDetailDrawer.vue';
import diagnosticoService from '@/services/modules/diagnosticoService';
import { descargarBlob, urlArchivo } from '@/services/api';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { numero, porcentaje } from '@/utils/formato';
import { hoyIso } from '@/utils/fechas';
import { colorEnfermedad, nombreTecnico, textoSeveridad, tieneDuda } from '@/utils/diagnostico';
import { momentoLocal } from '@/utils/diagnosticoTextos';
import { nombreCortoProductor } from '@/utils/opcionesSelect';
import { obtenerRolNombre, tienePermiso, usuarioGuardado } from '@/utils/permisos';

const route = useRoute();
const router = useRouter();
const toast = useToast();

const usuario = usuarioGuardado();
const puedeValidar = tienePermiso(usuario, 'validar_diagnosticos');
const puedeCrear = tienePermiso(usuario, 'crear_diagnosticos');
// Mismos roles que acepta el backend para exportar el dataset validado.
const puedeExportarDataset = ['Administrador', 'Agrónomo', 'Superadmin'].includes(obtenerRolNombre(usuario));

const POR_PAGINA = 15;
const FILTROS = { Pendiente: 'Pendientes', Confirmado: 'Confirmados', Corregido: 'Corregidos', Rechazado: 'Rechazados' };

const filas = ref([]);
const total = ref(0);
const pagina = ref(1);
const conteos = ref({ Pendiente: 0, Confirmado: 0, Corregido: 0, Rechazado: 0, con_duda: 0, total: 0 });
const cargando = ref(true);
const errorPagina = ref('');
const busqueda = ref(String(route.query.buscar || ''));
const filtro = ref(FILTROS[route.query.estado] || route.query.estado === 'con_duda' ? String(route.query.estado) : 'todos');
const fotosRotas = reactive(new Set());

const hayFiltro = computed(() => filtro.value !== 'todos' || Boolean(busqueda.value.trim()));

const pildoras = computed(() => [
  { valor: 'todos', etiqueta: 'Todos', conteo: conteos.value.total },
  ...Object.entries(FILTROS).map(([valor, etiqueta]) => ({ valor, etiqueta, conteo: conteos.value[valor] })),
  { valor: 'con_duda', etiqueta: 'Con duda', conteo: conteos.value.con_duda },
]);

const resumen = computed(() => (cargando.value && !conteos.value.total ? '' : `${numero(conteos.value.total, { decimales: 0 })} diagnósticos · ${numero(conteos.value.Pendiente, { decimales: 0 })} por validar`));
const textoPorcentaje = (n) => (conteos.value.total ? `${porcentaje((n / conteos.value.total) * 100)} del total` : 'sin diagnósticos');

const columnas = [
  { clave: 'foto', titulo: 'Foto' },
  { clave: 'enfermedad', titulo: 'Resultado de la IA' },
  { clave: 'parcela', titulo: 'Parcela' },
  { clave: 'fecha', titulo: 'Fecha' },
  { clave: 'estado', titulo: 'Validación' },
  { clave: 'severidad', titulo: 'Severidad' },
];

// ---------- datos (paginados en el servidor)
let pedido = 0;

async function cargar() {
  const n = ++pedido;

  cargando.value = true;
  errorPagina.value = '';

  try {
    const { data } = await diagnosticoService.listar({
      page: pagina.value,
      per_page: POR_PAGINA,
      estado_validacion: FILTROS[filtro.value] ? filtro.value : undefined,
      con_duda: filtro.value === 'con_duda' ? 1 : undefined,
      buscar: busqueda.value.trim() || undefined,
    });

    if (n !== pedido) return;

    filas.value = data.data || [];
    total.value = data.total || 0;
    if (data.conteos) conteos.value = data.conteos;
  } catch (e) {
    if (n !== pedido) return;

    filas.value = [];
    errorPagina.value = obtenerMensajeError(e, 'No se pudieron cargar los diagnósticos. Revisa tu conexión e intenta de nuevo.');
  } finally {
    if (n === pedido) cargando.value = false;
  }
}

onMounted(cargar);

let espera = null;

watch(filtro, () => {
  pagina.value = 1;
  router.replace({ query: { ...route.query, estado: filtro.value === 'todos' ? undefined : filtro.value } });
  cargar();
});

watch(busqueda, () => {
  clearTimeout(espera);
  espera = setTimeout(() => {
    pagina.value = 1;
    cargar();
  }, 350);
});

function cambiarPagina(p) {
  pagina.value = p;
  cargar();
}

// ---------- detalle
const detalleAbierto = ref(false);
const detalle = ref(null);
const cargandoDetalle = ref(false);

async function abrirDetalle(d) {
  detalle.value = d;
  detalleAbierto.value = true;
  cargandoDetalle.value = true;

  try {
    detalle.value = (await diagnosticoService.obtener(d.id)).data;
  } catch (e) {
    toast.error(obtenerMensajeError(e, 'No se pudo cargar el detalle del diagnóstico.'));
  } finally {
    cargandoDetalle.value = false;
  }
}

const accionesFila = (d) => (puedeValidar && d.estado_validacion === 'Pendiente' ? [{ id: 'validar', etiqueta: 'Validar', icono: 'ti-checks' }] : []);

function alAccion({ id, fila }) {
  if (id === 'validar') router.push({ name: 'validacion-diagnosticos', params: { id: fila.id } });
}

// ---------- exportar dataset
const exportando = ref(false);

async function exportarDataset() {
  if (exportando.value) return;

  exportando.value = true;

  try {
    const respuesta = await diagnosticoService.exportarDataset();
    const fotos = respuesta.headers?.['x-total-fotos'];

    descargarBlob(respuesta.data, `dataset_validado_${hoyIso()}.zip`, 'application/zip');
    toast.exito(fotos ? `Dataset exportado: ${fotos} fotos con su metadata.csv (ver LEEME.txt en el ZIP)` : 'Dataset exportado (ver LEEME.txt en el ZIP)');
  } catch (e) {
    toast.error(obtenerMensajeError(e, 'No se pudo exportar el dataset validado.'));
  } finally {
    exportando.value = false;
  }
}
</script>

<style scoped>
.vd-foto {
  display: grid;
  place-items: center;
  width: 56px;
  height: 56px;
  border-radius: 12px;
  background: var(--f-eef2f6);
  overflow: hidden;
  color: var(--t-8ba3b5);
  font-size: 20px;
}

.vd-foto img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.vd-nombre {
  display: block;
  font-weight: 700;
}

.vd-sec {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin-top: 2px;
  font-size: 12px;
  color: var(--t-4a6070);
}

.vd-duda {
  font-size: 11px;
  padding: 2px 8px;
}
</style>
