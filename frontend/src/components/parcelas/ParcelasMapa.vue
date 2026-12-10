<template>
  <div class="pm" :class="{ 'pm--inicio': inicio }">
    <MapaBase ref="base" @listo="alListo" />

    <ul class="pm__leyenda" :class="{ 'pm__leyenda--der': inicio }" aria-label="Leyenda del mapa">
      <li v-for="e in leyenda" :key="e.clave">
        <i :style="{ background: e.color }"></i>{{ e.etiqueta }} <b>{{ e.total }}</b>
      </li>
      <li v-if="sinUbicacion" class="pm__sin"><i></i>Sin ubicación <b>{{ sinUbicacion }}</b></li>
      <li class="pm__total">Parcelas activas <b>{{ totalActivas }}</b></li>
    </ul>

    <aside v-if="seleccionada" class="pm__tarjeta" :class="{ 'pm__tarjeta--inicio': inicio }" aria-live="polite">
      <header>
        <span v-if="inicio" class="pm__foto">
          <img v-if="seleccionada.ultima_foto && !falloFoto" :src="urlArchivo(seleccionada.ultima_foto)" alt="Último diagnóstico" @error="falloFoto = true" />
          <i v-else class="ti ti-leaf" aria-hidden="true"></i>
        </span>
        <div>
          <strong>{{ seleccionada.nombre_visible }}</strong>
          <span class="pm__prod">{{ inicio ? lineaInicio : productor }}</span>
        </div>
        <PriorityBadge v-if="seleccionada.estado_sanitario === 'alerta' && seleccionada.alerta_puntaje !== null" :puntaje="seleccionada.alerta_puntaje" />
        <StatusBadge v-else :tono="sanidad.tono" :texto="TEXTO_CORTO[sanidad.clave]" />
      </header>

      <dl v-if="!inicio" class="pm__datos">
        <div><dt>Superficie</dt><dd>{{ hectareas(seleccionada.superficie_ha) }}</dd></div>
        <div><dt>Cultivo</dt><dd>{{ cultivo.dia }}<small v-if="cultivo.etapa">{{ cultivo.etapa }}</small></dd></div>
        <div><dt>Altitud</dt><dd>{{ seleccionada.altitud_msnm ? altitud(seleccionada.altitud_msnm) : '—' }}</dd></div>
      </dl>

      <footer>
        <BaseButton @click="$emit('ver-ficha', seleccionada)">Ver ficha</BaseButton>
        <BaseButton v-if="!inicio" variante="secundario" @click="$emit('programar-visita', seleccionada)">Programar visita</BaseButton>
      </footer>
    </aside>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { urlArchivo } from '@/services/api';
import MapaBase from '@/components/mapa/MapaBase.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import PriorityBadge from '@/components/ui/PriorityBadge.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { altitud, hectareas } from '@/utils/formato';
import { claveSanidad, conteoSanidad, diaDeCultivo, radioParcela, sanidadDe } from '@/utils/sanidad';
import { bordeElegido, bordeMapa } from '@/composables/useTema';
import 'leaflet.markercluster';
import 'leaflet.markercluster/dist/MarkerCluster.css';

// Mapa de sanidad: un círculo por parcela (radio según superficie, color según estado sanitario).
// Seleccionar en el mapa o en la lista es lo mismo: `seleccionadaId` manda y el mapa se centra.
const props = defineProps({
  parcelas: { type: Array, default: () => [] },
  seleccionadaId: { type: [Number, String, null], default: null },
  capa: { type: String, default: 'sanidad' }, // sanidad | visitas | riesgo
  // Capa «Riesgo por clima» (B6): { idComunidad: 'Alto' | 'Medio' | 'Bajo' | null } — máximo de los próximos 3 días.
  riesgoPorComunidad: { type: Object, default: () => ({}) },
  inicio: { type: Boolean, default: false }, // variante del Inicio: leyenda a la derecha y tarjeta con foto
});

const emit = defineEmits(['seleccionar', 'ver-ficha', 'programar-visita']);

// Capa «Visitas» (Inicio): color según los días desde la última visita.
const COLORES_VISITA = {
  reciente: { clave: 'reciente', etiqueta: 'Visitada hace 7 días o menos', color: '#2e7d5a' },
  mes: { clave: 'mes', etiqueta: 'Entre 8 y 30 días', color: '#d97706' },
  vieja: { clave: 'vieja', etiqueta: 'Más de 30 días o nunca', color: '#f07a2a' },
  descanso: { clave: 'descanso', etiqueta: 'En descanso o inactiva', color: '#8ba3b5' },
};

function grupoVisita(p) {
  if (p.estado_sanitario === 'descanso') return COLORES_VISITA.descanso;

  const d = p.dias_sin_visita;

  if (d === null || d === undefined || d > 30) return COLORES_VISITA.vieja;

  return d <= 7 ? COLORES_VISITA.reciente : COLORES_VISITA.mes;
}

const COLORES_RIESGO = {
  Alto: { clave: 'Alto', etiqueta: 'Riesgo alto (3 días)', color: '#f07a2a' },
  Medio: { clave: 'Medio', etiqueta: 'Riesgo medio', color: '#d97706' },
  Bajo: { clave: 'Bajo', etiqueta: 'Riesgo bajo', color: '#2e7d5a' },
  sin: { clave: 'sin', etiqueta: 'Sin pronóstico o en descanso', color: '#8ba3b5' },
};

function grupoRiesgo(p) {
  if (p.estado_sanitario === 'descanso') return COLORES_RIESGO.sin;

  const comunidad = p.productor?.id_comunidad ?? p.productor?.comunidad?.id;

  return COLORES_RIESGO[props.riesgoPorComunidad?.[comunidad]] || COLORES_RIESGO.sin;
}

const TEXTO_CORTO = { alerta: 'Con alerta', sana: 'Sana', sin_visita: 'Sin visita +30 días', descanso: 'En descanso', enfermedad: 'Enfermedad', sin_diagnostico: 'Sin diagnóstico' };

// Para el color de un grupo: cuanto más arriba en la lista, peor.
const GRAVEDAD = {
  sanidad: ['alerta', 'enfermedad', 'sin_visita', 'sin_diagnostico', 'sana', 'descanso'],
  visitas: ['vieja', 'mes', 'reciente', 'descanso'],
  riesgo: ['Alto', 'Medio', 'Bajo', 'sin'],
};

const claveDe = (p) => (props.capa === 'visitas' ? grupoVisita(p).clave : props.capa === 'riesgo' ? grupoRiesgo(p).clave : claveSanidad(p));
const totalActivas = computed(() => props.parcelas.filter((p) => p.estado === 'Activa').length);

const colorDe = (p) => (props.capa === 'visitas' ? grupoVisita(p).color : props.capa === 'riesgo' ? grupoRiesgo(p).color : sanidadDe(p).color);
const falloFoto = ref(false);

const base = ref(null);
let mapa = null;
let L = null;
let capa = null;
const circulos = new Map();

const conUbicacion = (p) => Number.isFinite(Number(p.latitud)) && Number.isFinite(Number(p.longitud)) && p.latitud !== null && p.longitud !== null;

const leyenda = computed(() =>
  props.capa === 'riesgo'
    ? Object.values(COLORES_RIESGO).map((e) => ({ ...e, total: props.parcelas.filter((p) => grupoRiesgo(p).clave === e.clave).length }))
    : props.capa === 'visitas'
    ? Object.values(COLORES_VISITA).map((e) => ({ ...e, total: props.parcelas.filter((p) => grupoVisita(p).clave === e.clave).length }))
    : // En el Inicio no se muestran las inactivas: el descanso queda fuera del total de activas.
      conteoSanidad(props.parcelas).map((e) => (props.inicio && e.clave === 'descanso' ? { ...e, etiqueta: 'En descanso (no cuenta como activa)' } : e))
);

// Tarjeta del Inicio: «productor · comunidad · superficie».
const lineaInicio = computed(() => {
  const p = seleccionada.value;
  const pr = p?.productor;
  const nombre = pr ? [String(pr.nombres || '').split(' ')[0], pr.apellido_paterno].filter(Boolean).join(' ') || pr.nombre_completo : '';

  return [nombre, pr?.comunidad?.nombre_comunidad, p ? hectareas(p.superficie_ha) : ''].filter(Boolean).join(' · ');
});
const sinUbicacion = computed(() => props.parcelas.filter((p) => !conUbicacion(p)).length);

const seleccionada = computed(() => props.parcelas.find((p) => p.id === props.seleccionadaId) || null);
const sanidad = computed(() => sanidadDe(seleccionada.value));
const productor = computed(() => {
  const p = seleccionada.value?.productor;

  if (!p) return '';

  const nombre = [String(p.nombres || '').split(' ')[0], p.apellido_paterno].filter(Boolean).join(' ') || p.nombre_completo;

  return [nombre, p.telefono].filter(Boolean).join(' · ');
});
const cultivo = computed(() => {
  const c = seleccionada.value?.cultivo_activo;
  const dia = diaDeCultivo(c);

  return { dia: dia ? `Día ${dia}` : '—', etapa: dia ? c?.etapa_fenologica?.nombre || '' : '' };
});

function alListo(m, leaflet) {
  mapa = m;
  L = leaflet;
  // Agrupa solo los círculos que se encimarían al alejar el mapa.
  capa = L.markerClusterGroup({
    maxClusterRadius: 24,
    disableClusteringAtZoom: 15,
    showCoverageOnHover: false,
    animate: false,
    iconCreateFunction: iconoGrupo,
  }).addTo(mapa);
  mapa.on('resize', ajustarUnaVez);
  dibujar();
}

function iconoGrupo(grupo) {
  const hijos = grupo.getAllChildMarkers();
  const orden = GRAVEDAD[props.capa] || GRAVEDAD.sanidad;
  const peor = hijos.reduce((a, b) => (orden.indexOf(b.options.clave) < orden.indexOf(a.options.clave) ? b : a));

  return L.divIcon({
    className: 'pm-grupo',
    html: `<span style="background:${peor.options.fillColor}" title="${hijos.length} parcelas">${hijos.length}</span>`,
    iconSize: [34, 34],
  });
}

// El primer ajuste del zoom a las parcelas: cuando ya hay datos y el mapa es visible.
let ajustado = false;

function ajustarUnaVez() {
  if (!ajustado) ajustar();
}

// Unas coordenadas mal registradas (fuera de Bolivia) no deben alejar el mapa a todo el continente:
// el punto se dibuja igual, pero no cuenta para el zoom inicial.
const enBolivia = ([lat, lon]) => lat >= -23 && lat <= -9 && lon >= -70 && lon <= -57;

function ajustar() {
  const todos = props.parcelas.filter(conUbicacion).map((p) => [Number(p.latitud), Number(p.longitud)]);
  const puntos = todos.some(enBolivia) ? todos.filter(enBolivia) : todos;

  if (!mapa || !puntos.length || !mapa.getSize().x) return;

  ajustado = true;

  const elegida = circulos.get(props.seleccionadaId);

  if (elegida) mapa.setView(elegida.getLatLng(), 15);
  else mapa.fitBounds(L.latLngBounds(puntos), { padding: [32, 32], maxZoom: 14 });
}

function estilo(p, elegida) {
  return {
    radius: radioParcela(p.superficie_ha),
    color: elegida ? bordeElegido.value : bordeMapa.value,
    weight: elegida ? 4 : 2,
    fillColor: colorDe(p),
    fillOpacity: 0.92,
  };
}

function dibujar() {
  if (!mapa || !L) return;

  capa.clearLayers();
  circulos.clear();

  for (const p of props.parcelas) {
    if (!conUbicacion(p)) continue;

    const punto = [Number(p.latitud), Number(p.longitud)];
    const c = L.circleMarker(punto, { ...estilo(p, p.id === props.seleccionadaId), clave: claveDe(p) }).addTo(capa);

    c.on('click', () => emit('seleccionar', p));
    c.bindTooltip(`${p.nombre_visible} · ${hectareas(p.superficie_ha)}`, { direction: 'top', offset: [0, -4] });
    circulos.set(p.id, c);
  }

  ajustarUnaVez();
}

watch(() => props.parcelas, dibujar, { deep: false });
watch(() => [props.capa, props.riesgoPorComunidad, bordeMapa.value], dibujar);
watch(() => props.seleccionadaId, () => (falloFoto.value = false));

watch(
  () => props.seleccionadaId,
  (nuevo, viejo) => {
    if (viejo !== null && circulos.has(viejo)) {
      const p = props.parcelas.find((x) => x.id === viejo);

      if (p) circulos.get(viejo).setStyle(estilo(p, false));
    }

    if (nuevo !== null && circulos.has(nuevo)) {
      const p = props.parcelas.find((x) => x.id === nuevo);
      const c = circulos.get(nuevo);

      c.setStyle(estilo(p, true));
      // Con el mapa oculto (celular) no se puede mover: se centrará al mostrarse.
      if (!mapa.getSize().x) {
        ajustado = false;

        return;
      }

      mapa.flyTo(c.getLatLng(), Math.max(mapa.getZoom(), 15), { duration: 0.6 });
    }
  }
);

defineExpose({ invalidar: () => base.value?.invalidar(), ajustar });

onBeforeUnmount(() => {
  circulos.clear();
  mapa = null;
});
</script>

<style scoped>
.pm {
  position: relative;
  z-index: 0;
  isolation: isolate;
  width: 100%;
  height: 100%;
}

.pm__leyenda {
  position: absolute;
  left: 12px;
  bottom: 28px;
  z-index: 500;
  display: grid;
  gap: 4px;
  margin: 0;
  padding: 10px 12px;
  list-style: none;
  background: var(--f-fff);
  border-radius: 14px;
  box-shadow: var(--s-13);
  font-size: 12px;
  font-weight: 600;
  color: var(--t-111827);
}

.pm__leyenda li {
  display: flex;
  align-items: center;
  gap: 8px;
}

.pm__leyenda i {
  width: 12px;
  height: 12px;
  border-radius: 999px;
  border: 2px solid var(--b-fff);
  box-shadow: 0 0 0 1px #cbd5e1;
}

.pm__leyenda b {
  margin-left: auto;
  padding-left: 10px;
}

.pm__total {
  border-top: 1px solid var(--b-e2e8f0);
  padding-top: 4px;
}

.pm :deep(.pm-grupo span) {
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border: 2px solid var(--b-fff);
  border-radius: 999px;
  box-shadow: var(--s-17);
  color: var(--t-fff);
  font-size: 13px;
  font-weight: 800;
  text-shadow: 0 1px 2px rgba(15, 23, 42, 0.7);
}

.pm__sin i {
  background: transparent;
  box-shadow: 0 0 0 1px #8ba3b5;
}

.pm__tarjeta {
  position: absolute;
  right: 14px;
  bottom: 28px;
  z-index: 500;
  width: min(380px, calc(100% - 28px));
  display: grid;
  gap: 12px;
  padding: 16px;
  background: var(--f-fff);
  border-radius: 18px;
  box-shadow: var(--s-18);
}

.pm__tarjeta header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
}

.pm__tarjeta header strong {
  display: block;
  font-size: 16px;
  font-weight: 800;
}

.pm__prod {
  font-size: 12px;
  color: var(--t-4a6070);
}

.pm__datos {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
  margin: 0;
}

.pm__datos > div {
  padding: 8px 10px;
  background: var(--f-f8fafc);
  border-radius: 10px;
  min-width: 0;
}

.pm__datos dt {
  font-size: 11px;
  color: var(--t-4a6070);
}

.pm__datos dd {
  margin: 2px 0 0;
  font-size: 13px;
  font-weight: 800;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.pm__datos dd small {
  display: block;
  margin-top: 1px;
  font-size: 11px;
  font-weight: 600;
  color: var(--t-4a6070);
  overflow: hidden;
  text-overflow: ellipsis;
}

.pm__tarjeta footer {
  display: flex;
  gap: 8px;
}

.pm__tarjeta footer > * {
  flex: 1;
  padding: 0 10px;
}

@media (max-width: 767px) {
  .pm__leyenda {
    bottom: auto;
    top: 68px;
    left: 12px;
  }
}
.pm__leyenda--der {
  left: auto;
  right: 12px;
}

/* En el celular la leyenda del Inicio va debajo del mapa para no taparlo */
@media (max-width: 639px) {
  .pm--inicio {
    display: flex;
    flex-direction: column;
    gap: 8px;
    height: auto;
  }

  .pm--inicio :deep(.mapa-base) {
    flex: none;
    height: 300px;
    border-radius: 14px;
  }

  .pm--inicio .pm__leyenda {
    position: static;
    box-shadow: none;
    padding: 4px;
  }
}

.pm__tarjeta--inicio {
  right: auto;
  left: 14px;
}

.pm__tarjeta--inicio header {
  display: flex;
  align-items: center;
  gap: 12px;
}

.pm__foto {
  flex: none;
  display: grid;
  place-items: center;
  width: 72px;
  height: 72px;
  border-radius: 14px;
  background: var(--f-edfaf4);
  color: var(--t-2e7d5a);
  font-size: 28px;
  overflow: hidden;
}

.pm__foto img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
</style>
