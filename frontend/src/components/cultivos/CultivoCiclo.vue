<template>
  <div class="cc" :class="[`cc--${tono}`, { 'cc--compacto': compacto }]">
    <template v-if="cultivo.estado === 'Activo'">
      <p class="cc__cabeza">
        <strong>{{ p.dia ? `Día ${numero(p.dia, { decimales: 0 })}` : 'Sin fecha de siembra' }}</strong>
        <span>{{ etapa ? etapa.nombre : 'Sin etapa registrada' }}</span>
      </p>

      <div
        class="cc__pista"
        role="progressbar"
        :aria-valuenow="p.porcentaje"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-label="`Avance del ciclo: ${p.porcentaje} %`"
      >
        <i :style="{ width: p.porcentaje + '%' }"></i>
      </div>

      <p class="cc__pie">
        <span>Siembra {{ fechaCorta(cultivo.fecha_siembra) }}</span>
        <span v-if="p.ciclo?.fuente === 'estimada'">Cosecha estimada {{ fechaCorta(cultivo.fecha_estimada_cosecha) }}</span>
        <span v-else-if="p.ciclo">Ciclo típico {{ p.ciclo.dias }} días</span>
      </p>

      <p v-if="p.faltan !== null && p.faltan < 0 && p.ciclo?.fuente === 'estimada'" class="cc__aviso">
        <i class="ti ti-clock-exclamation" aria-hidden="true"></i>
        La cosecha estimada pasó hace {{ -p.faltan }} {{ -p.faltan === 1 ? 'día' : 'días' }}.
      </p>
      <p v-else-if="!compacto && p.faltan !== null && p.faltan >= 0 && p.ciclo?.fuente === 'estimada'" class="cc__nota">
        Faltan {{ p.faltan }} {{ p.faltan === 1 ? 'día' : 'días' }} para la cosecha estimada.
      </p>
      <p v-if="!compacto && p.segunDias && p.segunDias.id !== etapa?.id" class="cc__nota">
        Por los días desde la siembra correspondería «{{ p.segunDias.nombre }}» (referencial, según el catálogo de etapas).
      </p>
    </template>

    <template v-else>
      <div class="cc__pista" aria-hidden="true"><i style="width: 100%"></i></div>
      <p class="cc__pie cc__pie--fin">
        <span>Siembra {{ fechaCorta(cultivo.fecha_siembra) }}</span>
        <span v-if="cultivo.estado === 'Cosechado'">{{ textoCosecha }}</span>
        <span v-else>{{ cultivo.estado === 'Perdido' ? 'Cultivo perdido' : 'Cultivo abandonado' }}</span>
      </p>
    </template>
  </div>
</template>

<script setup>
import { hoyIso } from '@/utils/fechas';
import { computed } from 'vue';
import { etapaDe, progresoCultivo } from '@/utils/cultivo';
import { fecha, numero, toneladas } from '@/utils/formato';

// Barra del ciclo de un cultivo: día desde la siembra, avance hasta la cosecha estimada (o el ciclo
// típico del catálogo) y etapa registrada. En cultivos cerrados resume cómo terminó.
const props = defineProps({
  cultivo: { type: Object, required: true },
  etapas: { type: Array, default: () => [] },
  compacto: { type: Boolean, default: false },
});

const p = computed(() => progresoCultivo(props.cultivo, props.etapas));
const etapa = computed(() => etapaDe(props.cultivo));

const tono = computed(() => {
  const e = props.cultivo.estado;

  if (e === 'Cosechado') return 'cosechado';
  if (e === 'Perdido') return 'perdido';
  if (e === 'Abandonado') return 'abandonado';

  return p.value.faltan !== null && p.value.faltan < 0 && p.value.ciclo?.fuente === 'estimada' ? 'atrasado' : 'activo';
});

// "12 ago." si es del año en curso; si no, "12 ago. 2025".
const fechaCorta = (v) => {
  const texto = fecha(v);

  return String(v ?? '').slice(0, 4) === hoyIso().slice(0, 4) ? texto.replace(/ \d{4}$/, '') : texto;
};

const textoCosecha = computed(() => {
  const n = Number(props.cultivo.cosechas_count || 0);

  if (!n) return 'Cosechado (sin cosecha registrada)';

  return `${toneladas(props.cultivo.produccion_toneladas)} en ${n} ${n === 1 ? 'cosecha' : 'cosechas'} · última ${fechaCorta(props.cultivo.ultima_cosecha)}`;
});
</script>

<style scoped>
.cc {
  --cc-color: var(--t-1a5c3e);
  display: grid;
  gap: 8px;
}

.cc--atrasado {
  --cc-color: var(--t-d97706);
}

.cc--cosechado {
  --cc-color: var(--t-2e7d5a);
}

.cc--perdido {
  --cc-color: var(--t-b91c1c);
}

.cc--abandonado {
  --cc-color: var(--t-8ba3b5);
}

.cc__cabeza {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 10px;
  margin: 0;
  font-size: 13px;
  color: var(--t-4a6070);
}

.cc__cabeza strong {
  font-size: 15px;
  color: var(--t-111827);
  white-space: nowrap;
}

.cc__cabeza span {
  text-align: right;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.cc__pista {
  height: 8px;
  border-radius: 999px;
  background: var(--f-dce6ed);
  overflow: hidden;
}

.cc__pista i {
  display: block;
  height: 100%;
  min-width: 8px;
  border-radius: 999px;
  background: var(--cc-color);
}

.cc__pie {
  display: flex;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 4px 12px;
  margin: 0;
  font-size: 12px;
  color: var(--t-4a6070);
}

.cc__aviso {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  padding: 6px 10px;
  border-radius: 10px;
  background: var(--f-fffbeb);
  color: var(--t-92400e);
  font-size: 12px;
  font-weight: 700;
}

.cc__nota {
  margin: 0;
  font-size: 12px;
  color: var(--t-4a6070);
}
</style>
