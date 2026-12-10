<template>
  <div class="pagina ag">
    <PageHeader titulo="Agenda de inspecciones" :migas="[{ texto: 'Visitas' }, { texto: 'Inspecciones' }]" :resumen="resumen">
      <BaseButton v-if="puedeProgramar" icono="ti-calendar-plus" @click="abrirProgramar()">Programar visita</BaseButton>
    </PageHeader>

    <div class="ag__pestanas" role="tablist" aria-label="Vista de inspecciones">
      <button v-for="t in PESTANAS" :key="t.id" type="button" role="tab" :aria-selected="pestana === t.id" :class="{ 'is-activa': pestana === t.id }" @click="cambiarPestana(t.id)">
        <i :class="['ti', t.icono]" aria-hidden="true"></i>{{ t.texto }}
      </button>
    </div>

    <template v-if="pestana === 'agenda'">
      <div class="ag__barra">
        <div class="ag__semana">
          <button type="button" class="ag__nav" aria-label="Semana anterior" @click="moverSemana(-7)"><i class="ti ti-chevron-left"></i></button>
          <strong>{{ textoSemana(lunes) }}</strong>
          <button type="button" class="ag__nav" aria-label="Semana siguiente" @click="moverSemana(7)"><i class="ti ti-chevron-right"></i></button>
          <BaseButton v-if="lunes !== lunesDe(hoy)" variante="fantasma" @click="irAHoy">Hoy</BaseButton>
        </div>
        <div class="ag__tecnico">
          <BaseSelect
            v-model="idTecnico"
            aria-label="Técnico"
            variante="filtro"
            :opciones="opcionesTecnico"
            :valor-vacio="null"
            vacio="Todos los técnicos"
            :cargando="cargandoCatalogos"
          />
        </div>
      </div>

      <p v-if="error" class="ag__error" role="alert"><i class="ti ti-alert-circle"></i>{{ error }}</p>

      <div class="ag__cuerpo">
        <section class="ag__grilla" :style="{ '--dias': diasVisibles.length }" aria-label="Visitas de la semana">
          <div v-for="d in diasVisibles" :key="d.iso" class="ag__dia" :class="{ 'ag__dia--hoy': d.iso === hoy }">
            <header>
              <span>{{ d.nombre }}</span>
              <strong>{{ d.numero }}</strong>
              <em v-if="d.iso === hoy">Hoy</em>
            </header>
            <div class="ag__visitas">
              <template v-if="cargando"><div class="ag__esqueleto"></div></template>
              <p v-else-if="!porDia[d.iso]?.length" class="ag__libre">Sin visitas</p>
              <button
                v-for="v in porDia[d.iso] || []"
                v-else
                :key="v.id"
                type="button"
                class="ag__visita"
                :class="[`ag__visita--${claseEstado(v)}`, { 'ag__visita--choque': mapaChoques.has(v.id) }]"
                @click="verVisita(v)"
              >
                <strong>{{ horaCorta(v.hora_visita) || 'Sin hora' }} · {{ v.parcela?.nombre_visible || v.parcela?.codigo_parcela || 'Parcela' }}</strong>
                <span>{{ [v.parcela?.productor?.comunidad?.nombre_comunidad, motivoDe(v) || tipoTexto(v)].filter(Boolean).join(' · ') }}</span>
                <span v-if="!idTecnico" class="ag__quien"><i class="ti ti-user"></i>{{ nombreTecnico(v.usuario) }}</span>
                <small v-if="mapaChoques.has(v.id)" class="ag__choque">
                  <i class="ti ti-alert-triangle"></i>Choca con otra visita de {{ nombreTecnico(mapaChoques.get(v.id).usuario || v.usuario) }}
                </small>
                <small v-else class="ag__estado">{{ ESTADO_TEXTO[v.estado] || v.estado }}</small>
              </button>
            </div>
          </div>
        </section>

        <aside class="ag__lado">
          <section class="ag__curso" aria-labelledby="ag-curso">
            <h2 id="ag-curso">Visita en curso</h2>
            <template v-if="enCurso">
              <p class="ag__curso-lugar">
                <strong>{{ enCurso.parcela?.nombre_visible || enCurso.parcela?.codigo_parcela }}</strong>
                {{ [enCurso.parcela?.productor?.comunidad?.nombre_comunidad, nombreTecnico(enCurso.usuario)].filter(Boolean).join(' · ') }}
              </p>
              <ol class="ag__pasos">
                <li v-for="(p, i) in pasosVisita(enCurso)" :key="p.clave" :class="{ 'is-hecho': p.hecho }">
                  <span class="ag__num">{{ p.hecho ? '✓' : i + 1 }}</span>{{ p.texto }}
                </li>
              </ol>
              <BaseButton v-if="puedeDiagnosticar && enCurso.tipo_inspeccion === 'Cultivo'" bloque icono="ti-camera" @click="tomarFoto(enCurso)">Tomar foto de la hoja</BaseButton>
              <BaseButton variante="secundario" bloque icono="ti-eye" @click="verVisita(enCurso)">Ver la visita</BaseButton>
            </template>
            <p v-else class="ag__vacio">No hay visitas en curso {{ idTecnico ? 'para este técnico' : '' }} en esta semana.</p>
          </section>

          <section v-if="sinVisita.length" class="ag__aviso" role="status">
            <i class="ti ti-alert-triangle" aria-hidden="true"></i>
            <div>
              <strong>{{ sinVisita.length }} {{ sinVisita.length === 1 ? 'parcela sin visita' : 'parcelas sin visita' }} hace más de 30 días</strong>
              <button v-if="puedeProgramar" type="button" class="ag__enlace" @click="abrirProgramar()">Programarlas</button>
            </div>
          </section>
        </aside>
      </div>
    </template>

    <InspeccionesLista v-else ref="lista" />

    <ProgramarVisitaDrawer
      v-model="programarAbierto"
      :parcelas="parcelas"
      :tecnicos="tecnicos"
      :sin-visita="sinVisita"
      :cargando="cargandoCatalogos"
      :inicial="inicialProgramar"
      @guardada="alProgramar"
    />

    <InspeccionViewModal v-if="detalle" :inspeccion="detalle" @close="detalle = null" />
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import InspeccionesLista from '@/components/inspecciones/InspeccionesLista.vue';
import InspeccionViewModal from '@/components/inspecciones/InspeccionViewModal.vue';
import ProgramarVisitaDrawer from '@/components/inspecciones/ProgramarVisitaDrawer.vue';
import inspeccionService from '@/services/modules/inspeccionService';
import parcelaService from '@/services/modules/parcelaService';
import usuarioService from '@/services/modules/usuarioService';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { obtenerRolNombre, tienePermiso, usuarioGuardado } from '@/utils/permisos';
import { hoyIso, sumarDias } from '@/utils/fechas';
import { opcionTecnico } from '@/utils/opcionesSelect';
import { choques, diasDeSemana, horaCorta, lunesDe, motivoDe, nombreTecnico, pasosVisita, textoSemana } from '@/utils/agenda';

const PESTANAS = [
  { id: 'agenda', texto: 'Agenda', icono: 'ti-calendar-week' },
  { id: 'lista', texto: 'Lista', icono: 'ti-list' },
];

const ESTADO_TEXTO = { Pendiente: 'Programada', En_proceso: 'En curso', Completada: 'Completada', Validada: 'Validada', No_realizada: 'No realizada' };

const route = useRoute();
const router = useRouter();
const toast = useToast();
const usuario = usuarioGuardado();
const puedeProgramar = tienePermiso(usuario, 'crear_inspecciones');
const puedeDiagnosticar = tienePermiso(usuario, 'crear_diagnosticos');
const esTecnico = obtenerRolNombre(usuario) === 'Técnico';

const hoy = ref(hoyIso());
const pestana = ref(route.query.vista === 'lista' ? 'lista' : 'agenda');
const lunes = ref(lunesDe(hoyIso()));
const idTecnico = ref(esTecnico ? usuario?.id ?? null : null);
const visitas = ref([]);
const sinVisita = ref([]);
const cargando = ref(true);
const error = ref('');
const parcelas = ref([]);
const tecnicos = ref([]);
const cargandoCatalogos = ref(true);
const programarAbierto = ref(false);
const inicialProgramar = ref({});
const detalle = ref(null);
const lista = ref(null);

const dias = computed(() => diasDeSemana(lunes.value));
// 5 columnas (lunes a viernes) salvo que haya visitas el fin de semana.
const diasVisibles = computed(() => (dias.value.slice(5).some((d) => porDia.value[d.iso]?.length) ? dias.value : dias.value.slice(0, 5)));

const porDia = computed(() => {
  const grupos = {};

  for (const v of visitas.value) (grupos[String(v.fecha_visita).slice(0, 10)] ||= []).push(v);

  return grupos;
});

const mapaChoques = computed(() => choques(visitas.value));

const enCurso = computed(() => {
  const curso = visitas.value.filter((v) => v.estado === 'En_proceso');

  return curso.find((v) => v.id_usuario === usuario?.id) || curso[0] || null;
});

const resumen = computed(() => {
  if (pestana.value === 'lista') return 'Todas las visitas técnicas, con filtros por estado, parcela y fechas.';
  if (cargando.value) return `${textoSemana(lunes.value)} · cargando…`;

  const n = visitas.value.filter((v) => v.estado !== 'No_realizada').length;

  return `${textoSemana(lunes.value)} · ${n} ${n === 1 ? 'visita' : 'visitas'}`;
});

const opcionesTecnico = computed(() => tecnicos.value.map(opcionTecnico));

function claseEstado(v) {
  if (['Completada', 'Validada'].includes(v.estado)) return 'completada';
  if (v.estado === 'En_proceso') return 'curso';
  if (v.estado === 'No_realizada') return 'no';

  return 'programada';
}

const tipoTexto = (v) => (v.tipo_inspeccion === 'Pre_siembra' ? 'Pre-siembra' : 'Cultivo');

async function cargarAgenda() {
  cargando.value = true;
  error.value = '';

  try {
    const { data } = await inspeccionService.agenda({ desde: lunes.value, hasta: sumarDias(lunes.value, 6), id_usuario: idTecnico.value || undefined });

    visitas.value = data?.visitas ?? [];
    sinVisita.value = data?.parcelas_sin_visita ?? [];
    hoy.value = data?.hoy || hoyIso();
  } catch (e) {
    error.value = obtenerMensajeError(e, 'No se pudo cargar la agenda.');
    visitas.value = [];
  } finally {
    cargando.value = false;
  }
}

async function cargarCatalogos() {
  cargandoCatalogos.value = true;

  try {
    const [p, t] = await Promise.all([
      puedeProgramar ? parcelaService.listar({ todos: 1, resumen: 1 }) : Promise.resolve({ data: [] }),
      usuarioService.listarTecnicosInspeccion(),
    ]);

    parcelas.value = Array.isArray(p.data) ? p.data : p.data?.data ?? [];
    tecnicos.value = Array.isArray(t.data) ? t.data : t.data?.data ?? [];
  } catch {
    // Sin catálogos la agenda se ve igual; el selector de técnico queda con «Todos».
  } finally {
    cargandoCatalogos.value = false;
  }
}

function moverSemana(dias_) {
  lunes.value = sumarDias(lunes.value, dias_);
}

function irAHoy() {
  lunes.value = lunesDe(hoy.value);
}

function cambiarPestana(id) {
  pestana.value = id;
  router.replace({ query: { ...route.query, vista: id === 'agenda' ? undefined : id } });
}

function abrirProgramar(inicial = {}) {
  inicialProgramar.value = { id_usuario: idTecnico.value || (esTecnico ? usuario?.id : null), ...inicial };
  programarAbierto.value = true;
}

async function alProgramar(visita) {
  toast.exito('Visita programada.');

  const fecha = String(visita?.fecha_visita ?? '').slice(0, 10);

  if (fecha && lunesDe(fecha) !== lunes.value) lunes.value = lunesDe(fecha);
  else await cargarAgenda();

  lista.value?.recargar?.();
}

async function verVisita(v) {
  try {
    const { data } = await inspeccionService.obtener(v.id);

    detalle.value = data;
  } catch (e) {
    toast.error(obtenerMensajeError(e, 'No se pudo abrir la visita.'));
  }
}

function tomarFoto(v) {
  router.push({ name: 'nuevo-diagnostico', query: { inspeccion: v.id } });
}

watch([lunes, idTecnico], cargarAgenda);

onMounted(() => {
  cargarAgenda();
  cargarCatalogos();

  // «Nueva inspección» desde la ficha de una parcela: abre el formulario con esa parcela elegida.
  const idParcela = Number(route.query.parcela);

  if (idParcela && puedeProgramar) {
    abrirProgramar({ id_parcela: idParcela });
    router.replace({ query: { ...route.query, parcela: undefined } });
  }
});
</script>

<style scoped>
.ag { display: grid; gap: 16px; }
.ag__pestanas { display: inline-flex; justify-self: start; gap: 4px; padding: 4px; background: var(--f-fff); border: 1px solid var(--b-dbe5df); border-radius: 14px; }
.ag__pestanas button { display: inline-flex; align-items: center; gap: 6px; border: 0; background: transparent; padding: 8px 14px; border-radius: 10px; font: inherit; font-weight: 700; font-size: 13px; color: var(--t-4a6070); cursor: pointer; }
.ag__pestanas button.is-activa { background: var(--f-activo-1a5c3e); color: var(--t-activo-fff); }
.ag__barra { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
.ag__semana { display: flex; align-items: center; gap: 8px; }
.ag__semana strong { font-size: 15px; color: var(--t-111827); }
.ag__nav { width: 36px; height: 36px; border-radius: 10px; border: 1px solid var(--b-dbe5df); background: var(--f-fff); cursor: pointer; font-size: 18px; color: var(--t-0d3d2b); }
.ag__nav:focus-visible { outline: 3px solid var(--b-a8e6c6); }
.ag__tecnico { width: min(280px, 100%); }
.ag__error { display: flex; gap: 8px; align-items: center; margin: 0; padding: 10px 12px; border-radius: 12px; background: var(--f-fef2f2); color: var(--t-b91c1c); font-weight: 600; }
.ag__cuerpo { display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: 16px; align-items: start; }
.ag__grilla { display: grid; grid-template-columns: repeat(var(--dias), minmax(0, 1fr)); gap: 8px; background: var(--f-fff); border: 1px solid var(--b-e3ebe6); border-radius: 20px; padding: 10px; }
.ag__dia { min-width: 0; border-radius: 14px; padding: 8px 6px; }
.ag__dia--hoy { background: var(--f-edfaf4); }
.ag__dia header { display: flex; align-items: baseline; gap: 6px; padding: 0 4px 8px; border-bottom: 1px solid var(--b-e3ebe6); margin-bottom: 8px; }
.ag__dia header span { font-size: 12px; font-weight: 700; color: var(--t-4a6070); text-transform: uppercase; letter-spacing: .02em; }
.ag__dia header strong { font-size: 18px; color: var(--t-111827); }
.ag__dia header em { margin-left: auto; font-style: normal; font-size: 11px; font-weight: 800; color: var(--t-1a5c3e); }
.ag__visitas { display: grid; gap: 6px; }
.ag__libre { margin: 4px; font-size: 12px; color: var(--t-8ba3b5); }
.ag__visita { all: unset; box-sizing: border-box; display: grid; gap: 3px; width: 100%; padding: 8px 9px; border-radius: 12px; border: 1px solid var(--b-dbe5df); background: var(--f-fff); cursor: pointer; font-size: 12px; color: var(--t-4a6070); }
.ag__visita:focus-visible { outline: 3px solid var(--b-a8e6c6); }
.ag__visita strong { color: var(--t-111827); font-size: 13px; line-height: 1.25; overflow-wrap: anywhere; }
.ag__visita span { overflow-wrap: anywhere; }
.ag__visita--completada { background: var(--f-edfaf4); border-color: var(--b-a8e6c6); }
.ag__visita--curso { background: var(--f-fff3e8); border-color: var(--b-f07a2a); }
.ag__visita--no { opacity: .6; text-decoration: line-through; }
.ag__visita--choque { background: var(--f-fef2f2); border-color: var(--b-b91c1c); }
.ag__quien { display: flex; align-items: center; gap: 4px; }
.ag__choque { color: var(--t-b91c1c); font-weight: 700; display: flex; gap: 4px; }
.ag__estado { font-weight: 700; color: var(--t-0d3d2b); }
.ag__esqueleto { height: 64px; border-radius: 12px; background: linear-gradient(90deg, var(--f-eef3f0), var(--f-f8faf9), var(--f-eef3f0)); background-size: 200% 100%; animation: ag-brillo 1.2s infinite; }
@keyframes ag-brillo { to { background-position: -200% 0; } }
.ag__lado { display: grid; gap: 12px; align-items: start; }
.ag__curso { display: grid; gap: 10px; background: var(--f-fff); border: 1px solid var(--b-e3ebe6); border-radius: 20px; padding: 16px; }
.ag__curso h2 { margin: 0; font-size: 15px; font-weight: 800; color: var(--t-111827); }
.ag__curso-lugar { margin: 0; font-size: 13px; color: var(--t-4a6070); display: grid; gap: 2px; }
.ag__curso-lugar strong { color: var(--t-111827); font-size: 14px; }
.ag__pasos { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
.ag__pasos li { display: flex; align-items: center; gap: 10px; font-size: 13px; color: var(--t-4a6070); }
.ag__pasos li.is-hecho { color: var(--t-0d3d2b); font-weight: 700; }
.ag__num { display: grid; place-items: center; width: 24px; height: 24px; border-radius: 99px; background: var(--f-eef3f0); font-size: 12px; font-weight: 800; color: var(--t-4a6070); flex: none; }
.ag__pasos li.is-hecho .ag__num { background: var(--f-1a5c3e); color: var(--t-fff); }
.ag__vacio { margin: 0; font-size: 13px; color: var(--t-4a6070); }
.ag__aviso { display: flex; gap: 10px; padding: 14px; border-radius: 16px; background: var(--f-fffbeb); border: 1px solid var(--b-fcd34d); color: var(--t-92400e); font-size: 13px; }
.ag__aviso i { font-size: 18px; color: var(--t-d97706); }
.ag__aviso div { display: grid; gap: 4px; }
.ag__enlace { all: unset; cursor: pointer; font-weight: 800; color: var(--t-92400e); text-decoration: underline; justify-self: start; }
.ag__enlace:focus-visible { outline: 3px solid var(--b-fcd34d); }
@media (max-width: 1280px) {
  .ag__cuerpo { grid-template-columns: minmax(0, 1fr); }
  .ag__lado { grid-template-columns: repeat(auto-fit, minmax(min(260px, 100%), 1fr)); }
}
@media (max-width: 760px) {
  .ag__grilla { grid-template-columns: minmax(0, 1fr); }
  .ag__dia header { border-bottom: 0; margin-bottom: 0; }
  .ag__tecnico { width: 100%; }
}
</style>
