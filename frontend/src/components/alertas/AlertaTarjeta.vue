<template>
  <article class="at" :class="{ 'at--resuelta': alerta.estado_seguimiento === 'Resuelta' }">
    <header class="at__cab">
      <PriorityBadge :puntaje="alerta.puntaje_prioridad" />
      <span class="at__tiempo" :title="fecha(alerta.fecha_emision)">{{ fechaRelativa(alerta.fecha_emision) }}</span>
    </header>

    <button type="button" class="at__titulo" @click="$emit('ver', alerta)">
      {{ nombreEnfermedad(alerta) }}
    </button>

    <p class="at__lugar">{{ lugarDe(alerta) }}</p>

    <p class="at__datos">
      <span>Severidad {{ severidad }}</span>
      <span>{{ plantas }}</span>
      <span>{{ textoReincidencia }}</span>
    </p>

    <p v-if="evolucion" class="at__evo" :aria-label="`Plantas afectadas: de ${porcentaje(evolucion.inicial)} a ${porcentaje(evolucion.actual)}`">
      {{ porcentaje(evolucion.inicial) }}
      <i class="ti ti-arrow-right" aria-hidden="true"></i>
      <strong :class="{ 'is-mejor': evolucion.actual < evolucion.inicial, 'is-peor': evolucion.actual > evolucion.inicial }">{{ porcentaje(evolucion.actual) }}</strong>
      <span>afectado</span>
    </p>

    <div v-if="avance > 0 && alerta.estado_seguimiento !== 'Resuelta'" class="at__prog" role="progressbar" aria-label="Avance del plan" :aria-valuenow="avance" aria-valuemin="0" aria-valuemax="100">
      <div class="at__barra"><i :style="{ width: `${avance}%` }"></i></div>
      <span>{{ avance }} %</span>
    </div>

    <div v-if="plazo || responsable" class="at__plazo">
      <span v-if="plazo" class="at__aviso" :class="`at__aviso--${plazo.tono}`">
        <i class="ti" :class="plazo.icono" aria-hidden="true"></i>{{ plazo.texto }}
      </span>
      <span v-if="responsable" class="at__avatar" :title="`Responsable: ${responsable}`" :aria-label="`Responsable: ${responsable}`">{{ iniciales }}</span>
    </div>

    <footer class="at__pie">
      <StatusBadge :estado="ETIQUETA_SEGUIMIENTO[alerta.estado_seguimiento]" :texto="ETIQUETA_SEGUIMIENTO[alerta.estado_seguimiento] || alerta.estado_seguimiento" />
      <BaseButton
        v-if="paso && puede[paso.rol]"
        variante="secundario"
        :icono="paso.icono"
        @click="$emit('accion', { accion: paso.accion, alerta })"
      >
        {{ paso.texto }}
      </BaseButton>
      <span v-else-if="alerta.estado_seguimiento === 'Resuelta'" class="at__cerrada">
        Resuelta {{ fechaRelativa(fechaLocal(alerta.fecha_resolucion)) }}
      </span>
    </footer>
  </article>
</template>

<script setup>
import { computed } from 'vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import PriorityBadge from '@/components/ui/PriorityBadge.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { fecha, fechaRelativa, porcentaje } from '@/utils/formato';
import {
  ETIQUETA_SEGUIMIENTO,
  evolucionDe,
  fechaLocal,
  lugarDe,
  nombreEnfermedad,
  nombreUsuario,
  reincidencias,
  semaforoPlazo,
  siguientePaso,
} from '@/utils/alertaTablero';

const props = defineProps({
  alerta: { type: Object, required: true },
  hoy: { type: String, default: undefined },
  puede: { type: Object, default: () => ({}) },
});

defineEmits(['ver', 'accion']);

const paso = computed(() => siguientePaso(props.alerta));
const plazo = computed(() => semaforoPlazo(props.alerta, props.hoy));
const evolucion = computed(() => evolucionDe(props.alerta));
const avance = computed(() => Math.round(Number(props.alerta.progreso_seguimiento || 0)));
const responsable = computed(() => nombreUsuario(props.alerta.responsable));
const iniciales = computed(() => responsable.value.split(' ').map((p) => p[0]).join('').slice(0, 2).toUpperCase());

const severidad = computed(() => (props.alerta.diagnostico?.nivel_severidad || 'sin registrar').toLowerCase());

const plantas = computed(() => {
  const v = props.alerta.diagnostico?.inspeccion?.pct_plantas_afectadas;

  return v === null || v === undefined || v === '' ? 'plantas afectadas sin registrar' : `${porcentaje(v)} de plantas`;
});

const textoReincidencia = computed(() => {
  const n = reincidencias(props.alerta);

  if (n === null) return 'reincidencia sin dato';
  if (n === 0) return 'sin reincidencia';

  return `reincide ${n} ${n === 1 ? 'vez' : 'veces'}`;
});

</script>

<style scoped>
.at {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 14px;
  background: var(--f-fff);
  border: 1px solid var(--b-e3ebe6);
  border-radius: 16px;
  box-shadow: var(--s-12);
}
.at--resuelta { opacity: 0.85; }
.at__cab { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.at__tiempo { font-size: 12px; color: var(--t-4a6070); }
.at__titulo {
  all: unset;
  cursor: pointer;
  font-weight: 800;
  font-size: 15px;
  color: var(--t-111827);
  line-height: 1.3;
}
.at__titulo:hover, .at__titulo:focus-visible { color: var(--t-1a5c3e); text-decoration: underline; }
.at__lugar { margin: 0; font-size: 13px; color: var(--t-4a6070); overflow-wrap: anywhere; }
.at__datos { margin: 0; display: flex; flex-wrap: wrap; gap: 4px 0; font-size: 12px; color: var(--t-4a6070); }
.at__datos span + span::before { content: '·'; margin: 0 6px; }
.at__evo { margin: 0; display: flex; align-items: center; gap: 6px; font-size: 14px; font-weight: 700; color: var(--t-111827); }
.at__evo span { font-size: 12px; font-weight: 400; color: var(--t-4a6070); }
.at__evo .is-mejor { color: var(--t-1a5c3e); }
.at__evo .is-peor { color: var(--t-b91c1c); }
.at__prog { display: flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 700; color: var(--t-0d3d2b); }
.at__plazo { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.at__avatar { flex: none; margin-left: auto; display: grid; place-items: center; width: 32px; height: 32px; border-radius: 50%; background: var(--f-edfaf4); color: var(--t-0d3d2b); font-size: 12px; font-weight: 800; }
.at__barra { flex: 1; height: 6px; background: var(--f-edfaf4); border-radius: 99px; overflow: hidden; }
.at__barra i { display: block; height: 100%; background: var(--f-1a5c3e); border-radius: 99px; }
.at__aviso { margin: 0; display: flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; padding: 6px 8px; border-radius: 10px; }
.at__aviso--bien { background: var(--f-edfaf4); color: var(--t-1a5c3e); }
.at__aviso--aviso { background: var(--f-fef3c7); color: var(--t-92400e); }
.at__aviso--peligro { background: var(--f-fee2e2); color: var(--t-b91c1c); }
.at__pie { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-top: 2px; }
.at__cerrada { font-size: 12px; color: var(--t-4a6070); }
</style>
