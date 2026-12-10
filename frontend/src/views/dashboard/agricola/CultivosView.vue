<template>
  <div class="pagina">
    <PageHeader
      titulo="Cultivos"
      :resumen="resumen"
      :migas="[{ texto: 'Inicio', to: '/dashboard' }, { texto: 'Campo' }, { texto: 'Cultivos' }]"
    >
      <div class="pagina-acciones">
        <BaseButton variante="secundario" icono="ti-file-spreadsheet" :disabled="!filtrados.length" @click="exportar('excel')">Excel</BaseButton>
        <BaseButton variante="secundario" icono="ti-file-type-pdf" :disabled="!filtrados.length" @click="exportar('pdf')">PDF</BaseButton>
        <BaseButton v-if="puedeGestionar" icono="ti-plus" @click="abrirCrear()">Nuevo cultivo</BaseButton>
      </div>
    </PageHeader>

    <p v-if="errorPagina" class="aviso-error" role="alert">{{ errorPagina }}</p>

    <div class="rejilla-kpi">
      <KpiCard etiqueta="Cultivos activos" :valor="numero(activos.length, { decimales: 0 })" :contexto="`de ${numero(cultivos.length, { decimales: 0 })} registrados`" icono="ti-plant-2" />
      <KpiCard etiqueta="Superficie sembrada" :valor="hectareas(superficieActiva)" :contexto="`en ${numero(activos.length, { decimales: 0 })} parcelas con cultivo activo`" icono="ti-ruler-2" />
      <KpiCard etiqueta="Variedades en campo" :valor="numero(variedadesActivas.length, { decimales: 0 })" :contexto="variedadesActivas.length ? `la más sembrada: ${variedadesActivas[0][0]}` : 'sin cultivos activos'" icono="ti-seeding" />
      <KpiCard
        etiqueta="Cosecha en 30 días"
        :valor="numero(proximos.length, { decimales: 0 })"
        :contexto="atrasados.length ? `${atrasados.length} ya pasaron su fecha estimada` : 'según la cosecha estimada'"
        :alerta="atrasados.length > 0"
        icono="ti-basket"
      />
    </div>

    <FilterBar
      v-model:busqueda="busqueda"
      v-model:activo="filtro"
      placeholder="Variedad, parcela, productor, comunidad o código"
      :filtros="pildoras"
      :filtros-extra="(parcela ? 1 : 0) + (comunidad ? 1 : 0) + (campana ? 1 : 0)"
    >
      <template #mas>
        <BaseSelect v-model="parcela" etiqueta="Parcela" limpiable :opciones="opcionesParcelaFiltro" placeholder="Todas las parcelas" />
        <BaseSelect v-model="comunidad" etiqueta="Comunidad" limpiable :opciones="opcionesComunidadFiltro" placeholder="Todas las comunidades" />
        <BaseSelect v-model="campana" etiqueta="Campaña de siembra" limpiable :opciones="opcionesCampana" placeholder="Todas las campañas" />
      </template>
    </FilterBar>

    <div class="vc-barra">
      <p class="vc-conteo" aria-live="polite">{{ cargando ? 'Cargando cultivos…' : `${numero(filtrados.length, { decimales: 0 })} ${filtrados.length === 1 ? 'cultivo' : 'cultivos'}` }}</p>
      <div class="vc-vista" role="group" aria-label="Cómo ver los cultivos">
        <button type="button" :class="{ 'is-activa': vista === 'tarjetas' }" :aria-pressed="vista === 'tarjetas'" @click="cambiarVista('tarjetas')"><i class="ti ti-layout-grid" aria-hidden="true"></i>Tarjetas</button>
        <button type="button" :class="{ 'is-activa': vista === 'tabla' }" :aria-pressed="vista === 'tabla'" @click="cambiarVista('tabla')"><i class="ti ti-list" aria-hidden="true"></i>Tabla</button>
      </div>
    </div>

    <template v-if="vista === 'tarjetas'">
      <div v-if="cargando" class="vc-rejilla" aria-hidden="true">
        <div v-for="n in 6" :key="n" class="vc-esqueleto"></div>
      </div>
      <EmptyState
        v-else-if="!filtrados.length"
        icono="ti-seeding"
        :titulo="cultivos.length ? 'Ningún cultivo coincide con la búsqueda' : 'Todavía no hay cultivos'"
        :texto="cultivos.length ? 'Prueba con otra palabra o quita los filtros.' : 'Registra la primera siembra para seguir su ciclo.'"
      >
        <BaseButton v-if="puedeGestionar && !cultivos.length" icono="ti-plus" @click="abrirCrear()">Nuevo cultivo</BaseButton>
      </EmptyState>
      <template v-else>
        <div class="vc-rejilla">
          <CultivoTarjeta
            v-for="c in filtrados.slice(0, visibles)"
            :key="c.id"
            :cultivo="c"
            :etapas="etapas"
            :acciones="acciones(c)"
            :resaltada="resaltado === c.id"
            @ver="abrirDetalle"
            @accion="alAccion"
          />
        </div>
        <div v-if="filtrados.length > visibles" class="vc-mas">
          <BaseButton variante="secundario" @click="visibles += POR_TANDA">Mostrar {{ Math.min(POR_TANDA, filtrados.length - visibles) }} más</BaseButton>
        </div>
      </template>
    </template>

    <DataTable
      v-else
      :columnas="columnas"
      :filas="filtrados"
      :total="cultivos.length"
      :por-pagina="1000"
      :cargando="cargando"
      :acciones="acciones"
      :resaltar-id="resaltado"
      vacio-icono="ti-seeding"
      :vacio-titulo="cultivos.length ? 'Ningún cultivo coincide con la búsqueda' : 'Todavía no hay cultivos'"
      :vacio-texto="cultivos.length ? 'Prueba con otra palabra o quita los filtros.' : 'Registra la primera siembra para seguir su ciclo.'"
      @ver="abrirDetalle"
      @accion="alAccion"
    >
      <template #celda-variedad_papa="{ fila }">
        <strong class="vc-nombre">{{ fila.variedad_papa }}</strong>
        <span class="vc-sec">{{ fila.parcela?.nombre_visible || fila.parcela?.codigo_parcela }} <span v-if="fila.parcela?.codigo_parcela" class="codigo">{{ fila.parcela.codigo_parcela }}</span></span>
      </template>
      <template #celda-productor="{ fila }">
        <span class="vc-nombre">{{ nombreCortoProductor(fila.parcela?.productor) || '—' }}</span>
        <span class="vc-sec">{{ fila.parcela?.productor?.comunidad?.nombre_comunidad }}</span>
      </template>
      <template #celda-ciclo="{ fila }">
        <div class="vc-ciclo"><CultivoCiclo :cultivo="fila" :etapas="etapas" compacto /></div>
      </template>
      <template #celda-produccion="{ fila }">{{ Number(fila.cosechas_count) > 0 ? toneladas(fila.produccion_toneladas) : '—' }}</template>
      <template #celda-estado="{ fila }"><StatusBadge :estado="fila.estado" /></template>
    </DataTable>

    <CultivoFormDrawer
      v-model="formAbierto"
      :cultivo="cultivoEditar"
      :parcelas="parcelas"
      :etapas="etapas"
      :variedades="variedadesFrecuentes"
      :parcela-inicial="parcelaInicial"
      :guardando="guardando"
      :errores-servidor="erroresServidor"
      :error-general="errorGeneral"
      @guardar="guardar"
    />

    <CultivoDetailDrawer
      v-model="detalleAbierto"
      :cultivo="cultivoDetalle"
      :etapas="etapas"
      :cargando="cargandoDetalle"
      :puede-gestionar="puedeGestionar"
      :puede-cosechar="puedeCosechar"
      @editar="abrirEditar"
      @cambiar-estado="abrirEstado"
      @registrar-cosecha="registrarCosecha"
    />

    <CultivoEstadoDialog v-model="estadoAbierto" :cultivo="cultivoEstado" :guardando="cambiandoEstado" :error="errorEstado" @confirmar="cambiarEstado" />
  </div>
</template>

<script setup>
import { computed, onMounted, provide, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import KpiCard from '@/components/ui/KpiCard.vue';
import FilterBar from '@/components/ui/FilterBar.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import CultivoTarjeta from '@/components/cultivos/CultivoTarjeta.vue';
import CultivoCiclo from '@/components/cultivos/CultivoCiclo.vue';
import CultivoFormDrawer from '@/components/cultivos/CultivoFormDrawer.vue';
import CultivoDetailDrawer from '@/components/cultivos/CultivoDetailDrawer.vue';
import CultivoEstadoDialog from '@/components/cultivos/CultivoEstadoDialog.vue';
import cultivoVariedadService from '@/services/modules/cultivoVariedadService';
import parcelaService from '@/services/modules/parcelaService';
import catalogoAgricolaService from '@/services/modules/catalogoAgricolaService';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { CATALOGOS_CARGANDO } from '@/utils/catalogos';
import { normalizeList } from '@/utils/datos';
import { hectareas, numero, toneladas } from '@/utils/formato';
import { diasDesdeHoy } from '@/utils/fechas';
import { campanaDe, etiquetaCampana } from '@/utils/campana';
import { etapaDe } from '@/utils/cultivo';
import { nombreCortoProductor, opcionParcela } from '@/utils/opcionesSelect';
import { tienePermiso, usuarioGuardado } from '@/utils/permisos';

const route = useRoute();
const router = useRouter();
const toast = useToast();

const puedeGestionar = computed(() => tienePermiso(usuarioGuardado(), 'gestionar_parcelas'));
const puedeCosechar = computed(() => tienePermiso(usuarioGuardado(), 'registrar_cosechas'));

const cultivos = ref([]);
const parcelas = ref([]);
const etapas = ref([]);
const cargando = ref(true);
provide(CATALOGOS_CARGANDO, cargando);
const errorPagina = ref('');
const resaltado = ref(null);

const busqueda = ref(String(route.query.buscar || ''));
const filtro = ref('todos');
const parcela = ref(route.query.parcela ? Number(route.query.parcela) : null);
const comunidad = ref(null);
const campana = ref(null);

const POR_TANDA = 24;
const visibles = ref(POR_TANDA);

function leerVista() {
  try {
    return localStorage.getItem('cultivos_vista') === 'tabla' ? 'tabla' : 'tarjetas';
  } catch {
    return 'tarjetas';
  }
}

const vista = ref(leerVista());

function cambiarVista(v) {
  vista.value = v;

  try {
    localStorage.setItem('cultivos_vista', v);
  } catch {
    /* sin almacenamiento: la vista solo dura esta visita */
  }
}

// ---------- datos
async function cargarCultivos() {
  const { data } = await cultivoVariedadService.listar({ todos: 1 });

  cultivos.value = normalizeList(data);
}

async function cargar() {
  cargando.value = true;
  errorPagina.value = '';

  try {
    const [, p, e] = await Promise.all([
      cargarCultivos(),
      parcelaService.listar({ todos: 1, resumen: 1 }).catch(() => ({ data: [] })),
      catalogoAgricolaService.etapasFenologicas().catch(() => ({ data: [] })),
    ]);

    parcelas.value = normalizeList(p.data);
    etapas.value = normalizeList(e.data).sort((a, b) => Number(a.orden) - Number(b.orden));
  } catch (err) {
    errorPagina.value = obtenerMensajeError(err, 'No se pudieron cargar los cultivos. Revisa tu conexión e intenta de nuevo.');
    cultivos.value = [];
  } finally {
    cargando.value = false;
  }

  if (route.query.nuevo && puedeGestionar.value) abrirCrear(route.query.parcela);
}

onMounted(cargar);
watch(() => route.query.buscar, (q) => (busqueda.value = String(q || '')));

// ---------- indicadores
const activos = computed(() => cultivos.value.filter((c) => c.estado === 'Activo'));
const superficieActiva = computed(() => activos.value.reduce((s, c) => s + Number(c.parcela?.superficie_ha || 0), 0));

const contarVariedades = (lista) => {
  const cuenta = new Map();

  for (const c of lista) {
    const v = String(c.variedad_papa || '').trim();

    if (v) cuenta.set(v, (cuenta.get(v) || 0) + 1);
  }

  return [...cuenta].sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0], 'es'));
};

const variedadesActivas = computed(() => contarVariedades(activos.value));
const variedadesFrecuentes = computed(() => contarVariedades(cultivos.value).map(([v]) => v));

const diasACosecha = (c) => (c.fecha_estimada_cosecha ? diasDesdeHoy(c.fecha_estimada_cosecha) : null);
const proximos = computed(() => activos.value.filter((c) => diasACosecha(c) !== null && diasACosecha(c) >= 0 && diasACosecha(c) <= 30));
const atrasados = computed(() => activos.value.filter((c) => diasACosecha(c) !== null && diasACosecha(c) < 0));

const resumen = computed(() => {
  if (cargando.value) return '';

  return `${numero(cultivos.value.length, { decimales: 0 })} cultivos registrados · ${numero(activos.value.length, { decimales: 0 })} en campo · campaña ${etiquetaCampana()}`;
});

// ---------- filtros
const contar = (estado) => cultivos.value.filter((c) => c.estado === estado).length;

const pildoras = computed(() => [
  { valor: 'todos', etiqueta: 'Todos', conteo: cultivos.value.length },
  { valor: 'Activo', etiqueta: 'Activos', conteo: activos.value.length },
  { valor: 'atrasados', etiqueta: 'Cosecha atrasada', conteo: atrasados.value.length },
  { valor: 'Cosechado', etiqueta: 'Cosechados', conteo: contar('Cosechado') },
  { valor: 'Perdido', etiqueta: 'Perdidos', conteo: contar('Perdido') },
  { valor: 'Abandonado', etiqueta: 'Abandonados', conteo: contar('Abandonado') },
]);

const opcionesParcelaFiltro = computed(() => {
  const conCultivo = new Set(cultivos.value.map((c) => Number(c.id_parcela)));

  return parcelas.value.filter((p) => conCultivo.has(Number(p.id))).map((p) => opcionParcela(p));
});

const opcionesComunidadFiltro = computed(() => {
  const vistas = new Map();

  for (const c of cultivos.value) {
    const com = c.parcela?.productor?.comunidad;

    if (com) vistas.set(com.id, com.nombre_comunidad);
  }

  return [...vistas].map(([valor, etiqueta]) => ({ valor, etiqueta })).sort((a, b) => a.etiqueta.localeCompare(b.etiqueta, 'es'));
});

const campanaDeSiembra = (c) => campanaDe(c.fecha_siembra)?.etiqueta || '';

const opcionesCampana = computed(() =>
  [...new Set(cultivos.value.map(campanaDeSiembra).filter(Boolean))]
    .sort((a, b) => b.localeCompare(a))
    .map((e) => ({ valor: e, etiqueta: `Campaña ${e}` }))
);

const sinTildes = (t) => String(t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

const filtrados = computed(() => {
  const q = sinTildes(busqueda.value).trim();
  const atrasadosIds = new Set(atrasados.value.map((c) => c.id));

  return cultivos.value.filter((c) => {
    if (q) {
      const p = c.parcela;
      const texto = sinTildes(
        [c.variedad_papa, c.procedencia_semilla, c.estado, p?.codigo_parcela, p?.nombre_visible, p?.productor?.nombre_completo, p?.productor?.comunidad?.nombre_comunidad, etapaDe(c)?.nombre]
          .filter(Boolean)
          .join(' ')
      );

      if (!texto.includes(q)) return false;
    }

    if (filtro.value === 'atrasados' && !atrasadosIds.has(c.id)) return false;
    if (!['todos', 'atrasados'].includes(filtro.value) && c.estado !== filtro.value) return false;
    if (parcela.value && Number(c.id_parcela) !== Number(parcela.value)) return false;
    if (comunidad.value && c.parcela?.productor?.comunidad?.id !== comunidad.value) return false;
    if (campana.value && campanaDeSiembra(c) !== campana.value) return false;

    return true;
  });
});

watch([busqueda, filtro, parcela, comunidad, campana], () => (visibles.value = POR_TANDA));

const descripcionFiltros = computed(() =>
  [
    busqueda.value && `búsqueda «${busqueda.value}»`,
    filtro.value !== 'todos' && pildoras.value.find((p) => p.valor === filtro.value)?.etiqueta,
    parcela.value && opcionesParcelaFiltro.value.find((o) => o.valor === parcela.value)?.etiqueta,
    comunidad.value && opcionesComunidadFiltro.value.find((o) => o.valor === comunidad.value)?.etiqueta,
    campana.value && `Campaña ${campana.value}`,
  ]
    .filter(Boolean)
    .join(' · ')
);

// ---------- tabla y acciones
const columnas = [
  { clave: 'variedad_papa', titulo: 'Cultivo' },
  { clave: 'productor', titulo: 'Productor' },
  { clave: 'ciclo', titulo: 'Ciclo' },
  { clave: 'produccion', titulo: 'Producción', align: 'der' },
  { clave: 'estado', titulo: 'Estado' },
];

function acciones(c) {
  const lista = [];

  if (puedeGestionar.value) {
    lista.push({ id: 'editar', etiqueta: 'Editar', icono: 'ti-pencil' }, { id: 'estado', etiqueta: 'Cambiar estado', icono: 'ti-refresh' });
  }

  if (puedeCosechar.value && c.estado === 'Activo') lista.push({ id: 'cosecha', etiqueta: 'Registrar cosecha', icono: 'ti-basket' });

  return lista;
}

function alAccion({ id, fila }) {
  if (id === 'editar') abrirEditar(fila);
  else if (id === 'estado') abrirEstado(fila);
  else if (id === 'cosecha') registrarCosecha(fila);
}

function resaltar(id) {
  resaltado.value = id;
  setTimeout(() => (resaltado.value = null), 2200);
}

function registrarCosecha(c) {
  router.push({ path: '/dashboard/cosechas', query: { nueva: 1, cultivo: c.id } });
}

// ---------- crear / editar
const formAbierto = ref(false);
const cultivoEditar = ref(null);
const parcelaInicial = ref(null);
const guardando = ref(false);
const erroresServidor = ref({});
const errorGeneral = ref('');

function abrirCrear(idParcela = null) {
  cultivoEditar.value = null;
  parcelaInicial.value = idParcela ? Number(idParcela) : null;
  erroresServidor.value = {};
  errorGeneral.value = '';
  formAbierto.value = true;
}

function abrirEditar(c) {
  cultivoEditar.value = c;
  erroresServidor.value = {};
  errorGeneral.value = '';
  detalleAbierto.value = false;
  formAbierto.value = true;
}

async function guardar(payload) {
  if (guardando.value) return;

  guardando.value = true;
  erroresServidor.value = {};
  errorGeneral.value = '';

  try {
    const editando = cultivoEditar.value;
    const { data } = editando ? await cultivoVariedadService.actualizar(editando.id, payload) : await cultivoVariedadService.crear(payload);

    await recargarTras(() => (formAbierto.value = false));
    resaltar(data?.id ?? editando?.id);
    toast.exito(`Cultivo «${payload.variedad_papa}» ${editando ? 'actualizado' : 'registrado'}`);
  } catch (e) {
    const errores = e?.response?.data?.errors;

    if (errores) {
      erroresServidor.value = Object.fromEntries(Object.entries(errores).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v]));
      errorGeneral.value = 'Revisa los campos marcados en rojo.';
    } else {
      errorGeneral.value = obtenerMensajeError(e, 'No se pudo guardar el cultivo. Intenta de nuevo.');
    }
  } finally {
    guardando.value = false;
  }
}

// Recarga cultivos y parcelas (cambia qué parcelas tienen cultivo activo) y luego cierra el panel.
async function recargarTras(cerrar) {
  await Promise.all([
    cargarCultivos(),
    parcelaService.listar({ todos: 1, resumen: 1 }).then(({ data }) => (parcelas.value = normalizeList(data))).catch(() => {}),
  ]);
  cerrar();
}

// ---------- detalle
const detalleAbierto = ref(false);
const cultivoDetalle = ref(null);
const cargandoDetalle = ref(false);

async function abrirDetalle(c) {
  cultivoDetalle.value = c;
  detalleAbierto.value = true;
  cargandoDetalle.value = true;

  try {
    const { data } = await cultivoVariedadService.obtener(c.id);

    // El listado trae comunidad y producción; el detalle, las últimas visitas y cosechas.
    cultivoDetalle.value = { ...c, inspecciones: data.inspecciones || [], cosechas: data.cosechas || [], observaciones: data.observaciones };
  } catch (e) {
    toast.error(obtenerMensajeError(e, 'No se pudo cargar el detalle del cultivo.'));
  } finally {
    cargandoDetalle.value = false;
  }
}

// ---------- estado
const estadoAbierto = ref(false);
const cultivoEstado = ref(null);
const cambiandoEstado = ref(false);
const errorEstado = ref('');

function abrirEstado(c) {
  cultivoEstado.value = c;
  errorEstado.value = '';
  detalleAbierto.value = false;
  estadoAbierto.value = true;
}

async function cambiarEstado(estado) {
  if (cambiandoEstado.value) return;

  cambiandoEstado.value = true;
  errorEstado.value = '';

  try {
    await cultivoVariedadService.cambiarEstado(cultivoEstado.value.id, estado);
    await recargarTras(() => (estadoAbierto.value = false));
    resaltar(cultivoEstado.value.id);
    toast.exito(`«${cultivoEstado.value.variedad_papa}» ahora está ${estado.toLowerCase()}`);
  } catch (e) {
    errorEstado.value = obtenerMensajeError(e, 'No se pudo cambiar el estado del cultivo.');
  } finally {
    cambiandoEstado.value = false;
  }
}

// ---------- exportar
async function exportar(tipo) {
  try {
    const modulo = await import('@/utils/exportarCultivos');

    if (tipo === 'pdf') await modulo.exportarCultivosPdf(filtrados.value, usuarioGuardado(), descripcionFiltros.value);
    else await modulo.exportarCultivosExcel(filtrados.value, usuarioGuardado(), descripcionFiltros.value);
  } catch {
    toast.error('No se pudo generar el archivo. Intenta de nuevo.');
  }
}
</script>

<style scoped>
.vc-barra {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin: 4px 0 12px;
}

.vc-conteo {
  margin: 0;
  font-size: 13px;
  color: var(--t-4a6070);
}

.vc-vista {
  display: inline-flex;
  padding: 3px;
  background: var(--f-fff);
  border: 1px solid var(--b-dce6ed);
  border-radius: 12px;
}

.vc-vista button {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 36px;
  padding: 0 12px;
  border: 0;
  border-radius: 9px;
  background: transparent;
  color: var(--t-4a6070);
  font-family: inherit;
  font-size: 13px;
  font-weight: 700;
  cursor: pointer;
}

.vc-vista button.is-activa {
  background: var(--f-activo-0d3d2b);
  color: var(--t-activo-fff);
}

.vc-rejilla {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(300px, 100%), 1fr));
  gap: 14px;
}

.vc-esqueleto {
  height: 210px;
  border-radius: 18px;
  background: linear-gradient(90deg, var(--f-eef2f6) 25%, var(--f-f8fafc) 50%, var(--f-eef2f6) 75%);
  background-size: 200% 100%;
  animation: vc-brillo 1.2s infinite linear;
}

@keyframes vc-brillo {
  to {
    background-position: -200% 0;
  }
}

.vc-mas {
  display: flex;
  justify-content: center;
  margin-top: 16px;
}

.vc-nombre {
  display: block;
  font-weight: 700;
}

.vc-sec {
  display: block;
  margin-top: 2px;
  font-size: 12px;
  color: var(--t-4a6070);
}

.vc-ciclo {
  min-width: 220px;
}

@media (max-width: 639px) {
  .vc-rejilla {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
