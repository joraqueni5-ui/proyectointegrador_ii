<template>
  <div class="pagina alv">
    <PageHeader titulo="Alertas" :migas="[{ texto: 'Diagnóstico' }, { texto: 'Alertas' }]" :resumen="resumen">
      <div class="alv__vistas" role="tablist" aria-label="Vista de alertas">
        <button
          v-for="v in VISTAS"
          :key="v.id"
          type="button"
          role="tab"
          :aria-selected="vista === v.id"
          :class="{ 'is-activa': vista === v.id }"
          @click="cambiarVista(v.id)"
        >
          <i :class="['ti', v.icono]" aria-hidden="true"></i>{{ v.texto }}
        </button>
      </div>
    </PageHeader>

    <p v-if="error" class="alv__error" role="alert">
      <i class="ti ti-alert-circle" aria-hidden="true"></i>{{ error }}
      <BaseButton variante="fantasma" icono="ti-refresh" @click="cargar">Reintentar</BaseButton>
    </p>

    <!-- ============ TABLERO ============ -->
    <section v-if="vista === 'tablero'" class="alv__tablero" aria-label="Tablero de alertas">
      <div v-for="c in columnas" :key="c.clave" class="alv__col">
        <header class="alv__col-cab" :style="{ '--c': c.color }">
          <h2>{{ c.titulo }}</h2>
          <span class="alv__conteo">{{ cargandoTablero ? '…' : c.alertas.length }}</span>
        </header>

        <div class="alv__col-cuerpo">
          <template v-if="cargandoTablero">
            <div v-for="n in 2" :key="n" class="alv__esqueleto"></div>
          </template>
          <p v-else-if="!c.alertas.length" class="alv__vacio">{{ VACIOS[c.clave] }}</p>
          <AlertaTarjeta
            v-for="a in c.alertas"
            v-else
            :key="a.id"
            :alerta="a"
            :hoy="hoy"
            :puede-gestionar="puedeGestionar"
            @ver="verDetalle"
            @accion="abrirModal"
          />
        </div>
      </div>
    </section>

    <!-- ============ LISTA ============ -->
    <section v-else-if="vista === 'lista'" class="alv__lista">
      <FilterBar
        v-model:activo="filtroEstado"
        v-model:busqueda="busqueda"
        placeholder="Buscar por enfermedad, parcela o productor…"
        :filtros="filtrosEstado"
        :filtros-extra="(filtroNivel ? 1 : 0) + (soloAsignadas ? 1 : 0)"
      >
        <template #mas>
          <BaseSelect
            v-model="filtroNivel"
            etiqueta="Nivel de riesgo"
            variante="filtro"
            :opciones="OPCIONES_NIVEL"
            valor-vacio=""
            vacio="Todos los niveles"
          />
          <label class="alv__check"><input v-model="soloAsignadas" type="checkbox" /> Solo las asignadas a mí</label>
        </template>
      </FilterBar>

      <DataTable
        :columnas="COLUMNAS_LISTA"
        :filas="lista"
        :cargando="cargandoLista"
        :pagina="pagina"
        :por-pagina="15"
        :total="totalLista"
        vacio-titulo="No hay alertas con estos filtros"
        vacio-texto="Cambia el estado o el nivel de riesgo para ver más alertas."
        vacio-icono="ti-bell-off"
        :acciones="accionesFila"
        @ver="verDetalle"
        @accion="({ id, fila }) => abrirModal({ accion: id, alerta: fila })"
        @cambiar-pagina="cargarLista"
      >
        <template #celda-enfermedad="{ fila }">
          <strong class="alv__nombre">{{ nombreEnfermedad(fila) }}</strong>
          <span class="alv__sec">{{ lugarDe(fila) }}</span>
        </template>
        <template #celda-prioridad="{ fila }"><PriorityBadge :puntaje="fila.puntaje_prioridad" /></template>
        <template #celda-estado="{ fila }">
          <StatusBadge :estado="ETIQUETA_SEGUIMIENTO[fila.estado_seguimiento]" :texto="ETIQUETA_SEGUIMIENTO[fila.estado_seguimiento] || fila.estado_seguimiento" />
          <span v-if="!fila.leida" class="alv__nueva">Sin leer</span>
        </template>
        <template #celda-emision="{ fila }">{{ fecha(fila.fecha_emision) }}</template>
        <template #celda-revision="{ fila }">
          <span :class="{ 'alv__vence': avisoSeguimiento(fila, hoy) }">{{ fila.proxima_revision ? fecha(fechaLocal(fila.proxima_revision)) : '—' }}</span>
        </template>
      </DataTable>
    </section>

    <!-- ============ MAPA ============ -->
    <section v-else class="alv__mapa" aria-label="Mapa de alertas abiertas">
      <AlertasMapa :alertas="tablero" @ver="verDetalle" />
    </section>

    <!-- ============ DETALLE ============ -->
    <DetailDrawer
      v-model="detalleAbierto"
      :titulo="detalle ? nombreEnfermedad(detalle) : 'Alerta'"
      :subtitulo="detalle ? lugarDe(detalle) : ''"
      :ancho="620"
    >
      <template #estado>
        <PriorityBadge v-if="detalle" :puntaje="detalle.puntaje_prioridad" />
      </template>
      <div class="alv__detalle">
        <AlertaDetallePanel
          :alerta="detalle"
          :saving="guardando"
          :puede-gestionar="puedeGestionar"
          @close="detalleAbierto = false"
          @marcar-leida="marcarLeida"
          @atender="(a) => abrirModal({ accion: 'atender', alerta: a })"
          @planificar="(a) => abrirModal({ accion: 'planificar', alerta: a })"
          @iniciar-tratamiento="(a) => abrirModal({ accion: 'tratamiento', alerta: a })"
          @registrar-seguimiento="(a) => abrirModal({ accion: 'seguimiento', alerta: a })"
          @resolver="(a) => abrirModal({ accion: 'resolver', alerta: a })"
        />
      </div>
    </DetailDrawer>

    <!-- ============ MODALES (los mismos de siempre, con sus validaciones) ============ -->
    <AlertaAtenderModal v-if="modal?.accion === 'atender'" :alerta="modal.alerta" :saving="guardando" :error="errorModal" @close="cerrarModal" @save="guardarModal" />
    <AlertaPlanificarModal v-if="modal?.accion === 'planificar'" :alerta="modal.alerta" :saving="guardando" :error="errorModal" @close="cerrarModal" @save="guardarModal" />
    <AlertaTratamientoModal v-if="modal?.accion === 'tratamiento'" :alerta="modal.alerta" :saving="guardando" :error="errorModal" @close="cerrarModal" @save="guardarModal" />
    <AlertaSeguimientoModal v-if="modal?.accion === 'seguimiento'" :alerta="modal.alerta" :saving="guardando" :error="errorModal" @close="cerrarModal" @save="guardarModal" />
    <AlertaResolverModal v-if="modal?.accion === 'resolver'" :alerta="modal.alerta" :saving="guardando" :error="errorModal" @close="cerrarModal" @save="guardarModal" />
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import alertaService from '@/services/modules/alertaService';
import { obtenerMensajeError } from '@/services/errorService';
import { tienePermiso, usuarioGuardado } from '@/utils/permisos';
import { useToast } from '@/composables/useToast';
import { fecha } from '@/utils/formato';
import { hoyIso } from '@/utils/fechas';
import {
  COLUMNAS,
  ETIQUETA_SEGUIMIENTO,
  avisoSeguimiento,
  columnaDe,
  fechaLocal,
  lugarDe,
  nombreEnfermedad,
  siguientePaso,
} from '@/utils/alertaTablero';
import PageHeader from '@/components/ui/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import FilterBar from '@/components/ui/FilterBar.vue';
import DataTable from '@/components/ui/DataTable.vue';
import DetailDrawer from '@/components/ui/DetailDrawer.vue';
import PriorityBadge from '@/components/ui/PriorityBadge.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import AlertaTarjeta from '@/components/alertas/AlertaTarjeta.vue';
import AlertasMapa from '@/components/alertas/AlertasMapa.vue';
import AlertaDetallePanel from '@/components/alertas/AlertaDetallePanel.vue';
import AlertaAtenderModal from '@/components/alertas/AlertaAtenderModal.vue';
import AlertaPlanificarModal from '@/components/alertas/AlertaPlanificarModal.vue';
import AlertaTratamientoModal from '@/components/alertas/AlertaTratamientoModal.vue';
import AlertaSeguimientoModal from '@/components/alertas/AlertaSeguimientoModal.vue';
import AlertaResolverModal from '@/components/alertas/AlertaResolverModal.vue';
import '@/styles/alertas.css';

const VISTAS = [
  { id: 'tablero', texto: 'Tablero', icono: 'ti-layout-kanban' },
  { id: 'lista', texto: 'Lista', icono: 'ti-list' },
  { id: 'mapa', texto: 'Mapa', icono: 'ti-map-2' },
];

const VACIOS = {
  pendientes: 'No hay alertas pendientes.',
  planificadas: 'Ninguna alerta está planificada.',
  tratamiento: 'No hay tratamientos en curso.',
  resueltas: 'No se resolvieron alertas en los últimos 30 días.',
};

const COLUMNAS_LISTA = [
  { clave: 'enfermedad', titulo: 'Alerta' },
  { clave: 'prioridad', titulo: 'Prioridad', ancho: '130px' },
  { clave: 'estado', titulo: 'Estado', ancho: '170px' },
  { clave: 'emision', titulo: 'Emitida', ancho: '120px' },
  { clave: 'revision', titulo: 'Próxima revisión', ancho: '150px' },
];

const OPCIONES_NIVEL = ['Critico', 'Alto', 'Medio', 'Bajo'].map((n) => ({ valor: n, etiqueta: n === 'Critico' ? 'Crítico' : n }));

const ESTADOS_FILTRO = ['Nueva', 'En_revision', 'Planificada', 'En_tratamiento', 'En_seguimiento', 'Escalada', 'Reincidente', 'Resuelta', 'Descartada'];

const PASOS_SERVICIO = {
  atender: { llamar: (id, datos) => alertaService.iniciarRevision(id, datos), exito: 'La alerta pasó a revisión.', error: 'No se pudo iniciar la revisión.' },
  planificar: { llamar: (id, datos) => alertaService.planificar(id, datos), exito: 'Plan de manejo registrado.', error: 'No se pudo registrar el plan de manejo.' },
  tratamiento: { llamar: (id, datos) => alertaService.iniciarTratamiento(id, datos), exito: 'Tratamiento iniciado.', error: 'No se pudo iniciar el tratamiento.' },
  seguimiento: { llamar: (id, datos) => alertaService.registrarSeguimiento(id, datos), exito: 'Seguimiento registrado.', error: 'No se pudo registrar el seguimiento.' },
  resolver: { llamar: (id, datos) => alertaService.resolver(id, datos), exito: 'Alerta resuelta.', error: 'No se pudo resolver la alerta.' },
};

const route = useRoute();
const router = useRouter();
const toast = useToast();
const puedeGestionar = tienePermiso(usuarioGuardado(), 'gestionar_alertas');

const vista = ref(VISTAS.some((v) => v.id === route.query.vista) ? route.query.vista : 'tablero');
const error = ref('');
const hoy = ref(hoyIso());

// Tablero y mapa
const tablero = ref([]);
const cargandoTablero = ref(true);

// Lista
const lista = ref([]);
const cargandoLista = ref(false);
const pagina = ref(1);
const totalLista = ref(0);
const filtroEstado = ref('');
const filtroNivel = ref('');
const soloAsignadas = ref(false);
const busqueda = ref('');
let temporizador = null;
const conteos = ref({});
const noLeidas = ref(0);

// Detalle y modales
const detalle = ref(null);
const detalleAbierto = ref(false);
const modal = ref(null);
const errorModal = ref('');
const guardando = ref(false);

const columnas = computed(() =>
  COLUMNAS.map((c) => ({ ...c, alertas: tablero.value.filter((a) => columnaDe(a) === c.clave) })),
);

const resumen = computed(() => {
  if (cargandoTablero.value) return 'Cargando alertas…';

  const abiertas = tablero.value.filter((a) => columnaDe(a) !== 'resueltas').length;
  const partes = [`${abiertas} ${abiertas === 1 ? 'alerta abierta' : 'alertas abiertas'}`];

  if (noLeidas.value) partes.push(`${noLeidas.value} sin leer`);

  return partes.join(' · ');
});

const filtrosEstado = computed(() => [
  { valor: '', etiqueta: 'Todas', conteo: Object.values(conteos.value).reduce((s, n) => s + n, 0) || undefined },
  ...ESTADOS_FILTRO.filter((e) => conteos.value[e]).map((e) => ({ valor: e, etiqueta: ETIQUETA_SEGUIMIENTO[e], conteo: conteos.value[e] })),
]);

function accionesFila(fila) {
  const paso = siguientePaso(fila);

  return puedeGestionar && paso ? [{ id: paso.accion, etiqueta: paso.texto, icono: paso.icono }] : [];
}

function cambiarVista(id) {
  vista.value = id;
  router.replace({ query: { ...route.query, vista: id === 'tablero' ? undefined : id } });
}

async function cargarTablero() {
  cargandoTablero.value = true;

  try {
    const { data } = await alertaService.tablero();

    tablero.value = data?.data ?? [];
    hoy.value = data?.hoy || hoyIso();
  } catch (e) {
    error.value = obtenerMensajeError(e, 'No se pudieron cargar las alertas.');
  } finally {
    cargandoTablero.value = false;
  }
}

async function cargarLista(p = 1) {
  cargandoLista.value = true;

  try {
    const params = { page: p, per_page: 15 };

    if (filtroEstado.value) params.estado_seguimiento = filtroEstado.value;
    if (filtroNivel.value) params.nivel_riesgo = filtroNivel.value;
    if (soloAsignadas.value) params.solo_asignadas = 1;
    if (busqueda.value.trim()) params.buscar = busqueda.value.trim();

    const { data } = await alertaService.listar(params);

    lista.value = data?.data ?? [];
    pagina.value = data?.current_page ?? p;
    totalLista.value = data?.total ?? lista.value.length;
  } catch (e) {
    error.value = obtenerMensajeError(e, 'No se pudieron cargar las alertas.');
    lista.value = [];
  } finally {
    cargandoLista.value = false;
  }
}

async function cargarEstadisticas() {
  try {
    const { data } = await alertaService.estadisticas();

    conteos.value = data?.por_seguimiento ?? {};
    noLeidas.value = Number(data?.no_leidas ?? 0);
  } catch {
    // Los conteos son complementarios: si fallan, la lista sigue funcionando.
  }
}

async function cargar() {
  error.value = '';
  await Promise.all([cargarTablero(), cargarEstadisticas(), vista.value === 'lista' ? cargarLista(pagina.value) : null]);
}

watch([filtroEstado, filtroNivel, soloAsignadas], () => cargarLista(1));
watch(busqueda, () => {
  clearTimeout(temporizador);
  temporizador = setTimeout(() => cargarLista(1), 350);
});
watch(vista, (v) => {
  if (v === 'lista' && !lista.value.length) cargarLista(1);
});

async function verDetalle(alerta) {
  detalle.value = alerta;
  detalleAbierto.value = true;

  try {
    const { data } = await alertaService.obtener(alerta.id);

    detalle.value = data;

    if (!data?.leida) await marcarLeida(data);
  } catch (e) {
    toast.error(obtenerMensajeError(e, 'No se pudo abrir la alerta.'));
  }
}

async function marcarLeida(alerta) {
  if (!alerta?.id || alerta.leida) return;

  try {
    await alertaService.marcarLeida(alerta.id);

    if (detalle.value?.id === alerta.id) detalle.value = { ...detalle.value, leida: true };

    noLeidas.value = Math.max(0, noLeidas.value - 1);

    for (const lista_ of [tablero, lista]) {
      const i = lista_.value.findIndex((a) => a.id === alerta.id);

      if (i >= 0) lista_.value[i] = { ...lista_.value[i], leida: true };
    }
  } catch {
    // Marcar como leída es secundario: no interrumpe la consulta.
  }
}

function abrirModal({ accion, alerta }) {
  if (!puedeGestionar || !PASOS_SERVICIO[accion]) return;

  detalleAbierto.value = false;
  errorModal.value = '';
  modal.value = { accion, alerta };
}

function cerrarModal() {
  if (guardando.value) return;

  modal.value = null;
  errorModal.value = '';
}

async function guardarModal(datos) {
  const paso = PASOS_SERVICIO[modal.value?.accion];
  const id = modal.value?.alerta?.id;

  if (!paso || !id || guardando.value) return;

  guardando.value = true;
  errorModal.value = '';

  try {
    await paso.llamar(id, datos);
    guardando.value = false;
    modal.value = null;
    toast.exito(paso.exito);
    await cargar();
  } catch (e) {
    errorModal.value = obtenerMensajeError(e, paso.error);
  } finally {
    guardando.value = false;
  }
}

onMounted(cargar);
</script>

<style scoped>
.alv { display: grid; gap: 18px; }
.alv__vistas { display: inline-flex; padding: 4px; gap: 4px; background: var(--f-fff); border: 1px solid var(--b-dbe5df); border-radius: 14px; }
.alv__vistas button {
  display: inline-flex; align-items: center; gap: 6px; border: 0; background: transparent; padding: 8px 14px;
  border-radius: 10px; font: inherit; font-weight: 700; font-size: 13px; color: var(--t-4a6070); cursor: pointer;
}
.alv__vistas button.is-activa { background: var(--f-activo-1a5c3e); color: var(--t-activo-fff); }
.alv__vistas button:focus-visible { outline: 3px solid var(--b-a8e6c6); }
.alv__error { display: flex; align-items: center; gap: 8px; margin: 0; padding: 12px 14px; border-radius: 14px; background: var(--f-fef2f2); color: var(--t-b91c1c); font-weight: 600; }
.alv__tablero { display: grid; grid-template-columns: repeat(4, minmax(240px, 1fr)); gap: 14px; align-items: start; }
.alv__col { background: var(--f-f6f9f7); border: 1px solid var(--b-e3ebe6); border-radius: 20px; padding: 12px; min-width: 0; }
.alv__col-cab { display: flex; align-items: center; justify-content: space-between; padding: 2px 4px 10px; border-bottom: 3px solid var(--c); margin-bottom: 10px; }
.alv__col-cab h2 { margin: 0; font-size: 14px; font-weight: 800; color: var(--t-111827); }
.alv__conteo { min-width: 28px; text-align: center; padding: 2px 8px; border-radius: 99px; background: var(--f-fff); border: 1px solid var(--b-dbe5df); font-weight: 800; font-size: 13px; }
.alv__col-cuerpo { display: grid; gap: 10px; }
.alv__vacio { margin: 8px 4px; font-size: 13px; color: var(--t-4a6070); }
.alv__esqueleto { height: 150px; border-radius: 16px; background: linear-gradient(90deg, var(--f-eef3f0), var(--f-f8faf9), var(--f-eef3f0)); background-size: 200% 100%; animation: alv-brillo 1.2s infinite; }
@keyframes alv-brillo { to { background-position: -200% 0; } }
.alv__lista { display: grid; gap: 12px; }
.alv__check { display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; color: var(--t-111827); padding: 6px 2px; }
.alv__nombre { display: block; font-weight: 800; color: var(--t-111827); }
.alv__sec { display: block; font-size: 12px; color: var(--t-4a6070); }
.alv__nueva { display: inline-block; margin-left: 6px; font-size: 11px; font-weight: 800; color: var(--t-2563eb); }
.alv__vence { color: var(--t-b91c1c); font-weight: 700; }
.alv__detalle :deep(.alerta-detalle-close) { display: none; }
.alv__detalle :deep(.alerta-detalle-panel) { position: static; max-height: none; }
@media (max-width: 1200px) {
  .alv__tablero { grid-template-columns: repeat(4, minmax(250px, 1fr)); overflow-x: auto; padding-bottom: 8px; scroll-snap-type: x mandatory; }
  .alv__col { scroll-snap-align: start; }
}
@media (max-width: 640px) {
  .alv__tablero { grid-template-columns: repeat(4, 85vw); }
  .alv__vistas { width: 100%; }
  .alv__vistas button { flex: 1; justify-content: center; padding: 8px 6px; }
}
</style>
