<template>
  <div class="pagina">
    <PageHeader
      titulo="Enfermedades"
      :resumen="resumen"
      :migas="[{ texto: 'Inicio', to: '/dashboard' }, { texto: 'Diagnóstico' }, { texto: 'Enfermedades' }]"
    >
      <div class="pagina-acciones">
        <BaseButton v-if="puedeGestionar" icono="ti-plus" @click="abrirCrear">Nueva enfermedad</BaseButton>
      </div>
    </PageHeader>

    <p v-if="errorPagina" class="aviso-error" role="alert">{{ errorPagina }}</p>

    <FilterBar
      v-model:busqueda="busqueda"
      v-model:activo="filtro"
      placeholder="Nombre común, científico o código"
      :filtros="pildoras"
      :filtros-extra="(tipo ? 1 : 0) + (riesgo ? 1 : 0)"
    >
      <template #mas>
        <BaseSelect v-model="tipo" etiqueta="Tipo" limpiable :opciones="['Hongo', 'Bacteria', 'Virus', 'Nematodo', 'Otro'].map((t) => ({ valor: t, etiqueta: t }))" placeholder="Todos los tipos" />
        <BaseSelect v-model="riesgo" etiqueta="Riesgo base" limpiable :opciones="[{ valor: 'Critico', etiqueta: 'Crítico' }, { valor: 'Alto', etiqueta: 'Alto' }, { valor: 'Medio', etiqueta: 'Medio' }, { valor: 'Bajo', etiqueta: 'Bajo' }]" placeholder="Todos los riesgos" />
      </template>
    </FilterBar>

    <div v-if="cargando" class="ve-rejilla" aria-hidden="true"><div v-for="n in 6" :key="n" class="ve-esqueleto"></div></div>
    <EmptyState
      v-else-if="!filtradas.length"
      icono="ti-virus-off"
      :titulo="enfermedades.length ? 'Ninguna enfermedad coincide' : 'Todavía no hay enfermedades'"
      :texto="enfermedades.length ? 'Prueba con otra palabra o quita los filtros.' : 'Registra la primera para poder corregir diagnósticos.'"
    />
    <div v-else class="ve-rejilla">
      <EnfermedadTarjeta v-for="e in filtradas" :key="e.id" :enfermedad="e" :acciones="acciones(e)" :resaltada="resaltada === e.id" @ver="abrirDetalle" @accion="alAccion" />
    </div>

    <EnfermedadDetailDrawer
      v-model="detalleAbierto"
      :enfermedad="detalle"
      :cargando="cargandoDetalle"
      :puede-gestionar="puedeGestionar"
      @editar="abrirEditar"
      @cambiar-estado="pedirCambioEstado"
      @productos="abrirProductos"
    />

    <EnfermedadFormDrawer v-model="formAbierto" :enfermedad="editar" :guardando="guardando" :errores-servidor="erroresServidor" :error-general="errorGeneral" @guardar="guardar" />

    <EnfermedadProductosDrawer v-model="productosAbierto" :enfermedad="paraProductos" @cambio="cargar" />

    <ConfirmDialog
      v-model="confirmarAbierto"
      :titulo="`¿Desactivar ${porDesactivar?.nombre_comun || ''}?`"
      texto-confirmar="Sí, desactivar"
      texto-cargando="Desactivando…"
      :cargando="cambiandoEstado"
      @confirmar="cambiarEstado(porDesactivar)"
    >
      Ya no se podrá elegir al corregir un diagnóstico. Sus diagnósticos y alertas anteriores no cambian, y se puede volver a activar.
    </ConfirmDialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import FilterBar from '@/components/ui/FilterBar.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import EnfermedadTarjeta from '@/components/enfermedades/EnfermedadTarjeta.vue';
import EnfermedadDetailDrawer from '@/components/enfermedades/EnfermedadDetailDrawer.vue';
import EnfermedadFormDrawer from '@/components/enfermedades/EnfermedadFormDrawer.vue';
import EnfermedadProductosDrawer from '@/components/enfermedades/EnfermedadProductosDrawer.vue';
import enfermedadService from '@/services/modules/enfermedadService';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { normalizeList } from '@/utils/datos';
import { numero } from '@/utils/formato';
import { CODIGOS_CNN } from '@/config/referenciasEnfermedades';
import { tienePermiso, usuarioGuardado } from '@/utils/permisos';

const route = useRoute();
const toast = useToast();
const puedeGestionar = tienePermiso(usuarioGuardado(), 'gestionar_enfermedades');

const enfermedades = ref([]);
const cargando = ref(true);
const errorPagina = ref('');
const busqueda = ref(String(route.query.buscar || ''));
const filtro = ref('todas');
const tipo = ref(null);
const riesgo = ref(null);
const resaltada = ref(null);

const PESO_RIESGO = { Critico: 4, 'Crítico': 4, Alto: 3, Medio: 2, Bajo: 1 };

async function cargar() {
  try {
    const { data } = await enfermedadService.listar();

    // Primero las 3 clases de la CNN; luego por riesgo y por nombre.
    enfermedades.value = normalizeList(data).sort(
      (a, b) =>
        Number(CODIGOS_CNN.includes(b.codigo_enfermedad)) - Number(CODIGOS_CNN.includes(a.codigo_enfermedad)) ||
        (PESO_RIESGO[b.nivel_riesgo_base] || 0) - (PESO_RIESGO[a.nivel_riesgo_base] || 0) ||
        a.nombre_comun.localeCompare(b.nombre_comun, 'es')
    );
  } catch (e) {
    errorPagina.value = obtenerMensajeError(e, 'No se pudieron cargar las enfermedades. Revisa tu conexión e intenta de nuevo.');
  } finally {
    cargando.value = false;
  }
}

onMounted(cargar);
watch(() => route.query.buscar, (q) => (busqueda.value = String(q || '')));

const activas = computed(() => enfermedades.value.filter((e) => e.activo));
const resumen = computed(() =>
  cargando.value ? '' : `${numero(enfermedades.value.length, { decimales: 0 })} en el catálogo · ${numero(activas.value.length, { decimales: 0 })} activas · 3 las reconoce la CNN`
);

const pildoras = computed(() => [
  { valor: 'todas', etiqueta: 'Todas', conteo: enfermedades.value.length },
  { valor: 'activas', etiqueta: 'Activas', conteo: activas.value.length },
  { valor: 'inactivas', etiqueta: 'Inactivas', conteo: enfermedades.value.length - activas.value.length },
  { valor: 'cnn', etiqueta: 'Las detecta la CNN', conteo: enfermedades.value.filter((e) => CODIGOS_CNN.includes(e.codigo_enfermedad)).length },
  { valor: 'sin_productos', etiqueta: 'Sin productos', conteo: enfermedades.value.filter((e) => !(e.productos_recomendados || []).length).length },
]);

const sinTildes = (t) => String(t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

const filtradas = computed(() => {
  const q = sinTildes(busqueda.value).trim();

  return enfermedades.value.filter((e) => {
    if (q && !sinTildes([e.nombre_comun, e.nombre_cientifico, e.codigo_enfermedad].join(' ')).includes(q)) return false;
    if (filtro.value === 'activas' && !e.activo) return false;
    if (filtro.value === 'inactivas' && e.activo) return false;
    if (filtro.value === 'cnn' && !CODIGOS_CNN.includes(e.codigo_enfermedad)) return false;
    if (filtro.value === 'sin_productos' && (e.productos_recomendados || []).length) return false;
    if (tipo.value && e.tipo !== tipo.value) return false;
    if (riesgo.value && (e.nivel_riesgo_base === 'Crítico' ? 'Critico' : e.nivel_riesgo_base) !== riesgo.value) return false;

    return true;
  });
});

function resaltar(id) {
  resaltada.value = id;
  setTimeout(() => (resaltada.value = null), 2200);
}

const acciones = (e) =>
  puedeGestionar
    ? [
        { id: 'editar', etiqueta: 'Editar', icono: 'ti-pencil' },
        { id: 'productos', etiqueta: 'Productos recomendados', icono: 'ti-package' },
        e.activo ? { id: 'desactivar', etiqueta: 'Desactivar', icono: 'ti-circle-off', peligro: true } : { id: 'activar', etiqueta: 'Activar', icono: 'ti-circle-check' },
      ]
    : [];

function alAccion({ id, fila }) {
  if (id === 'editar') abrirEditar(fila);
  else if (id === 'productos') abrirProductos(fila);
  else pedirCambioEstado(fila);
}

// ---------- detalle
const detalleAbierto = ref(false);
const detalle = ref(null);
const cargandoDetalle = ref(false);

async function abrirDetalle(e) {
  detalle.value = e;
  detalleAbierto.value = true;
  cargandoDetalle.value = true;

  try {
    detalle.value = (await enfermedadService.obtener(e.id)).data;
  } catch (err) {
    toast.error(obtenerMensajeError(err, 'No se pudo cargar el detalle.'));
  } finally {
    cargandoDetalle.value = false;
  }
}

// ---------- crear / editar
const formAbierto = ref(false);
const editar = ref(null);
const guardando = ref(false);
const erroresServidor = ref({});
const errorGeneral = ref('');

function abrirCrear() {
  editar.value = null;
  erroresServidor.value = {};
  errorGeneral.value = '';
  formAbierto.value = true;
}

function abrirEditar(e) {
  editar.value = e;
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
    const { data } = editar.value ? await enfermedadService.actualizar(editar.value.id, payload) : await enfermedadService.crear(payload);

    await cargar();
    formAbierto.value = false;
    resaltar(data?.id ?? editar.value?.id);
    toast.exito(`Enfermedad «${payload.nombre_comun}» ${editar.value ? 'actualizada' : 'creada'}`);
  } catch (e) {
    const errores = e?.response?.data?.errors;

    if (errores) {
      erroresServidor.value = Object.fromEntries(Object.entries(errores).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v]));
      errorGeneral.value = 'Revisa los campos marcados en rojo.';
    } else {
      errorGeneral.value = obtenerMensajeError(e, 'No se pudo guardar la enfermedad.');
    }
  } finally {
    guardando.value = false;
  }
}

// ---------- productos
const productosAbierto = ref(false);
const paraProductos = ref(null);

function abrirProductos(e) {
  paraProductos.value = e;
  detalleAbierto.value = false;
  productosAbierto.value = true;
}

// ---------- activar / desactivar
const confirmarAbierto = ref(false);
const porDesactivar = ref(null);
const cambiandoEstado = ref(false);

function pedirCambioEstado(e) {
  detalleAbierto.value = false;

  if (!e.activo) return cambiarEstado(e);

  porDesactivar.value = e;
  confirmarAbierto.value = true;
}

async function cambiarEstado(e) {
  if (cambiandoEstado.value || !e) return;

  cambiandoEstado.value = true;

  try {
    await enfermedadService.cambiarEstado(e.id);
    await cargar();
    resaltar(e.id);
    toast.exito(`«${e.nombre_comun}» ${e.activo ? 'desactivada' : 'activada'}`);
  } catch (err) {
    toast.error(obtenerMensajeError(err, 'No se pudo cambiar el estado.'));
  } finally {
    cambiandoEstado.value = false;
    confirmarAbierto.value = false;
  }
}
</script>

<style scoped>
.ve-rejilla {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(300px, 100%), 1fr));
  gap: 14px;
}

.ve-esqueleto {
  height: 230px;
  border-radius: 18px;
  background: var(--f-eef2f6);
}

@media (max-width: 639px) {
  .ve-rejilla {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
