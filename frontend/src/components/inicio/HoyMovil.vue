<template>
  <div class="hm">
    <header class="hm__cabeza">
      <div class="hm__fila">
        <span class="hm__fecha">{{ fechaHoy }}</span>
        <span class="hm__senal" :class="{ 'is-sin': !enLinea }" role="status">
          <i :class="['ti', enLinea ? 'ti-wifi' : 'ti-wifi-off']" aria-hidden="true"></i>
          {{ enLinea ? 'En línea' : 'Sin señal' }}
        </span>
      </div>
      <h1>Hola, {{ nombre }}</h1>

      <dl class="hm__cajas">
        <div>
          <dt>Visitas de hoy</dt>
          <dd>{{ cargando ? '…' : visitas.length }}</dd>
        </div>
        <div>
          <dt>Hechas</dt>
          <dd>{{ cargando ? '…' : hechas }}</dd>
        </div>
        <div :class="['hm__riesgo', `is-${(riesgoHoy || 'sin').toLowerCase()}`]">
          <dt>Riesgo tizón</dt>
          <dd>{{ riesgoHoy || '—' }}</dd>
        </div>
      </dl>
    </header>

    <p v-if="!enLinea" class="hm__aviso" role="alert">
      <i class="ti ti-wifi-off" aria-hidden="true"></i>
      Sin conexión: puedes ver lo que ya cargó, pero las fotos y los cambios necesitan señal para enviarse.
    </p>
    <p v-if="error" class="aviso-error" role="alert">{{ error }}</p>

    <TareasAlertas class="hm__tareas" />

    <section class="hm__ruta" aria-labelledby="hm-ruta">
      <h2 id="hm-ruta">En orden de ruta</h2>

      <div v-if="cargando" class="hm__esqueleto" aria-hidden="true"></div>
      <EmptyState v-else-if="!ruta.length" icono="ti-calendar-check" titulo="No tienes visitas para hoy" texto="Las próximas están en Visitas." />

      <ol v-else class="hm__lista">
        <li
          v-for="v in ruta"
          :key="v.id"
          class="hm__visita"
          :class="{ 'is-hecha': visitaHecha(v), 'is-siguiente': siguiente?.id === v.id, 'is-no': v.estado === 'No_realizada' }"
        >
          <div class="hm__visita-cabeza">
            <span class="hm__hora">
              <template v-if="visitaHecha(v)"><i class="ti ti-check" aria-hidden="true"></i> {{ hora(v) || 'Hecha' }}</template>
              <template v-else>{{ hora(v) || 'Sin hora' }}</template>
            </span>
            <span v-if="v.estado === 'En_proceso'" class="hm__curso">En curso</span>
            <span v-else-if="v.estado === 'No_realizada'" class="hm__curso hm__curso--gris">No realizada</span>
            <span v-if="distancias[v.id]" class="hm__km">{{ distancias[v.id] }}</span>
          </div>
          <strong class="hm__parcela">{{ v.parcela?.nombre_visible || v.parcela?.codigo_parcela }}</strong>
          <small class="hm__sec">{{ [nombreCortoProductor(v.parcela?.productor), v.parcela?.productor?.comunidad?.nombre_comunidad, v.cultivo?.variedad_papa].filter(Boolean).join(' · ') }}</small>

          <template v-if="siguiente?.id === v.id">
            <p v-if="alertaDe(v)" class="hm__alerta" :class="`is-${String(alertaDe(v).nivel_riesgo || '').toLowerCase()}`">
              <i class="ti ti-alert-triangle" aria-hidden="true"></i>
              <span><b>Alerta {{ String(alertaDe(v).nivel_riesgo || '').toLowerCase() }}:</b> {{ alertaDe(v).titulo }}</span>
            </p>
            <button
              v-if="v.estado === 'Pendiente' && puedeIniciar"
              type="button"
              class="hm__boton"
              :disabled="ocupado || !enLinea"
              @click="empezar(v)"
            >
              <i class="ti ti-player-play" aria-hidden="true"></i> {{ ocupado ? 'Empezando…' : 'Empezar visita' }}
            </button>
            <template v-else-if="v.estado === 'En_proceso'">
              <button v-if="puedeDiagnosticar" type="button" class="hm__boton" @click="router.push({ name: 'camara-guiada', params: { inspeccion: v.id } })">
                <i class="ti ti-camera" aria-hidden="true"></i> Tomar foto de la hoja
              </button>
              <button v-if="puedeIniciar" type="button" class="hm__boton hm__boton--claro" :disabled="ocupado || !enLinea" @click="terminar(v)">
                <i class="ti ti-check" aria-hidden="true"></i> {{ ocupado ? 'Guardando…' : 'Terminar visita' }}
              </button>
            </template>
          </template>
        </li>
      </ol>
      <p v-if="ruta.length && !posicion && mensajeGps" class="hm__nota">{{ mensajeGps }}</p>
    </section>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import EmptyState from '@/components/ui/EmptyState.vue';
import TareasAlertas from '@/components/inicio/TareasAlertas.vue';
import inspeccionService from '@/services/modules/inspeccionService';
import alertaService from '@/services/modules/alertaService';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { useRiesgoTizon } from '@/composables/useRiesgoTizon';
import { hoyIso } from '@/utils/fechas';
import { distanciaKm, ordenarRuta, siguienteVisita, textoDistancia, visitaHecha } from '@/utils/rutaHoy';
import { nombreCortoProductor } from '@/utils/opcionesSelect';
import { tienePermiso, usuarioGuardado } from '@/utils/permisos';

// «Hoy» del técnico en el celular (B12). Usa las mismas visitas que la versión de escritorio; agrega
// el orden de ruta, la distancia desde el GPS del teléfono y el botón grande de la visita que toca.
// El trabajo sin conexión no se implementa (ver README): sin señal solo se avisa.
const props = defineProps({
  visitas: { type: Array, default: () => [] },
  cargando: { type: Boolean, default: false },
  error: { type: String, default: '' },
});
const emit = defineEmits(['recargar']);

const router = useRouter();
const toast = useToast();
const usuario = usuarioGuardado();
const puedeIniciar = tienePermiso(usuario, 'crear_inspecciones');
const puedeDiagnosticar = tienePermiso(usuario, 'crear_diagnosticos');
const puedeVerAlertas = tienePermiso(usuario, 'ver_alertas');

const nombre = String(usuario.name || '').split(' ')[0] || 'de nuevo';
const fechaHoy = new Date().toLocaleDateString('es-BO', { timeZone: 'America/La_Paz', weekday: 'long', day: 'numeric', month: 'long' }).replace(/^./, (c) => c.toUpperCase());
const hora = (v) => (v.hora_visita ? String(v.hora_visita).slice(0, 5) : '');

const enLinea = ref(typeof navigator === 'undefined' ? true : navigator.onLine);
const posicion = ref(null);
const mensajeGps = ref('');
const alertas = ref([]);
const ocupado = ref(false);

const { resumen, cargar: cargarRiesgo } = useRiesgoTizon();

const ruta = computed(() => ordenarRuta(props.visitas, posicion.value));
const siguiente = computed(() => siguienteVisita(ruta.value));
const hechas = computed(() => props.visitas.filter(visitaHecha).length);

const distancias = computed(() => {
  const r = {};

  if (!posicion.value) return r;

  for (const v of props.visitas) {
    const t = textoDistancia(distanciaKm(posicion.value, v.parcela));

    if (t) r[v.id] = t;
  }

  return r;
});

// Mayor riesgo de hoy entre las comunidades de las visitas; sin visitas, el de toda la zona.
const ORDEN = { Alto: 3, Medio: 2, Bajo: 1 };
const riesgoHoy = computed(() => {
  const datos = resumen.value;

  if (!datos || datos.disponible === false) return '';

  const hoy = hoyIso();
  const ids = new Set(props.visitas.map((v) => v.parcela?.productor?.id_comunidad).filter(Boolean));
  const comunidades = (datos.comunidades || []).filter((c) => ids.has(c.id));
  const niveles = (comunidades.length ? comunidades.map((c) => c.dias?.find((d) => d.fecha === hoy)) : [(datos.dias || []).find((d) => d.fecha === hoy)])
    .map((d) => d?.nivel)
    .filter(Boolean);

  return niveles.sort((a, b) => ORDEN[b] - ORDEN[a])[0] || '';
});

// Alerta activa más prioritaria de la parcela (el tablero ya viene ordenado por prioridad).
function alertaDe(v) {
  return alertas.value.find((a) => Number(a.diagnostico?.inspeccion?.id_parcela) === Number(v.id_parcela) && a.estado_seguimiento !== 'Resuelta') || null;
}

const alCambiarRed = () => (enLinea.value = navigator.onLine);

onMounted(() => {
  window.addEventListener('online', alCambiarRed);
  window.addEventListener('offline', alCambiarRed);
  cargarRiesgo();

  if (puedeVerAlertas) {
    alertaService
      .tablero()
      .then(({ data }) => (alertas.value = data?.data || []))
      .catch(() => {});
  }

  if (window.isSecureContext && navigator.geolocation) {
    navigator.geolocation.getCurrentPosition(
      (p) => (posicion.value = { latitud: p.coords.latitude, longitud: p.coords.longitude }),
      () => (mensajeGps.value = 'Activa la ubicación del teléfono para ver a cuántos km está cada parcela.'),
      { enableHighAccuracy: false, timeout: 10000, maximumAge: 5 * 60 * 1000 }
    );
  } else {
    mensajeGps.value = 'La distancia a cada parcela necesita la ubicación del teléfono (solo con https).';
  }
});

onBeforeUnmount(() => {
  window.removeEventListener('online', alCambiarRed);
  window.removeEventListener('offline', alCambiarRed);
});

async function cambiar(v, estado, mensaje) {
  if (ocupado.value) return false;

  ocupado.value = true;

  try {
    await inspeccionService.cambiarEstado(v.id, { estado });
    return true;
  } catch (e) {
    toast.error(obtenerMensajeError(e, mensaje));
    return false;
  } finally {
    ocupado.value = false;
  }
}

async function empezar(v) {
  if (!(await cambiar(v, 'En_proceso', 'No se pudo empezar la visita. Intenta de nuevo.'))) return;

  if (puedeDiagnosticar) router.push({ name: 'camara-guiada', params: { inspeccion: v.id } });
  else emit('recargar');
}

async function terminar(v) {
  if (!(await cambiar(v, 'Completada', 'No se pudo terminar la visita. Intenta de nuevo.'))) return;

  toast.exito('Visita terminada');
  emit('recargar');
}
</script>

<style scoped>
.hm {
  display: grid;
  gap: 16px;
  margin: -16px -16px 0;
}

.hm__cabeza {
  display: grid;
  gap: 10px;
  padding: 18px 16px 20px;
  background: var(--f-0d3d2b);
  color: var(--t-fff);
  border-radius: 0 0 22px 22px;
}

.hm__fila {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.hm__fecha {
  color: var(--t-a8e6c6);
  font-size: 13px;
  font-weight: 600;
}

.hm__senal {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 4px 10px;
  border-radius: 999px;
  background: var(--f-rgb-168-230-198-0_18);
  color: var(--t-a8e6c6);
  font-size: 12px;
  font-weight: 700;
}

.hm__senal.is-sin {
  background: var(--f-d97706);
  color: var(--t-fff);
}

.hm__cabeza h1 {
  margin: 0;
  font-size: 24px;
  font-weight: 800;
  letter-spacing: -0.02em;
}

.hm__cajas {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
  margin: 4px 0 0;
}

.hm__cajas div {
  display: grid;
  gap: 2px;
  padding: 10px;
  border-radius: 14px;
  background: var(--f-rgb-255-255-255-0_1);
}

.hm__cajas dt {
  font-size: 11px;
  color: var(--t-d1e7dc);
}

.hm__cajas dd {
  margin: 0;
  font-size: 22px;
  font-weight: 800;
}

.hm__riesgo.is-alto {
  background: var(--f-f07a2a);
}

.hm__riesgo.is-medio {
  background: var(--f-fde68a);
  color: var(--t-fijo-0d3d2b);
}

.hm__riesgo.is-medio dt {
  color: var(--t-0d3d2b);
}

.hm__aviso {
  display: flex;
  gap: 8px;
  margin: 0 16px;
  padding: 12px 14px;
  border-radius: 14px;
  background: var(--f-fffbeb);
  color: var(--t-92400e);
  font-size: 14px;
}

.hm .aviso-error {
  margin: 0 16px;
}

.hm__tareas {
  margin: 0 16px;
}

.hm__ruta {
  display: grid;
  gap: 10px;
  padding: 0 16px;
}

.hm__ruta h2 {
  margin: 0;
  font-size: 12px;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--t-4a6070);
}

.hm__lista {
  display: grid;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.hm__visita {
  display: grid;
  gap: 4px;
  padding: 14px;
  border: 2px solid transparent;
  border-radius: 18px;
  background: var(--f-fff);
}

.hm__visita.is-hecha,
.hm__visita.is-no {
  opacity: 0.55;
}

.hm__visita.is-siguiente {
  gap: 6px;
  border-color: var(--b-1a5c3e);
}

.hm__visita-cabeza {
  display: flex;
  align-items: center;
  gap: 8px;
}

.hm__hora {
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  color: var(--t-0d3d2b);
}

.hm__curso {
  padding: 2px 8px;
  border-radius: 999px;
  background: var(--f-dbeafe);
  color: var(--t-1e40af);
  font-size: 12px;
  font-weight: 700;
}

.hm__curso--gris {
  background: var(--f-eef2f6);
  color: var(--t-4a6070);
}

.hm__km {
  margin-left: auto;
  color: var(--t-4a6070);
  font-size: 13px;
  font-weight: 700;
}

.hm__parcela {
  font-size: 16px;
}

.hm__sec {
  color: var(--t-4a6070);
  font-size: 13px;
}

.hm__alerta {
  display: flex;
  gap: 8px;
  margin: 4px 0 0;
  padding: 10px 12px;
  border-radius: 12px;
  background: var(--f-fffbeb);
  color: var(--t-92400e);
  font-size: 13px;
}

.hm__alerta.is-alto,
.hm__alerta.is-critico,
.hm__alerta.is-crítico {
  background: var(--f-fef2f2);
  color: var(--t-b91c1c);
}

.hm__boton {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  min-height: 54px;
  margin-top: 4px;
  border: 0;
  border-radius: 14px;
  background: var(--f-1a5c3e);
  color: var(--t-fff);
  font: inherit;
  font-size: 16px;
  font-weight: 700;
  cursor: pointer;
}

.hm__boton--claro {
  min-height: 48px;
  background: var(--f-edfaf4);
  color: var(--t-0d3d2b);
}

.hm__boton:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.hm__esqueleto {
  height: 160px;
  border-radius: 18px;
  background: var(--f-e3ebe7);
}

.hm__nota {
  margin: 0;
  color: var(--t-4a6070);
  font-size: 12px;
}
</style>
