<template>
  <div class="am">
    <MapaBase @listo="alListo" />

    <ul class="am__leyenda" aria-label="Leyenda del mapa">
      <li v-for="e in leyenda" :key="e.nivel"><i :style="{ background: e.fondo }"></i>{{ e.nivel }} <b>{{ e.total }}</b></li>
      <li v-if="sinUbicacion" class="am__sin"><i></i>Sin ubicación <b>{{ sinUbicacion }}</b></li>
    </ul>

    <aside v-if="grupo" class="am__tarjeta" aria-live="polite">
      <header>
        <strong>{{ grupo.parcela.nombre_visible || grupo.parcela.codigo_parcela }}</strong>
        <button type="button" class="am__cerrar" aria-label="Cerrar" @click="elegido = null"><i class="ti ti-x"></i></button>
      </header>
      <p class="am__lugar">{{ lugar }}</p>
      <ul>
        <li v-for="a in grupo.alertas" :key="a.id">
          <PriorityBadge :puntaje="a.puntaje_prioridad" solo-numero />
          <button type="button" @click="$emit('ver', a)">{{ nombreEnfermedad(a) }}</button>
          <small>{{ ETIQUETA_SEGUIMIENTO[a.estado_seguimiento] }}</small>
        </li>
      </ul>
    </aside>
  </div>
</template>

<script setup>
import { bordeMapa } from '@/composables/useTema';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import MapaBase from '@/components/mapa/MapaBase.vue';
import PriorityBadge from '@/components/ui/PriorityBadge.vue';
import { nivelPrioridad } from '@/config/estados';
import { ETIQUETA_SEGUIMIENTO, lugarDe, nombreEnfermedad, parcelaDe } from '@/utils/alertaTablero';

// Mapa de alertas abiertas: un círculo por parcela, color según la alerta de mayor prioridad y
// tamaño según cuántas alertas abiertas tiene. Las resueltas no se dibujan.
const props = defineProps({
  alertas: { type: Array, default: () => [] },
});

defineEmits(['ver']);

const elegido = ref(null);
let mapa = null;
let L = null;
let capa = null;

const abiertas = computed(() => props.alertas.filter((a) => !['Resuelta', 'Descartada'].includes(a.estado_seguimiento)));

const conUbicacion = (p) => p && p.latitud !== null && p.longitud !== null && Number.isFinite(Number(p.latitud)) && Number.isFinite(Number(p.longitud));

const grupos = computed(() => {
  const mapaGrupos = new Map();

  for (const a of abiertas.value) {
    const p = parcelaDe(a);

    if (!conUbicacion(p)) continue;

    if (!mapaGrupos.has(p.id)) mapaGrupos.set(p.id, { parcela: p, alertas: [] });

    mapaGrupos.get(p.id).alertas.push(a);
  }

  for (const g of mapaGrupos.values()) {
    g.alertas.sort((x, y) => (y.puntaje_prioridad ?? 0) - (x.puntaje_prioridad ?? 0));
    g.max = g.alertas[0]?.puntaje_prioridad ?? 0;
  }

  return [...mapaGrupos.values()];
});

const sinUbicacion = computed(() => abiertas.value.filter((a) => !conUbicacion(parcelaDe(a))).length);

const leyenda = computed(() => {
  const niveles = ['Urgente', 'Alta', 'Media', 'Baja'];
  const muestras = { Urgente: 90, Alta: 70, Media: 50, Baja: 10 };

  return niveles.map((nivel) => ({
    nivel,
    fondo: nivelPrioridad(muestras[nivel]).fondo,
    total: grupos.value.filter((g) => nivelPrioridad(g.max).nivel === nivel).length,
  }));
});

const grupo = computed(() => grupos.value.find((g) => g.parcela.id === elegido.value) || null);
const lugar = computed(() => (grupo.value ? lugarDe(grupo.value.alertas[0]).split(' · ').slice(1).join(' · ') : ''));

function alListo(m, leaflet) {
  mapa = m;
  L = leaflet;
  capa = L.layerGroup().addTo(mapa);
  dibujar(true);
}

function dibujar(ajustar = false) {
  if (!mapa || !L) return;

  capa.clearLayers();

  const puntos = [];

  for (const g of grupos.value) {
    const punto = [Number(g.parcela.latitud), Number(g.parcela.longitud)];
    const c = L.circleMarker(punto, {
      radius: 8 + Math.min(10, g.alertas.length * 3),
      color: bordeMapa.value,
      weight: 2,
      // El tono «Baja» es una variable CSS: el mapa necesita un color concreto.
      fillColor: nivelPrioridad(g.max).nivel === 'Baja' ? '#9fb0a6' : nivelPrioridad(g.max).fondo,
      fillOpacity: 0.92,
    }).addTo(capa);

    c.on('click', () => (elegido.value = g.parcela.id));
    c.bindTooltip(`${g.parcela.nombre_visible || g.parcela.codigo_parcela} · ${g.alertas.length} ${g.alertas.length === 1 ? 'alerta' : 'alertas'}`, {
      direction: 'top',
      offset: [0, -4],
    });
    puntos.push(punto);
  }

  if (ajustar && puntos.length) mapa.fitBounds(L.latLngBounds(puntos), { padding: [48, 48], maxZoom: 13 });
}

watch(() => [grupos.value, bordeMapa.value], () => dibujar(false));

onBeforeUnmount(() => {
  mapa = null;
});
</script>

<style scoped>
/* La leyenda y la tarjeta del mapa no compiten con los menús de la página */
.am { position: relative; z-index: 0; isolation: isolate; height: min(68vh, 640px); min-height: 380px; border-radius: 20px; overflow: hidden; background: var(--f-fff); }
.am__leyenda {
  position: absolute; left: 12px; bottom: 28px; z-index: 500; display: grid; gap: 4px; margin: 0; padding: 10px 12px;
  list-style: none; background: var(--f-fff); border-radius: 14px; box-shadow: var(--s-13);
  font-size: 12px; font-weight: 600; color: var(--t-111827);
}
.am__leyenda li { display: flex; align-items: center; gap: 8px; }
.am__leyenda i { width: 12px; height: 12px; border-radius: 999px; border: 2px solid var(--b-fff); box-shadow: 0 0 0 1px #cbd5e1; }
.am__leyenda b { margin-left: auto; padding-left: 10px; }
.am__sin i { background: transparent; border: 2px dashed var(--b-8ba3b5); box-shadow: none; }
.am__tarjeta {
  position: absolute; top: 12px; right: 12px; z-index: 600; width: min(320px, calc(100% - 24px)); max-height: calc(100% - 24px); overflow: auto;
  padding: 14px; background: var(--f-fff); border-radius: 16px; box-shadow: var(--s-14);
}
.am__tarjeta header { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
.am__cerrar { border: 0; background: var(--f-f1f5f9); border-radius: 8px; width: 28px; height: 28px; cursor: pointer; }
.am__lugar { margin: 4px 0 8px; font-size: 12px; color: var(--t-4a6070); }
.am__tarjeta ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
.am__tarjeta li { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 2px 8px; align-items: center; }
.am__tarjeta li button { all: unset; cursor: pointer; font-weight: 700; font-size: 13px; color: var(--t-111827); }
.am__tarjeta li button:hover, .am__tarjeta li button:focus-visible { color: var(--t-1a5c3e); text-decoration: underline; }
.am__tarjeta li small { grid-column: 2; color: var(--t-4a6070); font-size: 12px; }
@media (max-width: 640px) { .am { height: 62vh; } }
</style>
