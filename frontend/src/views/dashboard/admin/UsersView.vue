<template>
  <div class="pagina us">
    <PageHeader titulo="Usuarios" :migas="[{ texto: 'Administración' }, { texto: 'Usuarios' }]" resumen="Cuentas del personal con su rol. Nadie puede desactivarse ni cambiarse el rol a sí mismo.">
      <BaseButton icono="ti-user-plus" @click="abrirFormulario(null)">Nuevo usuario</BaseButton>
    </PageHeader>

    <div class="us__kpis">
      <KpiCard etiqueta="Usuarios activos" :valor="cargandoResumen ? '…' : numero(resumen.activos, { decimales: 0 })" :contexto="resumen.inactivos ? `${numero(resumen.inactivos, { decimales: 0 })} inactivos` : 'Ninguno inactivo'" icono="ti-users" />
      <div class="us__roles">
        <span class="us__roles-tit">Activos por rol</span>
        <ul v-if="!cargandoResumen">
          <li v-for="r in resumen.por_rol" :key="r.rol"><span>{{ r.rol }}</span><strong>{{ numero(r.total, { decimales: 0 }) }}</strong></li>
        </ul>
        <span v-else>…</span>
      </div>
      <KpiCard
        etiqueta="Sin rostro registrado"
        :valor="cargandoResumen ? '…' : numero(resumen.sin_rostro, { decimales: 0 })"
        contexto="Inician sesión solo con código OTP"
        icono="ti-face-id"
        :alerta="resumen.sin_rostro > 0"
      />
    </div>

    <p v-if="error" class="us__error" role="alert">
      <i class="ti ti-alert-circle" aria-hidden="true"></i>{{ error }}
      <BaseButton variante="fantasma" icono="ti-refresh" @click="cargar">Reintentar</BaseButton>
    </p>

    <FilterBar v-model:busqueda="busqueda" v-model:activo="filtro" placeholder="Buscar por nombre, correo, CI, cargo u oficina…" :filtros="FILTROS">
      <template #mas>
        <BaseSelect v-model="filtroRol" variante="filtro" aria-label="Filtrar por rol" placeholder="Todos los roles" vacio="Todos los roles" valor-vacio="" :opciones="roles.map((r) => ({ valor: r.id, etiqueta: r.nombre }))" />
        <BaseButton variante="secundario" icono="ti-file-spreadsheet" :cargando="exportando === 'excel'" :disabled="Boolean(exportando)" @click="exportar('excel')">Excel</BaseButton>
        <BaseButton variante="secundario" icono="ti-file-type-pdf" :cargando="exportando === 'pdf'" :disabled="Boolean(exportando)" @click="exportar('pdf')">PDF</BaseButton>
      </template>
    </FilterBar>

    <DataTable
      :columnas="COLUMNAS"
      :filas="usuarios"
      :cargando="cargando"
      :pagina="pagina"
      :por-pagina="POR_PAGINA"
      :total="total"
      :acciones="accionesDe"
      :resaltar-id="resaltar"
      vacio-titulo="Sin usuarios"
      vacio-texto="No hay usuarios con esos filtros."
      vacio-icono="ti-users"
      @ver="abrirDetalle"
      @accion="alAccion"
      @cambiar-pagina="cambiarPagina"
    >
      <template #celda-name="{ fila }">
        <span class="us__persona">
          <span class="us__avatar" aria-hidden="true">{{ iniciales(fila) }}</span>
          <span class="us__texto">
            <strong>{{ nombre(fila) }}<span v-if="esYo(fila)" class="us__yo"> (tú)</span></strong>
            <span class="us__sec">{{ fila.email }}</span>
          </span>
        </span>
      </template>
      <template #celda-rol="{ fila }"><StatusBadge :texto="fila.rol?.nombre || 'Sin rol'" tono="gris" /></template>
      <template #celda-cargo="{ fila }">
        {{ fila.cargo || 'Sin cargo' }}
        <span class="us__sec">{{ fila.oficina_regional || fila.area || 'Sin oficina' }}</span>
      </template>
      <template #celda-rostro="{ fila }">
        <span :class="fila.tiene_rostro ? 'us__ok' : 'us__sec'"><i :class="['ti', fila.tiene_rostro ? 'ti-face-id' : 'ti-face-id-error']" aria-hidden="true"></i> {{ fila.tiene_rostro ? 'Registrado' : 'Sin registrar' }}</span>
      </template>
      <template #celda-estado="{ fila }"><StatusBadge :texto="fila.activo ? 'Activo' : 'Inactivo'" :tono="fila.activo ? 'verde' : 'rojo'" /></template>
    </DataTable>

    <DetailDrawer v-model="detalleAbierto" :titulo="detalle ? nombre(detalle) : 'Usuario'" :subtitulo="detalle?.email || ''">
      <template #estado>
        <StatusBadge v-if="detalle" :texto="detalle.activo ? 'Activo' : 'Inactivo'" :tono="detalle.activo ? 'verde' : 'rojo'" />
        <StatusBadge v-if="detalle" :texto="detalle.rol?.nombre || 'Sin rol'" tono="gris" />
      </template>
      <template #encabezado>
        <BaseButton v-if="detalle && !intocable(detalle)" variante="secundario" icono="ti-pencil" @click="editarDesdeDetalle">Editar</BaseButton>
      </template>
      <template v-if="detalle">
        <DetailBlock v-for="b in bloquesDetalle" :key="b.titulo" :titulo="b.titulo" :datos="b.datos" />
        <p v-if="intocable(detalle)" class="us__confirm">Solo un Superadmin puede editar usuarios con rol Superadmin.</p>
      </template>
    </DetailDrawer>

    <UsuarioFormDrawer v-model="formulario" :usuario="editando" :roles="roles" @guardado="alGuardar" />

    <ConfirmDialog
      v-model="confirmar"
      :titulo="objetivo ? `${objetivo.activo ? '¿Desactivar' : '¿Activar'} a ${nombre(objetivo)}?` : 'Confirmar'"
      :texto-confirmar="objetivo?.activo ? 'Sí, desactivar' : 'Sí, activar'"
      :peligro="Boolean(objetivo?.activo)"
      :cargando="trabajando"
      @confirmar="cambiarEstado"
    >
      <p class="us__confirm">{{ objetivo?.activo ? 'No podrá iniciar sesión y se cerrarán sus sesiones abiertas. Su historial se conserva.' : 'Podrá volver a iniciar sesión con su rol actual.' }}</p>
      <p v-if="errorAccion" class="us__error-dialogo" role="alert">{{ errorAccion }}</p>
    </ConfirmDialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import KpiCard from '@/components/ui/KpiCard.vue';
import FilterBar from '@/components/ui/FilterBar.vue';
import DataTable from '@/components/ui/DataTable.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import DetailDrawer from '@/components/ui/DetailDrawer.vue';
import DetailBlock from '@/components/ui/DetailBlock.vue';
import UsuarioFormDrawer from '@/components/usuarios/UsuarioFormDrawer.vue';
import usuarioService from '@/services/modules/usuarioService';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { normalizeList } from '@/utils/datos';
import { numero } from '@/utils/formato';
import { obtenerRolNombre, usuarioGuardado } from '@/utils/permisos';

const POR_PAGINA = 15;
const COLUMNAS = [
  { clave: 'name', titulo: 'Usuario' },
  { clave: 'rol', titulo: 'Rol', ancho: '170px' },
  { clave: 'cargo', titulo: 'Cargo u oficina', ancho: '200px' },
  { clave: 'rostro', titulo: 'Rostro', ancho: '140px' },
  { clave: 'estado', titulo: 'Estado', ancho: '110px' },
];
const FILTROS = [
  { valor: '', etiqueta: 'Todos' },
  { valor: 'activos', etiqueta: 'Activos' },
  { valor: 'inactivos', etiqueta: 'Inactivos' },
  { valor: 'sin_rostro', etiqueta: 'Sin rostro' },
];

const toast = useToast();
const yo = usuarioGuardado();
const soySuperadmin = obtenerRolNombre(yo) === 'Superadmin';

const usuarios = ref([]);
const total = ref(0);
const pagina = ref(1);
const cargando = ref(true);
const error = ref('');
const busqueda = ref('');
const filtro = ref('');
const filtroRol = ref('');
const roles = ref([]);
const resaltar = ref(null);
const exportando = ref('');

const resumen = ref({ activos: 0, inactivos: 0, sin_rostro: 0, por_rol: [] });
const cargandoResumen = ref(true);

const formulario = ref(false);
const editando = ref(null);

const detalleAbierto = ref(false);
const detalle = ref(null);

const confirmar = ref(false);
const objetivo = ref(null);
const trabajando = ref(false);
const errorAccion = ref('');

const nombre = (u) => [u?.name, u?.paterno, u?.materno].filter(Boolean).join(' ') || u?.email || 'Usuario';
const iniciales = (u) => ((u?.name?.[0] || '') + (u?.paterno?.[0] || '')).toUpperCase() || '?';
const esYo = (u) => Number(u?.id) === Number(yo?.id);

// Un administrador no puede editar ni (des)activar a un Superadmin (el backend también lo impide).
const intocable = (u) => u?.rol?.nombre === 'Superadmin' && !soySuperadmin;

function accionesDe(u) {
  if (intocable(u)) return [];

  const lista = [{ id: 'editar', etiqueta: 'Editar', icono: 'ti-pencil' }];

  if (!esYo(u)) lista.push(u.activo ? { id: 'estado', etiqueta: 'Desactivar', icono: 'ti-user-off', peligro: true } : { id: 'estado', etiqueta: 'Activar', icono: 'ti-user-check' });

  return lista;
}

const parametros = computed(() => {
  const p = { page: pagina.value, per_page: POR_PAGINA };
  const texto = busqueda.value.trim();

  if (texto) p.buscar = texto.slice(0, 80);
  if (filtro.value === 'activos') p.activo = 1;
  if (filtro.value === 'inactivos') p.activo = 0;
  if (filtro.value === 'sin_rostro') Object.assign(p, { rostro: 'sin', activo: 1 });
  if (filtroRol.value) p.id_rol = filtroRol.value;

  return p;
});

async function cargar() {
  cargando.value = true;
  error.value = '';

  try {
    const { data } = await usuarioService.listar(parametros.value);

    usuarios.value = normalizeList(data);
    total.value = Number(data?.total ?? usuarios.value.length);
  } catch (e) {
    error.value = obtenerMensajeError(e, 'No se pudieron cargar los usuarios.');
    usuarios.value = [];
    total.value = 0;
  } finally {
    cargando.value = false;
  }
}

async function cargarResumen() {
  cargandoResumen.value = true;

  try {
    const { data } = await usuarioService.resumen();

    resumen.value = data;
  } catch {
    // Indicadores informativos: la lista sigue disponible.
  } finally {
    cargandoResumen.value = false;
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

watch([filtro, filtroRol], () => {
  pagina.value = 1;
  cargar();
});

const SEXO = { M: 'Masculino', F: 'Femenino' };

const bloquesDetalle = computed(() => {
  const u = detalle.value;

  if (!u) return [];

  return [
    {
      titulo: 'Datos personales',
      datos: [
        { etiqueta: 'Carnet de identidad', valor: [u.ci, u.ci_extension].filter(Boolean).join(' ') },
        { etiqueta: 'Sexo', valor: SEXO[u.sexo] || u.sexo },
        { etiqueta: 'Celular', valor: u.celular },
        { etiqueta: 'Correo', valor: u.email },
      ],
    },
    {
      titulo: 'Trabajo',
      datos: [
        { etiqueta: 'Rol', valor: u.rol?.nombre },
        { etiqueta: 'Cargo', valor: u.cargo },
        { etiqueta: 'Área o unidad', valor: u.area },
        { etiqueta: 'Oficina regional', valor: u.oficina_regional },
      ],
    },
    {
      titulo: 'Acceso',
      datos: [
        { etiqueta: 'Estado', valor: u.activo ? 'Activo' : 'Inactivo' },
        { etiqueta: 'Inicio con rostro', valor: u.tiene_rostro ? 'Registrado' : 'Sin registrar' },
      ],
    },
  ];
});

function abrirDetalle(u) {
  detalle.value = u;
  detalleAbierto.value = true;
}

function editarDesdeDetalle() {
  detalleAbierto.value = false;
  abrirFormulario(detalle.value);
}

function abrirFormulario(u) {
  if (u && intocable(u)) {
    toast.info('Solo un Superadmin puede editar usuarios con rol Superadmin.');

    return;
  }

  editando.value = u;
  formulario.value = true;
}

function alAccion({ id, fila }) {
  if (id === 'editar') abrirFormulario(fila);

  if (id === 'estado') {
    objetivo.value = fila;
    errorAccion.value = '';
    confirmar.value = true;
  }
}

async function alGuardar({ usuario, modo }) {
  toast.exito(modo === 'crear' ? 'Usuario creado.' : 'Cambios guardados.');
  resaltar.value = usuario?.id ?? null;
  await Promise.all([cargar(), cargarResumen()]);
}

async function cambiarEstado() {
  if (!objetivo.value || trabajando.value) return;

  trabajando.value = true;
  errorAccion.value = '';

  try {
    if (objetivo.value.activo) await usuarioService.desactivar(objetivo.value.id);
    else await usuarioService.activar(objetivo.value.id);

    toast.exito(`${nombre(objetivo.value)} ${objetivo.value.activo ? 'quedó inactivo' : 'quedó activo'}.`);
    confirmar.value = false;
    await Promise.all([cargar(), cargarResumen()]);
  } catch (e) {
    errorAccion.value = obtenerMensajeError(e, 'No se pudo cambiar el estado del usuario.');
  } finally {
    trabajando.value = false;
  }
}

async function exportar(tipo) {
  exportando.value = tipo;

  try {
    const { data } = await usuarioService.listar({ ...parametros.value, todos: true, page: undefined, per_page: undefined });
    const lista = normalizeList(data);
    const filtros = [FILTROS.find((f) => f.valor === filtro.value)?.etiqueta, roles.value.find((r) => r.id === filtroRol.value)?.nombre, busqueda.value.trim() && `«${busqueda.value.trim()}»`].filter(Boolean).join(' · ');
    const modulo = await import('@/utils/exportarUsuarios');

    if (tipo === 'pdf') await modulo.exportarUsuariosPdf(lista, yo, filtros);
    else await modulo.exportarUsuariosExcel(lista, yo, filtros);
  } catch (e) {
    toast.error(obtenerMensajeError(e, 'No se pudo exportar la lista.'));
  } finally {
    exportando.value = '';
  }
}

onMounted(async () => {
  try {
    const { data } = await usuarioService.roles();

    roles.value = normalizeList(data);
  } catch {
    roles.value = [];
  }

  await Promise.all([cargar(), cargarResumen()]);
});
</script>

<style scoped>
.us { display: grid; gap: 16px; }
.us__kpis { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
.us__roles { background: var(--f-fff); border-radius: 20px; padding: 16px 18px; box-shadow: var(--s-44); display: grid; gap: 8px; align-content: start; min-width: 0; }
.us__roles-tit { font-size: 13px; color: var(--t-4a6070); font-weight: 600; }
.us__roles ul { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 4px 14px; }
.us__roles li { display: flex; justify-content: space-between; gap: 8px; font-size: 13px; color: var(--t-111827); min-width: 0; }
.us__roles li span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.us__persona { display: flex; align-items: center; gap: 10px; min-width: 0; }
.us__avatar { flex: 0 0 36px; width: 36px; height: 36px; border-radius: 50%; display: grid; place-items: center; background: var(--f-a8e6c6); color: var(--t-fijo-0d3d2b); font-weight: 800; font-size: 13px; }
.us__texto { display: grid; min-width: 0; }
.us__texto strong { overflow-wrap: anywhere; }
.us__yo { color: var(--t-4a6070); font-weight: 500; }
.us__sec { display: block; font-size: 12px; color: var(--t-4a6070); overflow-wrap: anywhere; }
.us__ok { color: var(--t-1a5c3e); font-weight: 600; }
.us__error { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0; padding: 10px 14px; border-radius: 14px; background: var(--f-fef2f2); color: var(--t-b91c1c); }
.us__confirm { margin: 0; }
.us__error-dialogo { margin: 10px 0 0; color: var(--t-b91c1c); font-size: 13px; }
@media (max-width: 1000px) { .us__kpis { grid-template-columns: minmax(0, 1fr); } }
</style>
