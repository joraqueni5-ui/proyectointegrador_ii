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

    <div v-if="progreso" class="at__prog" :aria-label="`Día ${progreso.dia} de ${progreso.total}`">
      <div class="at__prog-txt">
        <span>Día {{ Math.min(progreso.dia, progreso.total) }} de {{ progreso.total }}</span>
        <span v-if="progreso.excedido" class="at__exc">+{{ progreso.dia - progreso.total }} días</span>
      </div>
      <div class="at__barra"><i :style="{ width: `${progreso.pct}%` }"></i></div>
    </div>

    <p v-if="aviso" class="at__aviso" :class="`at__aviso--${aviso.tono}`">
      <i class="ti ti-clock-exclamation" aria-hidden="true"></i>{{ aviso.texto }}
    </p>

    <footer class="at__pie">
      <StatusBadge :estado="ETIQUETA_SEGUIMIENTO[alerta.estado_seguimiento]" :texto="ETIQUETA_SEGUIMIENTO[alerta.estado_seguimiento] || alerta.estado_seguimiento" />
      <BaseButton
        v-if="paso && puedeGestionar"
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
  avisoSeguimiento,
  fechaLocal,
  lugarDe,
  nombreEnfermedad,
  progresoDias,
  reincidencias,
  siguientePaso,
} from '@/utils/alertaTablero';

const props = defineProps({
  alerta: { type: Object, required: true },
  hoy: { type: String, default: undefined },
  puedeGestionar: { type: Boolean, default: false },
});

defineEmits(['ver', 'accion']);

const paso = computed(() => siguientePaso(props.alerta));
const aviso = computed(() => avisoSeguimiento(props.alerta, props.hoy));
const progreso = computed(() =>
  ['En_tratamiento', 'En_seguimiento'].includes(props.alerta.estado_seguimiento) ? progresoDias(props.alerta, props.hoy) : null,
);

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
.at__prog-txt { display: flex; justify-content: space-between; font-size: 12px; font-weight: 700; color: var(--t-0d3d2b); margin-bottom: 4px; }
.at__exc { color: var(--t-b91c1c); }
.at__barra { height: 6px; background: var(--f-edfaf4); border-radius: 99px; overflow: hidden; }
.at__barra i { display: block; height: 100%; background: var(--f-1a5c3e); border-radius: 99px; }
.at__aviso { margin: 0; display: flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; padding: 6px 8px; border-radius: 10px; }
.at__aviso--aviso { background: var(--f-fef3c7); color: var(--t-92400e); }
.at__aviso--peligro { background: var(--f-fee2e2); color: var(--t-b91c1c); }
.at__pie { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-top: 2px; }
.at__cerrada { font-size: 12px; color: var(--t-4a6070); }
</style>
