<template>
  <div class="pagina rp">
    <PageHeader titulo="Reportes" :migas="[{ texto: 'Reportes' }]" resumen="Elige un reporte, ajusta las fechas y descárgalo en PDF o Excel. La vista previa muestra lo mismo que el PDF." />

    <EmptyState
      v-if="!disponibles.length"
      icono="ti-lock"
      titulo="Sin reportes disponibles"
      texto="Tu rol no tiene permiso para generar reportes. Pide acceso al administrador."
    />

    <div v-else class="rp__cuerpo">
      <!-- En celular: un selector agrupado en lugar de las tarjetas -->
      <div class="rp__selector-movil">
        <BaseSelect :model-value="actual.id" etiqueta="Reporte" :opciones="opcionesReporte" @update:model-value="(id) => elegir(disponibles.find((r) => r.id === id) || actual)" />
      </div>

      <!-- CATÁLOGO -->
      <nav class="rp__catalogo" aria-label="Reportes disponibles">
        <section v-for="g in gruposVisibles" :key="g.id" class="rp__grupo">
          <h2><i :class="['ti', g.icono]" aria-hidden="true"></i>{{ g.titulo }}</h2>
          <button
            v-for="r in disponibles.filter((x) => x.grupo === g.id)"
            :key="r.id"
            type="button"
            class="rp__tarjeta"
            :class="{ 'rp__tarjeta--activa': r.id === actual.id }"
            :aria-pressed="r.id === actual.id"
            @click="elegir(r)"
          >
            <strong>{{ r.titulo }}</strong>
            <span>{{ r.descripcion }}</span>
          </button>
        </section>
      </nav>

      <div class="rp__der">
        <!-- FILTROS -->
        <section class="rp__filtros" aria-label="Filtros del reporte">
          <div v-if="!actual.sinFechas" class="rp__fechas">
            <BaseDate v-model="filtros.desde" etiqueta="Desde" :max="hoy" />
            <BaseDate v-model="filtros.hasta" etiqueta="Hasta" :max="hoy" />
            <div class="rp__atajos" role="group" aria-label="Atajos de fechas">
              <button type="button" class="rp__pildora" :class="{ 'rp__pildora--activa': atajo === 'mes' }" @click="aplicarAtajo('mes')">Este mes</button>
              <button type="button" class="rp__pildora" :class="{ 'rp__pildora--activa': atajo === 'campana' }" @click="aplicarAtajo('campana')">Campaña {{ campana.etiqueta }}</button>
              <button type="button" class="rp__pildora" :class="{ 'rp__pildora--activa': atajo === 'todo' }" @click="aplicarAtajo('todo')">Todo</button>
            </div>
          </div>
          <p v-else class="rp__nota"><i class="ti ti-info-circle" aria-hidden="true"></i>Este reporte muestra la situación de hoy: no usa fechas.</p>

          <div v-if="actual.filtros.length" class="rp__propios">
            <BaseSelect
              v-for="f in actual.filtros"
              :key="f"
              v-model="filtros[f]"
              variante="filtro"
              :etiqueta="ETIQUETA_FILTRO[f]"
              :placeholder="`Todos`"
              :opciones="opcionesDe(f)"
              :cargando="cargandoCatalogos && !OPCIONES_FIJAS[f]"
              valor-vacio=""
              vacio="Todos"
            />
          </div>

          <p v-if="errorFechas" class="rp__error" role="alert">{{ errorFechas }}</p>

          <div class="rp__botones">
            <BaseButton variante="secundario" icono="ti-file-spreadsheet" :cargando="descargando === 'xlsx'" :disabled="Boolean(errorFechas) || Boolean(descargando)" @click="descargar('xlsx')">Excel</BaseButton>
            <BaseButton icono="ti-file-type-pdf" :cargando="descargando === 'pdf'" :disabled="Boolean(errorFechas) || Boolean(descargando)" @click="descargar('pdf')">Descargar PDF</BaseButton>
          </div>
        </section>

        <!-- VISTA PREVIA TIPO DOCUMENTO -->
        <article class="rp__doc" aria-label="Vista previa del reporte" :aria-busy="cargando">
          <header class="rp__doc-cab">
            <h2>{{ reporte?.titulo || actual.titulo }}</h2>
            <p>Fundación PROINPA · {{ periodo }}</p>
          </header>

          <p v-if="error" class="rp__error" role="alert">
            {{ error }}
            <BaseButton variante="fantasma" icono="ti-refresh" @click="cargar">Reintentar</BaseButton>
          </p>

          <template v-else-if="cargando">
            <div class="rp__esq rp__esq--kpi" aria-hidden="true"></div>
            <div class="rp__esq" aria-hidden="true"></div>
            <p class="ui-sr">Cargando vista previa…</p>
          </template>

          <template v-else-if="reporte">
            <dl class="rp__kpis">
              <div v-for="k in kpis" :key="k.clave">
                <dt>{{ k.etiqueta }}</dt>
                <dd>{{ k.valor }}</dd>
              </div>
            </dl>

            <div v-if="filas.length" class="rp__tabla-caja">
              <table class="rp__tabla">
                <thead>
                  <tr><th v-for="c in reporte.columnas" :key="c" scope="col">{{ c }}</th></tr>
                </thead>
                <tbody>
                  <tr v-for="(fila, i) in filasVista" :key="i">
                    <td v-for="(v, k) in fila" :key="k" :class="{ 'rp__num': typeof v === 'number' }">{{ celda(k, v) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
            <EmptyState v-else icono="ti-file-search" titulo="Sin datos para este periodo" texto="Prueba con otras fechas o quita algún filtro." />

            <p v-if="filas.length > MAX_VISTA" class="rp__nota">
              La vista previa muestra {{ numero(MAX_VISTA, { decimales: 0 }) }} de {{ numero(filas.length, { decimales: 0 }) }} filas. El Excel incluye todas.
            </p>
          </template>
        </article>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDate from '@/components/ui/BaseDate.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import reporteService from '@/services/modules/reporteService';
import reporteFitosanitarioService from '@/services/modules/reporteFitosanitarioService';
import productorService from '@/services/modules/productorService';
import productoService from '@/services/modules/productoService';
import almacenService from '@/services/modules/almacenService';
import enfermedadService from '@/services/modules/enfermedadService';
import usuarioService from '@/services/modules/usuarioService';
import { descargarBlob } from '@/services/api';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { usuarioGuardado } from '@/utils/permisos';
import { normalizeList } from '@/utils/datos';
import { bolivianos, fecha, numero } from '@/utils/formato';
import { hoyIso } from '@/utils/fechas';
import { campanaDe } from '@/utils/campana';
import { opcionAlmacen, opcionEnfermedad, opcionProducto, opcionProductor, opcionTecnico } from '@/utils/opcionesSelect';
import {
  ETIQUETA_FILTRO, GRUPOS, OPCIONES_FIJAS, errorRango, esMonto, esteMes, etiquetaResumen, gruposPermitidos, nombreArchivo, parametros, reportesPermitidos,
} from '@/utils/reportes';

const MAX_VISTA = 100;

const route = useRoute();
const router = useRouter();
const toast = useToast();
const usuario = usuarioGuardado();
const hoy = hoyIso();
const campana = campanaDe(hoy);

const disponibles = reportesPermitidos(usuario);
const permitidos = gruposPermitidos(usuario);
const gruposVisibles = GRUPOS.filter((g) => permitidos[g.id]);

const actual = ref(disponibles.find((r) => r.id === route.query.reporte) || disponibles[0] || { id: '', filtros: [], grupo: '' });
const filtros = reactive({ desde: esteMes(hoy).desde, hasta: hoy });
const atajo = ref('mes');

const reporte = ref(null);
const cargando = ref(false);
const error = ref('');
const descargando = ref('');

const catalogos = reactive({ productor: [], tecnico: [], enfermedad: [], producto: [], almacen: [] });
const cargandoCatalogos = ref(true);

// Valores de catálogo del backend sin guion bajo y con tilde («Muy_severa», «Critico»).
const legible = (v) => String(v ?? '—').replace(/_/g, ' ').replace(/\bCritico\b/g, 'Crítico');

const opcionesReporte = disponibles.map((r) => ({ valor: r.id, etiqueta: r.titulo, detalle: r.descripcion, grupo: GRUPOS.find((g) => g.id === r.grupo)?.titulo }));

const errorFechas = computed(() => (actual.value.sinFechas ? '' : errorRango(filtros.desde, filtros.hasta)));

const periodo = computed(() => {
  if (actual.value.sinFechas) return `Situación al ${fecha(hoy)}`;
  if (filtros.desde && filtros.hasta) return `del ${fecha(filtros.desde)} al ${fecha(filtros.hasta)}`;
  if (filtros.desde) return `desde el ${fecha(filtros.desde)}`;
  if (filtros.hasta) return `hasta el ${fecha(filtros.hasta)}`;

  return 'todo el periodo';
});

const filas = computed(() => reporte.value?.filas || []);
const filasVista = computed(() => filas.value.slice(0, MAX_VISTA));

const kpis = computed(() =>
  Object.entries(reporte.value?.resumen || {}).map(([clave, v]) => ({
    clave,
    etiqueta: etiquetaResumen(clave),
    valor: typeof v === 'number' ? (esMonto(clave) ? bolivianos(v) : numero(v, { decimales: Number.isInteger(v) ? 0 : 2 })) : legible(v),
  })),
);

// Números en formato boliviano; los montos con «Bs». Textos y fechas tal cual vienen del backend.
function celda(clave, v) {
  if (v === null || v === undefined || v === '') return '—';

  if (typeof v === 'number') return esMonto(clave) || /precio|costo/.test(String(clave)) ? bolivianos(v) : numero(v, { decimales: Number.isInteger(v) ? 0 : 3 });

  return legible(v);
}

function opcionesDe(f) {
  if (OPCIONES_FIJAS[f]) return OPCIONES_FIJAS[f];

  const fn = { productor: opcionProductor, tecnico: opcionTecnico, enfermedad: opcionEnfermedad, producto: opcionProducto, almacen: opcionAlmacen }[f];

  return fn ? catalogos[f].map((x) => fn(x)) : [];
}

function aplicarAtajo(tipo) {
  atajo.value = tipo;

  if (tipo === 'mes') Object.assign(filtros, esteMes(hoy));
  if (tipo === 'campana') Object.assign(filtros, { desde: campana.desde, hasta: campana.hasta < hoy ? campana.hasta : hoy });
  if (tipo === 'todo') Object.assign(filtros, { desde: '', hasta: '' });
}

function elegir(r) {
  actual.value = r;
  router.replace({ query: { ...route.query, reporte: r.id } });
}

const servicio = () => (actual.value.grupo === 'sanidad' ? reporteFitosanitarioService : reporteService);

let pedido = 0;

async function cargar() {
  if (!actual.value.id || errorFechas.value) return;

  const n = ++pedido;

  cargando.value = true;
  error.value = '';

  try {
    const { data } = await servicio().preview(parametros(actual.value, filtros));

    if (n === pedido) reporte.value = data;
  } catch (e) {
    if (n === pedido) {
      error.value = obtenerMensajeError(e, 'No se pudo generar la vista previa.');
      reporte.value = null;
    }
  } finally {
    if (n === pedido) cargando.value = false;
  }
}

async function descargar(ext) {
  if (errorFechas.value || descargando.value) return;

  descargando.value = ext;

  try {
    const p = parametros(actual.value, filtros);
    const { data } = ext === 'pdf' ? await servicio().pdf(p) : await servicio().excel(p);
    const tipo = ext === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    descargarBlob(data, nombreArchivo(reporte.value?.titulo || actual.value.titulo, ext, hoy), tipo);
    toast.exito(ext === 'pdf' ? 'PDF descargado.' : 'Excel descargado.');
  } catch (e) {
    toast.error(obtenerMensajeError(e, 'No se pudo descargar el reporte.'));
  } finally {
    descargando.value = '';
  }
}

// Los campos de fecha también se pueden escribir: si cambian a mano, ningún atajo queda marcado.
watch(() => [filtros.desde, filtros.hasta], ([d, h]) => {
  const m = esteMes(hoy);

  if (d === m.desde && h === m.hasta) atajo.value = 'mes';
  else if (d === campana.desde && (h === campana.hasta || h === hoy)) atajo.value = 'campana';
  else if (!d && !h) atajo.value = 'todo';
  else atajo.value = '';
});

let espera = null;

watch(
  () => [actual.value.id, filtros.desde, filtros.hasta, ...Object.keys(ETIQUETA_FILTRO).map((k) => filtros[k])],
  () => {
    clearTimeout(espera);
    espera = setTimeout(cargar, 250);
  },
);

async function cargarCatalogos() {
  const necesita = new Set(disponibles.flatMap((r) => r.filtros));
  const tareas = [];
  const poner = (clave, promesa) => tareas.push(promesa.then(({ data }) => { catalogos[clave] = normalizeList(data); }).catch(() => {}));

  if (necesita.has('productor')) poner('productor', productorService.listar({ todos: true }));
  if (necesita.has('tecnico')) poner('tecnico', usuarioService.listarTecnicosInspeccion());
  if (necesita.has('enfermedad')) poner('enfermedad', enfermedadService.listar({ activo: true, todos: true }));
  if (necesita.has('producto')) poner('producto', productoService.listar({ todos: true }));
  if (necesita.has('almacen')) poner('almacen', almacenService.listar({ todos: true }));

  await Promise.all(tareas);
  cargandoCatalogos.value = false;
}

onMounted(() => {
  cargarCatalogos();
  cargar();
});
</script>

<style scoped>
.rp { display: grid; gap: 16px; }
.rp__cuerpo { display: grid; grid-template-columns: 300px minmax(0, 1fr); gap: 18px; align-items: start; }
.rp__catalogo { display: grid; gap: 16px; }
.rp__selector-movil { display: none; }
.rp__grupo { display: grid; gap: 8px; }
.rp__grupo h2 { margin: 0; display: flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--t-4a6070); }
.rp__tarjeta { display: grid; gap: 2px; text-align: left; padding: 12px 14px; background: var(--f-fff); border: 2px solid transparent; border-radius: 16px; box-shadow: var(--s-44); cursor: pointer; font: inherit; color: var(--t-111827); }
.rp__tarjeta span { font-size: 12px; color: var(--t-4a6070); }
.rp__tarjeta:hover { border-color: var(--b-a8e6c6); }
.rp__tarjeta:focus-visible { outline: 3px solid var(--b-a8e6c6); outline-offset: 2px; }
.rp__tarjeta--activa { border-color: var(--b-1a5c3e); background: var(--f-edfaf4); }
.rp__der { display: grid; gap: 16px; min-width: 0; }
.rp__filtros { display: grid; gap: 12px; background: var(--f-fff); border-radius: 20px; padding: 16px 18px; box-shadow: var(--s-44); }
.rp__fechas { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; align-items: start; }
.rp__atajos { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 8px; }
.rp__pildora { border: 1px solid var(--b-d6e2db); background: var(--f-fff); border-radius: 999px; padding: 8px 14px; font: inherit; font-size: 13px; font-weight: 700; color: var(--t-0d3d2b); cursor: pointer; }
.rp__pildora--activa { background: var(--f-activo-0d3d2b); border-color: var(--b-0d3d2b); color: var(--t-activo-fff); }
.rp__pildora:focus-visible { outline: 3px solid var(--b-a8e6c6); outline-offset: 2px; }
.rp__propios { display: flex; flex-wrap: wrap; gap: 10px; }
.rp__propios > * { flex: 1 1 200px; max-width: 280px; }
.rp__botones { display: flex; flex-wrap: wrap; gap: 10px; justify-content: flex-end; }
.rp__nota { margin: 0; display: flex; gap: 6px; align-items: center; font-size: 13px; color: var(--t-4a6070); }
.rp__error { margin: 0; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 10px 14px; border-radius: 12px; background: var(--f-fef2f2); color: var(--t-b91c1c); font-size: 13px; }
.rp__doc { background: var(--f-fff); border-radius: 18px; padding: 28px 32px; box-shadow: var(--s-45); display: grid; gap: 18px; min-width: 0; }
.rp__doc-cab { border-bottom: 3px solid var(--b-1a5c3e); padding-bottom: 12px; }
.rp__doc-cab h2 { margin: 0; font-size: 22px; font-weight: 800; color: var(--t-0d3d2b); }
.rp__doc-cab p { margin: 4px 0 0; color: var(--t-4a6070); font-size: 14px; }
.rp__kpis { margin: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(min(150px, 100%), 1fr)); gap: 10px; }
.rp__kpis div { padding: 10px 12px; border-radius: 12px; background: var(--f-f6f9f7); min-width: 0; }
.rp__kpis dt { font-size: 12px; color: var(--t-4a6070); }
.rp__kpis dd { margin: 2px 0 0; font-size: 18px; font-weight: 800; color: var(--t-111827); overflow-wrap: anywhere; }
.rp__tabla-caja { overflow-x: auto; border: 1px solid var(--b-e3ebe6); border-radius: 12px; }
.rp__tabla { width: 100%; border-collapse: collapse; font-size: 13px; }
.rp__tabla th { position: sticky; top: 0; background: var(--f-0d3d2b); color: var(--t-fff); text-align: left; padding: 8px 10px; font-weight: 700; white-space: nowrap; }
.rp__tabla td { padding: 8px 10px; border-top: 1px solid var(--b-eef3f0); vertical-align: top; color: var(--t-111827); max-width: 320px; }
.rp__tabla tbody tr:nth-child(even) td { background: var(--f-fafcfb); }
.rp__num { text-align: right; white-space: nowrap; }
.rp__esq { height: 220px; border-radius: 12px; background: linear-gradient(90deg, var(--f-f1f5f3), var(--f-e7eeea), var(--f-f1f5f3)); background-size: 200% 100%; animation: rp-brillo 1.2s infinite; }
.rp__esq--kpi { height: 70px; }
@keyframes rp-brillo { to { background-position: -200% 0; } }
.ui-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
@media (max-width: 1100px) {
  .rp__cuerpo { grid-template-columns: minmax(0, 1fr); }
  .rp__catalogo { grid-template-columns: repeat(auto-fill, minmax(min(220px, 100%), 1fr)); }
}
@media (max-width: 700px) {
  .rp__doc { padding: 18px 16px; }
  .rp__propios > * { max-width: none; }
  .rp__catalogo { display: none; }
  .rp__selector-movil { display: block; }
}
@media (max-width: 639px) {
  .rp__fechas { grid-template-columns: minmax(0, 1fr); }
}
</style>
