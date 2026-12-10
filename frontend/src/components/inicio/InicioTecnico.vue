<template>
  <div v-if="esMovil" class="pagina it-movil">
    <HoyMovil :visitas="deHoy" :cargando="cargando" :error="error" @recargar="cargar" />
  </div>
  <div v-else class="pagina it">
    <header class="it__cabeza">
      <div>
        <h1>{{ saludo }}, {{ nombre }}</h1>
        <p>{{ fechaHoy }} · {{ resumen }}</p>
      </div>
      <BaseButton v-if="puedeDiagnosticar" icono="ti-camera-plus" @click="router.push({ name: 'nuevo-diagnostico' })">Nuevo diagnóstico</BaseButton>
    </header>

    <p v-if="error" class="aviso-error" role="alert">{{ error }}</p>

    <div class="it__columnas">
      <div class="it__col">
        <TareasAlertas />

        <section class="it__tarjeta" aria-labelledby="it-hoy">
          <h2 id="it-hoy">Visitas de hoy <span v-if="deHoy.length">{{ deHoy.length }}</span></h2>
          <div v-if="cargando" class="it__esqueleto"></div>
          <EmptyState v-else-if="!deHoy.length" icono="ti-calendar-check" titulo="No tienes visitas para hoy" texto="Revisa las próximas o programa una en Inspecciones." />
          <ul v-else class="it__lista">
            <li v-for="v in deHoy" :key="v.id" class="it__visita">
              <span class="it__hora">{{ v.hora_visita ? String(v.hora_visita).slice(0, 5) : '—' }}</span>
              <span class="it__texto">
                <strong>{{ v.parcela?.nombre_visible || v.parcela?.codigo_parcela }}</strong>
                <small>{{ [nombreCortoProductor(v.parcela?.productor), v.parcela?.productor?.comunidad?.nombre_comunidad, v.cultivo?.variedad_papa].filter(Boolean).join(' · ') }}</small>
              </span>
              <StatusBadge :estado="v.estado" />
              <BaseButton v-if="puedeDiagnosticar && ['En_proceso', 'Completada'].includes(v.estado)" variante="secundario" icono="ti-camera" @click="router.push({ name: 'nuevo-diagnostico', query: { inspeccion: v.id } })">Foto</BaseButton>
            </li>
          </ul>
        </section>

        <section v-if="atrasadas.length" class="it__tarjeta it__tarjeta--aviso" aria-labelledby="it-atrasadas">
          <h2 id="it-atrasadas">Atrasadas <span>{{ atrasadas.length }}</span></h2>
          <ul class="it__lista">
            <li v-for="v in atrasadas" :key="v.id" class="it__visita">
              <span class="it__hora">{{ fecha(v.fecha_visita).replace(/ \d{4}$/, '') }}</span>
              <span class="it__texto">
                <strong>{{ v.parcela?.nombre_visible || v.parcela?.codigo_parcela }}</strong>
                <small>Programada {{ fechaRelativa(v.fecha_visita) }} y sigue pendiente</small>
              </span>
            </li>
          </ul>
          <RouterLink to="/dashboard/inspecciones" class="it__enlace">Ir a Inspecciones →</RouterLink>
        </section>

        <section class="it__tarjeta" aria-labelledby="it-prox">
          <h2 id="it-prox">Próximos 7 días</h2>
          <div v-if="cargando" class="it__esqueleto"></div>
          <p v-else-if="!proximas.length" class="it__nota">Sin visitas programadas en la semana.</p>
          <ul v-else class="it__lista">
            <li v-for="v in proximas" :key="v.id" class="it__visita">
              <span class="it__hora">{{ fechaRelativa(v.fecha_visita) }}</span>
              <span class="it__texto">
                <strong>{{ v.parcela?.nombre_visible || v.parcela?.codigo_parcela }}</strong>
                <small>{{ [v.hora_visita ? String(v.hora_visita).slice(0, 5) : '', nombreCortoProductor(v.parcela?.productor)].filter(Boolean).join(' · ') }}</small>
              </span>
            </li>
          </ul>
        </section>
      </div>

      <div class="it__col">
        <RiesgoTizonTarjeta v-if="puedeVerClima()" />
        <section v-if="puedeVerDiagnosticos" class="it__tarjeta" aria-labelledby="it-diag">
          <h2 id="it-diag">Mis diagnósticos</h2>
          <div v-if="cargando" class="it__esqueleto"></div>
          <EmptyState v-else-if="!diagnosticos.length" icono="ti-microscope" titulo="Todavía no tomaste fotos" texto="Los diagnósticos de tus visitas aparecen aquí." />
          <ul v-else class="it__lista">
            <li v-for="d in diagnosticos" :key="d.id" class="it__diag">
              <span class="it__mini">
                <img v-if="d.ruta_fotografia && !rotas.has(d.id)" :src="urlArchivo(d.ruta_fotografia)" alt="" loading="lazy" @error="rotas.add(d.id)" />
                <i v-else class="ti ti-photo-off" aria-hidden="true"></i>
              </span>
              <span class="it__texto">
                <strong :style="{ color: colorEnfermedad(d.enfermedad) }">{{ d.enfermedad?.nombre_comun || 'Sin resultado' }} · {{ porcentaje(d.porcentaje_confianza, 0) }}</strong>
                <small>{{ d.inspeccion?.parcela?.nombre_visible || d.inspeccion?.parcela?.codigo_parcela }} · {{ tiempoTranscurrido(d.created_at) }}</small>
                <small v-if="d.estado_validacion === 'Rechazado' && d.observaciones_validacion" class="it__motivo">Rechazado: {{ d.observaciones_validacion }}</small>
              </span>
              <StatusBadge :estado="d.estado_validacion" />
            </li>
          </ul>
        </section>

        <ParaHoy :datos="paraHoy" :cargando="cargando" :id-usuario="usuario.id" />
      </div>
    </div>
  </div>
</template>

<script setup>
import { saludoLaPaz } from '@/utils/fechas';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import BaseButton from '@/components/ui/BaseButton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import ParaHoy from '@/components/inicio/ParaHoy.vue';
import TareasAlertas from '@/components/inicio/TareasAlertas.vue';
import HoyMovil from '@/components/inicio/HoyMovil.vue';
import RiesgoTizonTarjeta from '@/components/inicio/RiesgoTizonTarjeta.vue';
import { puedeVerClima } from '@/utils/riesgoTizon';
import inspeccionService from '@/services/modules/inspeccionService';
import diagnosticoService from '@/services/modules/diagnosticoService';
import dashboardService from '@/services/modules/dashboardService';
import { urlArchivo } from '@/services/api';
import { obtenerMensajeError } from '@/services/errorService';
import { normalizeList } from '@/utils/datos';
import { fecha, fechaRelativa, porcentaje, tiempoTranscurrido } from '@/utils/formato';
import { hoyIso, sumarDias } from '@/utils/fechas';
import { colorEnfermedad } from '@/utils/diagnostico';
import { nombreCortoProductor } from '@/utils/opcionesSelect';
import { tienePermiso, usuarioGuardado } from '@/utils/permisos';

// «Hoy» del técnico: en escritorio, 2 columnas (B2); en el celular (< 768 px), la pantalla «Hoy»
// con orden de ruta y cámara guiada (B12).
const router = useRouter();
const usuario = usuarioGuardado();
const puedeDiagnosticar = tienePermiso(usuario, 'crear_diagnosticos');
const puedeVerDiagnosticos = tienePermiso(usuario, 'ver_diagnosticos');

const hoy = hoyIso();
const visitas = ref([]);
const atrasadas = ref([]);
const diagnosticos = ref([]);
const paraHoy = ref(null);
const cargando = ref(true);
const error = ref('');
const rotas = reactive(new Set());

const nombre = String(usuario.name || '').split(' ')[0] || 'de nuevo';
const saludo = saludoLaPaz();
const fechaHoy = new Date().toLocaleDateString('es-BO', { timeZone: 'America/La_Paz', weekday: 'long', day: 'numeric', month: 'long' }).replace(/^./, (c) => c.toUpperCase());

const porHora = (a, b) => String(a.fecha_visita).localeCompare(String(b.fecha_visita)) || String(a.hora_visita || '').localeCompare(String(b.hora_visita || ''));
const deHoy = computed(() => visitas.value.filter((v) => String(v.fecha_visita).slice(0, 10) === hoy && v.estado !== 'No_realizada').sort(porHora));
const proximas = computed(() => visitas.value.filter((v) => String(v.fecha_visita).slice(0, 10) > hoy && v.estado === 'Pendiente').sort(porHora));

const resumen = computed(() => {
  if (cargando.value) return 'cargando tu día…';

  const n = deHoy.value.length;

  return n ? `${n} ${n === 1 ? 'visita' : 'visitas'} para hoy` : 'sin visitas para hoy';
});

const consulta = window.matchMedia('(max-width: 767px)');
const esMovil = ref(consulta.matches);
const alCambiarAncho = (e) => (esMovil.value = e.matches);

consulta.addEventListener('change', alCambiarAncho);
onBeforeUnmount(() => consulta.removeEventListener('change', alCambiarAncho));

async function cargar() {
  error.value = '';

  try {
    const [semana, atraso, diag, inicio] = await Promise.all([
      inspeccionService.listar({ id_usuario: usuario.id, fecha_desde: hoy, fecha_hasta: sumarDias(hoy, 7), per_page: 50 }),
      inspeccionService.listar({ id_usuario: usuario.id, atrasadas: 1, per_page: 20 }),
      puedeVerDiagnosticos ? diagnosticoService.listar({ mios: 1, per_page: 6 }) : Promise.resolve({ data: { data: [] } }),
      dashboardService.inicio({ periodo: 'semana' }),
    ]);

    visitas.value = normalizeList(semana.data);
    atrasadas.value = normalizeList(atraso.data);
    diagnosticos.value = diag.data?.data || [];
    paraHoy.value = inicio.data?.para_hoy || {};
  } catch (e) {
    error.value = obtenerMensajeError(e, 'No se pudo cargar tu día. Revisa tu conexión e intenta de nuevo.');
  } finally {
    cargando.value = false;
  }
}

onMounted(cargar);
</script>

<style scoped>
.it__cabeza {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: space-between;
  gap: 12px 20px;
  margin-bottom: 20px;
}

.it__cabeza h1 {
  margin: 0;
  font-size: 28px;
  font-weight: 800;
  letter-spacing: -0.02em;
}

.it__cabeza p {
  margin: 4px 0 0;
  font-size: 14px;
  color: var(--t-4a6070);
}

.it__columnas {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 18px;
  align-items: start;
}

.it__col {
  display: grid;
  gap: 18px;
}

.it__tarjeta {
  display: grid;
  gap: 12px;
  padding: 18px;
  background: var(--f-fff);
  border-radius: 20px;
}

.it__tarjeta--aviso {
  background: var(--f-fffbeb);
}

.it__tarjeta h2 {
  margin: 0;
  font-size: 17px;
  font-weight: 700;
}

.it__tarjeta h2 span {
  margin-left: 6px;
  padding: 2px 10px;
  border-radius: 999px;
  background: var(--f-edfaf4);
  color: var(--t-0d3d2b);
  font-size: 13px;
}

.it__lista {
  display: grid;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.it__visita,
.it__diag {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 4px;
  border-bottom: 1px solid var(--b-eef2f6);
}

.it__lista li:last-child {
  border-bottom: 0;
}

.it__hora {
  flex: none;
  min-width: 64px;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  color: var(--t-0d3d2b);
}

.it__texto {
  display: grid;
  gap: 2px;
  flex: 1;
  min-width: 0;
}

.it__texto strong {
  font-size: 14px;
}

.it__texto small {
  font-size: 12px;
  color: var(--t-4a6070);
}

.it__motivo {
  color: var(--t-b91c1c) !important;
}

.it__mini {
  flex: none;
  display: grid;
  place-items: center;
  width: 48px;
  height: 48px;
  border-radius: 10px;
  background: var(--f-eef2f6);
  overflow: hidden;
  color: var(--t-8ba3b5);
}

.it__mini img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.it__nota {
  margin: 0;
  font-size: 13px;
  color: var(--t-4a6070);
}

.it__enlace {
  color: var(--t-92400e);
  font-size: 13px;
  font-weight: 700;
  text-decoration: none;
}

.it__esqueleto {
  height: 120px;
  border-radius: 14px;
  background: var(--f-eef2f6);
}

@media (max-width: 1023px) {
  .it__columnas {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (max-width: 639px) {
  .it__cabeza h1 {
    font-size: 23px;
  }

  .it__cabeza :deep(.ui-btn) {
    width: 100%;
  }
}
</style>
