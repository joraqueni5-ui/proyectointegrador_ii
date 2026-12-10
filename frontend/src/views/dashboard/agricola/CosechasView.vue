<template>
  <div class="pagina">
    <PageHeader
      :titulo="papelera ? 'Papelera de cosechas' : 'Cosechas'"
      :resumen="resumen"
      :migas="[{ texto: 'Inicio', to: '/dashboard' }, { texto: 'Campo' }, { texto: 'Cosechas', to: papelera ? '/dashboard/cosechas' : undefined }, ...(papelera ? [{ texto: 'Papelera' }] : [])]"
    >
      <div class="pagina-acciones">
        <BaseButton v-if="papelera" variante="secundario" icono="ti-arrow-left" @click="cambiarModo(false)">Volver a cosechas</BaseButton>
        <template v-else>
          <BaseButton variante="secundario" icono="ti-trash" @click="cambiarModo(true)">Papelera</BaseButton>
          <BaseButton variante="secundario" icono="ti-file-spreadsheet" :disabled="!filtradas.length" @click="exportar">Excel</BaseButton>
          <BaseButton v-if="puedeRegistrar" icono="ti-plus" @click="abrirCrear()">Registrar cosecha</BaseButton>
        </template>
      </div>
    </PageHeader>

    <p v-if="errorPagina" class="aviso-error" role="alert">{{ errorPagina }}</p>

    <p v-if="papelera" class="vk-aviso">
      <i class="ti ti-info-circle" aria-hidden="true"></i>
      Las cosechas de la papelera no cuentan en la producción ni en los reportes. Restaura una si se envió por error; su cultivo vuelve a quedar como «Cosechado».
    </p>

    <div v-else class="rejilla-kpi">
      <KpiCard etiqueta="Producción" :valor="toneladas(totalToneladas, 1)" :contexto="`${numero(filtradas.length, { decimales: 0 })} cosechas · ${alcance}`" icono="ti-basket" />
      <KpiCard
        etiqueta="Rendimiento"
        :valor="rendimientoPonderado !== null ? `${numero(rendimientoPonderado, { decimales: 1 })} t/ha` : '—'"
        :contexto="rendimientoPonderado !== null ? `toneladas ÷ hectáreas cosechadas (${hectareas(superficieCosechada)})` : 'sin superficie registrada'"
        icono="ti-trending-up"
      />
      <KpiCard etiqueta="Ingreso estimado" :valor="bolivianos(totalIngreso)" :contexto="conIngreso ? `en ${conIngreso} de ${filtradas.length} cosechas con precio` : 'ninguna cosecha tiene precio'" icono="ti-coins" />
      <KpiCard etiqueta="Calidad primera" :valor="porcentaje(porcentajePrimera)" contexto="de las toneladas cosechadas" icono="ti-award" />
    </div>

    <FilterBar
      v-model:busqueda="busqueda"
      v-model:activo="calidad"
      placeholder="Variedad, parcela, productor, comunidad o código"
      :filtros="papelera ? [] : pildoras"
      :filtros-extra="(destino ? 1 : 0) + (parcela ? 1 : 0) + (comunidad ? 1 : 0) + (campana ? 1 : 0)"
    >
      <template #mas>
        <BaseSelect v-model="campana" etiqueta="Campaña" limpiable :opciones="opcionesCampana" placeholder="Todas las campañas" />
        <BaseSelect v-model="destino" etiqueta="Destino" limpiable :opciones="DESTINOS.map((d) => ({ valor: d, etiqueta: d }))" placeholder="Todos los destinos" />
        <BaseSelect v-model="parcela" etiqueta="Parcela" limpiable :opciones="opcionesParcelaFiltro" placeholder="Todas las parcelas" />
        <BaseSelect v-model="comunidad" etiqueta="Comunidad" limpiable :opciones="opcionesComunidadFiltro" placeholder="Todas las comunidades" />
      </template>
    </FilterBar>

    <DataTable
      :columnas="papelera ? columnasPapelera : columnas"
      :filas="filtradas"
      :total="cosechas.length"
      :por-pagina="1000"
      :cargando="cargando"
      :acciones="puedeRegistrar ? acciones : null"
      :resaltar-id="resaltado"
      :vacio-icono="papelera ? 'ti-trash-off' : 'ti-basket'"
      :vacio-titulo="textoVacio.titulo"
      :vacio-texto="textoVacio.texto"
      @ver="abrirDetalle"
      @accion="alAccion"
    >
      <template #celda-cultivo="{ fila }">
        <strong class="vk-nombre">{{ fila.cultivo?.variedad_papa || 'Sin cultivo' }}</strong>
        <span class="vk-sec">{{ fila.parcela?.nombre_visible || fila.parcela?.codigo_parcela }} <span v-if="fila.parcela?.codigo_parcela" class="codigo">{{ fila.parcela.codigo_parcela }}</span></span>
      </template>
      <template #celda-productor="{ fila }">
        <span class="vk-nombre">{{ nombreCortoProductor(fila.parcela?.productor) || '—' }}</span>
        <span class="vk-sec">{{ fila.parcela?.productor?.comunidad?.nombre_comunidad }}</span>
      </template>
      <template #celda-fecha_cosecha="{ fila }">
        {{ fecha(fila.fecha_cosecha) }}
        <span class="vk-sec">Campaña {{ etiquetaCampana(fila.fecha_cosecha) }}</span>
      </template>
      <template #celda-cantidad_toneladas="{ fila }">
        <strong>{{ toneladas(fila.cantidad_toneladas) }}</strong>
        <span class="vk-sec">{{ fila.rendimiento_t_ha ? `${numero(fila.rendimiento_t_ha)} t/ha` : '—' }}</span>
      </template>
      <template #celda-calidad="{ fila }">
        <StatusBadge :tono="tonoCalidad(fila.calidad)" :texto="fila.calidad || '—'" />
        <span class="vk-sec">{{ fila.destino }}</span>
      </template>
      <template #celda-ingreso_estimado_bs="{ fila }">{{ fila.ingreso_estimado_bs ? bolivianos(fila.ingreso_estimado_bs) : '—' }}</template>
      <template #celda-deleted_at="{ fila }">{{ fecha(fila.deleted_at) }}</template>
    </DataTable>

    <CosechaFormDrawer
      v-model="formAbierto"
      :cosecha="cosechaEditar"
      :parcelas="parcelas"
      :cultivos="cultivos"
      :cultivo-inicial="cultivoInicial"
      :guardando="guardando"
      :errores-servidor="erroresServidor"
      :error-general="errorGeneral"
      @guardar="guardar"
    />

    <CosechaDetailDrawer v-model="detalleAbierto" :cosecha="cosechaDetalle" @editar="abrirEditar" @eliminar="pedirEliminar" @restaurar="pedirRestaurar" />

    <ConfirmDialog
      v-model="confirmarAbierto"
      :titulo="confirmar.titulo || 'Confirmar'"
      :texto-confirmar="confirmar.boton"
      :texto-cargando="confirmar.cargando"
      :peligro="confirmar.peligro"
      :cargando="procesando"
      @confirmar="ejecutarConfirmacion"
    >
      <p class="vk-confirmar">{{ confirmar.texto }}</p>
      <p v-if="errorConfirmar" class="vk-confirmar-error" role="alert">{{ errorConfirmar }}</p>
    </ConfirmDialog>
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
import StatusBadge from '@/components/ui/StatusBadge.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import CosechaFormDrawer from '@/components/cosechas/CosechaFormDrawer.vue';
import CosechaDetailDrawer from '@/components/cosechas/CosechaDetailDrawer.vue';
import cosechaService from '@/services/modules/cosechaService';
import parcelaService from '@/services/modules/parcelaService';
import cultivoVariedadService from '@/services/modules/cultivoVariedadService';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { CATALOGOS_CARGANDO } from '@/utils/catalogos';
import { normalizeList } from '@/utils/datos';
import { bolivianos, fecha, hectareas, numero, porcentaje, toneladas } from '@/utils/formato';
import { campanaDe, etiquetaCampana } from '@/utils/campana';
import { CALIDADES, DESTINOS, tonoCalidad } from '@/utils/cosecha';
import { nombreCortoProductor, opcionParcela } from '@/utils/opcionesSelect';
import { tienePermiso, usuarioGuardado } from '@/utils/permisos';

const route = useRoute();
const router = useRouter();
const toast = useToast();

const puedeRegistrar = computed(() => tienePermiso(usuarioGuardado(), 'registrar_cosechas'));
const puedeVerCultivos = tienePermiso(usuarioGuardado(), 'gestionar_parcelas');

const cosechas = ref([]);
const parcelas = ref([]);
const cultivos = ref([]);
const cargando = ref(true);
provide(CATALOGOS_CARGANDO, cargando);
const errorPagina = ref('');
const resaltado = ref(null);
const papelera = ref(route.query.papelera === '1');

const busqueda = ref(String(route.query.buscar || ''));
const calidad = ref('todas');
const destino = ref(null);
const parcela = ref(null);
const comunidad = ref(null);
const campana = ref(null);

// ---------- datos
async function cargarCosechas() {
  const { data } = papelera.value ? await cosechaService.papelera({ todos: 1 }) : await cosechaService.listar({ todos: 1 });

  cosechas.value = normalizeList(data);
}

// Parcelas y cultivos para el formulario. Cultivos exige gestionar_parcelas: sin ese permiso el
// formulario sigue funcionando con los cultivos que vienen dentro de cada parcela (cultivo_activo).
async function cargarCatalogos() {
  const [p, c] = await Promise.all([
    parcelaService.listar({ todos: 1, resumen: 1 }).catch(() => ({ data: [] })),
    puedeVerCultivos ? cultivoVariedadService.listar({ todos: 1 }).catch(() => ({ data: [] })) : Promise.resolve({ data: [] }),
  ]);

  parcelas.value = normalizeList(p.data);
  cultivos.value = puedeVerCultivos
    ? normalizeList(c.data)
    : parcelas.value.filter((x) => x.cultivo_activo).map((x) => ({ ...x.cultivo_activo, id_parcela: x.id, estado: 'Activo' }));
}

async function cargar() {
  cargando.value = true;
  errorPagina.value = '';

  try {
    await Promise.all([cargarCosechas(), papelera.value ? null : cargarCatalogos()]);
  } catch (e) {
    errorPagina.value = obtenerMensajeError(e, 'No se pudieron cargar las cosechas. Revisa tu conexión e intenta de nuevo.');
    cosechas.value = [];
  } finally {
    cargando.value = false;
  }

  if (route.query.nueva && puedeRegistrar.value && !papelera.value) {
    abrirCrear(route.query.cultivo);
    router.replace({ query: { ...route.query, nueva: undefined, cultivo: undefined } });
  }
}

onMounted(cargar);
watch(() => route.query.buscar, (q) => (busqueda.value = String(q || '')));

function cambiarModo(aPapelera) {
  papelera.value = aPapelera;
  busqueda.value = '';
  calidad.value = 'todas';
  destino.value = parcela.value = comunidad.value = campana.value = null;
  router.replace({ query: aPapelera ? { papelera: '1' } : {} });
  cargar();
}

// ---------- filtros
const campanaDeCosecha = (k) => campanaDe(k.fecha_cosecha)?.etiqueta || '';

const pildoras = computed(() => [
  { valor: 'todas', etiqueta: 'Todas', conteo: cosechas.value.length },
  ...CALIDADES.map((c) => ({ valor: c, etiqueta: c, conteo: cosechas.value.filter((k) => k.calidad === c).length })),
]);

const opcionesCampana = computed(() =>
  [...new Set(cosechas.value.map(campanaDeCosecha).filter(Boolean))].sort((a, b) => b.localeCompare(a)).map((e) => ({ valor: e, etiqueta: `Campaña ${e}` }))
);

const opcionesParcelaFiltro = computed(() => {
  const vistas = new Map();

  for (const k of cosechas.value) if (k.parcela) vistas.set(k.parcela.id, k.parcela);

  return [...vistas.values()].map((p) => opcionParcela(p, { cultivo: undefined }));
});

const opcionesComunidadFiltro = computed(() => {
  const vistas = new Map();

  for (const k of cosechas.value) {
    const c = k.parcela?.productor?.comunidad;

    if (c) vistas.set(c.id, c.nombre_comunidad);
  }

  return [...vistas].map(([valor, etiqueta]) => ({ valor, etiqueta })).sort((a, b) => a.etiqueta.localeCompare(b.etiqueta, 'es'));
});

const sinTildes = (t) => String(t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

const filtradas = computed(() => {
  const q = sinTildes(busqueda.value).trim();

  return cosechas.value.filter((k) => {
    if (q) {
      const p = k.parcela;
      const texto = sinTildes(
        [k.cultivo?.variedad_papa, p?.codigo_parcela, p?.nombre_visible, p?.productor?.nombre_completo, p?.productor?.carnet_identidad, p?.productor?.comunidad?.nombre_comunidad, k.calidad, k.destino, k.observaciones]
          .filter(Boolean)
          .join(' ')
      );

      if (!texto.includes(q)) return false;
    }

    if (!papelera.value && calidad.value !== 'todas' && k.calidad !== calidad.value) return false;
    if (destino.value && k.destino !== destino.value) return false;
    if (parcela.value && Number(k.id_parcela) !== Number(parcela.value)) return false;
    if (comunidad.value && k.parcela?.productor?.comunidad?.id !== comunidad.value) return false;
    if (campana.value && campanaDeCosecha(k) !== campana.value) return false;

    return true;
  });
});

const hayFiltros = computed(() => Boolean(busqueda.value || calidad.value !== 'todas' || destino.value || parcela.value || comunidad.value || campana.value));

const textoVacio = computed(() => {
  if (papelera.value) return { titulo: 'La papelera está vacía', texto: 'Aquí aparecen las cosechas que se envían a la papelera.' };
  if (cosechas.value.length) return { titulo: 'Ninguna cosecha coincide con la búsqueda', texto: 'Prueba con otra palabra o quita los filtros.' };

  return { titulo: 'Todavía no hay cosechas', texto: 'Registra la primera cosecha desde aquí o desde un cultivo activo.' };
});

const descripcionFiltros = computed(() =>
  [
    busqueda.value && `búsqueda «${busqueda.value}»`,
    calidad.value !== 'todas' && `calidad ${calidad.value}`,
    destino.value && `destino ${destino.value}`,
    parcela.value && opcionesParcelaFiltro.value.find((o) => o.valor === parcela.value)?.etiqueta,
    comunidad.value && opcionesComunidadFiltro.value.find((o) => o.valor === comunidad.value)?.etiqueta,
    campana.value && `Campaña ${campana.value}`,
  ]
    .filter(Boolean)
    .join(' · ')
);

// ---------- indicadores (siguen a los filtros)
const alcance = computed(() => (campana.value ? `campaña ${campana.value}` : hayFiltros.value ? 'con los filtros aplicados' : 'todas las campañas'));
const totalToneladas = computed(() => filtradas.value.reduce((s, k) => s + Number(k.cantidad_toneladas || 0), 0));

// Rendimiento ponderado: toneladas totales entre hectáreas cosechadas (no el promedio de los t/ha de cada fila).
const conSuperficie = computed(() => filtradas.value.filter((k) => Number(k.parcela?.superficie_ha) > 0));
const superficieCosechada = computed(() => conSuperficie.value.reduce((s, k) => s + Number(k.parcela.superficie_ha), 0));
const rendimientoPonderado = computed(() =>
  superficieCosechada.value > 0 ? conSuperficie.value.reduce((s, k) => s + Number(k.cantidad_toneladas || 0), 0) / superficieCosechada.value : null
);

const conIngreso = computed(() => filtradas.value.filter((k) => Number(k.ingreso_estimado_bs) > 0).length);
const totalIngreso = computed(() => filtradas.value.reduce((s, k) => s + Number(k.ingreso_estimado_bs || 0), 0));
const porcentajePrimera = computed(() =>
  totalToneladas.value > 0 ? (filtradas.value.filter((k) => k.calidad === 'Primera').reduce((s, k) => s + Number(k.cantidad_toneladas || 0), 0) / totalToneladas.value) * 100 : null
);

const resumen = computed(() => {
  if (cargando.value) return '';
  if (papelera.value) return `${numero(cosechas.value.length, { decimales: 0 })} ${cosechas.value.length === 1 ? 'cosecha' : 'cosechas'} en la papelera`;

  const parcelasCosechadas = new Set(cosechas.value.map((k) => k.id_parcela)).size;

  return `${numero(cosechas.value.length, { decimales: 0 })} cosechas en ${numero(parcelasCosechadas, { decimales: 0 })} parcelas · ${toneladas(cosechas.value.reduce((s, k) => s + Number(k.cantidad_toneladas || 0), 0), 1)} en total`;
});

// ---------- tabla
const columnas = [
  { clave: 'cultivo', titulo: 'Cosecha' },
  { clave: 'productor', titulo: 'Productor' },
  { clave: 'fecha_cosecha', titulo: 'Fecha' },
  { clave: 'cantidad_toneladas', titulo: 'Cantidad', align: 'der' },
  { clave: 'calidad', titulo: 'Calidad y destino' },
  { clave: 'ingreso_estimado_bs', titulo: 'Ingreso estimado', align: 'der' },
];

const columnasPapelera = [...columnas.slice(0, 4), { clave: 'deleted_at', titulo: 'En papelera desde' }];

const acciones = () =>
  papelera.value
    ? [{ id: 'restaurar', etiqueta: 'Restaurar', icono: 'ti-restore' }]
    : [
        { id: 'editar', etiqueta: 'Editar', icono: 'ti-pencil' },
        { id: 'eliminar', etiqueta: 'Enviar a la papelera', icono: 'ti-trash', peligro: true },
      ];

function alAccion({ id, fila }) {
  if (id === 'editar') abrirEditar(fila);
  else if (id === 'eliminar') pedirEliminar(fila);
  else if (id === 'restaurar') pedirRestaurar(fila);
}

function resaltar(id) {
  resaltado.value = id;
  setTimeout(() => (resaltado.value = null), 2200);
}

// ---------- crear / editar
const formAbierto = ref(false);
const cosechaEditar = ref(null);
const cultivoInicial = ref(null);
const guardando = ref(false);
const erroresServidor = ref({});
const errorGeneral = ref('');

function abrirCrear(idCultivo = null) {
  cosechaEditar.value = null;
  cultivoInicial.value = idCultivo ? Number(idCultivo) : null;
  erroresServidor.value = {};
  errorGeneral.value = '';
  formAbierto.value = true;
}

function abrirEditar(k) {
  cosechaEditar.value = k;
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
    const editando = cosechaEditar.value;
    const { data } = editando ? await cosechaService.actualizar(editando.id, payload) : await cosechaService.crear(payload);

    await Promise.all([cargarCosechas(), cargarCatalogos()]);
    formAbierto.value = false;
    resaltar(data?.id ?? editando?.id);
    toast.exito(editando ? 'Cosecha actualizada' : `Cosecha de ${toneladas(payload.cantidad_toneladas)} registrada; el cultivo quedó como «Cosechado»`);
  } catch (e) {
    const errores = e?.response?.data?.errors;

    if (errores) {
      erroresServidor.value = Object.fromEntries(Object.entries(errores).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v]));
      errorGeneral.value = 'Revisa los campos marcados en rojo.';
    } else {
      errorGeneral.value = obtenerMensajeError(e, 'No se pudo guardar la cosecha. Intenta de nuevo.');
    }
  } finally {
    guardando.value = false;
  }
}

// ---------- detalle
const detalleAbierto = ref(false);
const cosechaDetalle = ref(null);

function abrirDetalle(k) {
  cosechaDetalle.value = k;
  detalleAbierto.value = true;
}

// ---------- papelera y restauración
const confirmarAbierto = ref(false);
const confirmar = ref({});
const cosechaConfirmar = ref(null);
const procesando = ref(false);
const errorConfirmar = ref('');

function pedirEliminar(k) {
  cosechaConfirmar.value = k;
  errorConfirmar.value = '';
  confirmar.value = {
    accion: 'eliminar',
    titulo: `¿Enviar a la papelera la cosecha del ${fecha(k.fecha_cosecha)}?`,
    texto: `${toneladas(k.cantidad_toneladas)} de ${k.cultivo?.variedad_papa || 'papa'} en ${k.parcela?.nombre_visible || k.parcela?.codigo_parcela}. Dejará de contar en la producción y, si su cultivo no tiene otra cosecha, el cultivo vuelve a quedar «Activo». Se puede restaurar desde la papelera.`,
    boton: 'Sí, enviar a la papelera',
    cargando: 'Enviando…',
    peligro: true,
  };
  detalleAbierto.value = false;
  confirmarAbierto.value = true;
}

function pedirRestaurar(k) {
  cosechaConfirmar.value = k;
  errorConfirmar.value = '';
  confirmar.value = {
    accion: 'restaurar',
    titulo: `¿Restaurar la cosecha del ${fecha(k.fecha_cosecha)}?`,
    texto: `${toneladas(k.cantidad_toneladas)} de ${k.cultivo?.variedad_papa || 'papa'}. Vuelve al listado y su cultivo queda como «Cosechado». No se puede si ese cultivo ya tiene otra cosecha registrada.`,
    boton: 'Sí, restaurar',
    cargando: 'Restaurando…',
    peligro: false,
  };
  detalleAbierto.value = false;
  confirmarAbierto.value = true;
}

async function ejecutarConfirmacion() {
  if (procesando.value) return;

  const k = cosechaConfirmar.value;
  const restaurar = confirmar.value.accion === 'restaurar';

  procesando.value = true;
  errorConfirmar.value = '';

  try {
    if (restaurar) await cosechaService.restaurar(k.id);
    else await cosechaService.eliminar(k.id);

    await cargarCosechas();
    if (!papelera.value) await cargarCatalogos();
    confirmarAbierto.value = false;
    toast.exito(restaurar ? 'Cosecha restaurada' : 'Cosecha enviada a la papelera');
  } catch (e) {
    errorConfirmar.value = obtenerMensajeError(e, restaurar ? 'No se pudo restaurar la cosecha.' : 'No se pudo enviar la cosecha a la papelera.');
  } finally {
    procesando.value = false;
  }
}

// ---------- exportar
async function exportar() {
  try {
    const { exportarCosechasExcel } = await import('@/utils/exportarCosechas');

    await exportarCosechasExcel(filtradas.value, usuarioGuardado(), descripcionFiltros.value);
  } catch {
    toast.error('No se pudo generar el archivo. Intenta de nuevo.');
  }
}
</script>

<style scoped>
.vk-aviso {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  margin: 0 0 16px;
  padding: 14px 16px;
  border-radius: 16px;
  background: var(--f-fffbeb);
  color: var(--t-92400e);
  font-size: 14px;
}

.vk-aviso i {
  margin-top: 2px;
  font-size: 18px;
}

.vk-nombre {
  display: block;
  font-weight: 700;
}

.vk-sec {
  display: block;
  margin-top: 2px;
  font-size: 12px;
  color: var(--t-4a6070);
}

.vk-confirmar {
  margin: 0;
}

.vk-confirmar-error {
  margin: 10px 0 0;
  padding: 10px 12px;
  border-radius: 12px;
  background: var(--f-fef2f2);
  color: var(--t-b91c1c);
  font-size: 13px;
  font-weight: 600;
}
</style>
