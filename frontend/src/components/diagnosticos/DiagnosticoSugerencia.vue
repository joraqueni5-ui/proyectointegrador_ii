<template>
  <section class="ds">
    <h3 class="ds__titulo">La IA sugiere</h3>

    <div class="ds__principal">
      <svg class="ds__anillo" width="96" height="96" viewBox="0 0 96 96" role="img" :aria-label="`Confianza ${porcentaje(confianza, 1)}`">
        <circle cx="48" cy="48" r="40" fill="none" style="stroke: var(--graf-pista)" stroke-width="10" />
        <circle
          cx="48"
          cy="48"
          r="40"
          fill="none"
          :style="{ stroke: color }"
          stroke-width="10"
          stroke-linecap="round"
          :stroke-dasharray="`${(Math.max(0, Math.min(100, confianza ?? 0)) / 100) * 251.3} 251.3`"
          transform="rotate(-90 48 48)"
        />
        <text x="48" y="53" text-anchor="middle" font-size="18" font-weight="800" style="fill: var(--graf-texto)">{{ confianza !== null ? `${Math.round(confianza)} %` : '—' }}</text>
      </svg>
      <div>
        <strong class="ds__nombre" :style="{ color }">{{ diagnostico.enfermedad?.nombre_comun || 'Sin resultado' }}</strong>
        <em v-if="diagnostico.enfermedad?.nombre_cientifico" class="ds__cientifico">{{ diagnostico.enfermedad.nombre_cientifico }}</em>
        <StatusBadge v-if="duda" tono="ambar" texto="Con duda" class="ds__duda" />
      </div>
    </div>

    <ul v-if="top3.length" class="ds__barras" aria-label="Probabilidad de cada clase">
      <li v-for="(t, i) in top3" :key="t.nombre">
        <span class="ds__barra-cabeza"><span>{{ t.nombre }}</span><b>{{ porcentaje(t.confianza, 1) }}</b></span>
        <span class="ds__barra"><i :style="{ width: Math.max(1, Math.min(100, t.confianza)) + '%', background: i === 0 ? color : 'var(--graf-neutro)' }"></i></span>
      </li>
    </ul>
    <p v-else class="ds__nota">Este diagnóstico no guardó la probabilidad de cada clase.</p>

    <p class="ds__linea">
      <span>{{ diagnostico.modelo_version || 'Modelo sin versión' }}</span>
      <span v-if="calibrado !== null">· confianza {{ calibrado ? 'calibrada' : 'sin calibrar' }}</span>
      <span v-if="margen !== null">· margen {{ numero(margen, { decimales: 1 }) }} pts</span>
    </p>
  </section>
</template>

<script setup>
import { computed } from 'vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { numero, porcentaje } from '@/utils/formato';
import { colorEnfermedad, margenDe, tieneDuda, top3De } from '@/utils/diagnostico';

const props = defineProps({
  diagnostico: { type: Object, required: true },
});

const confianza = computed(() => {
  const n = Number(props.diagnostico.porcentaje_confianza);

  return Number.isFinite(n) ? n : null;
});
const color = computed(() => colorEnfermedad(props.diagnostico.enfermedad));
const top3 = computed(() => top3De(props.diagnostico));
const margen = computed(() => margenDe(props.diagnostico));
const duda = computed(() => tieneDuda(props.diagnostico));
const calibrado = computed(() => {
  const c = props.diagnostico.detalle_inferencia?.modelo?.calibrado;

  return c === undefined || c === null ? null : Boolean(c);
});
</script>

<style scoped>
.ds {
  display: grid;
  gap: 14px;
  padding: 18px;
  background: var(--f-fff);
  border-radius: 20px;
}

.ds__titulo {
  margin: 0;
  font-size: 17px;
  font-weight: 700;
}

.ds__principal {
  display: flex;
  align-items: center;
  gap: 16px;
}

.ds__anillo {
  flex: none;
}

.ds__nombre {
  display: block;
  font-size: 24px;
  font-weight: 800;
  line-height: 1.15;
}

.ds__cientifico {
  display: block;
  margin-top: 2px;
  font-size: 14px;
  color: var(--t-4a6070);
}

.ds__duda {
  margin-top: 8px;
}

.ds__barras {
  display: grid;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ds__barra-cabeza {
  display: flex;
  justify-content: space-between;
  margin-bottom: 4px;
  font-size: 13px;
}

.ds__barra {
  display: block;
  height: 8px;
  border-radius: 999px;
  background: var(--f-eef2f6);
  overflow: hidden;
}

.ds__barra i {
  display: block;
  height: 100%;
  border-radius: 999px;
}

.ds__nota,
.ds__linea {
  margin: 0;
  font-size: 12px;
  color: var(--t-4a6070);
}

.ds__linea {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}
</style>
