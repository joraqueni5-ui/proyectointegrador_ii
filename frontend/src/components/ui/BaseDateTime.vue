<template>
  <fieldset class="ui-fh">
    <legend v-if="etiqueta" class="ui-fh__etiqueta">{{ etiqueta }}<span v-if="obligatorio" class="ui-fh__req" aria-hidden="true"> *</span></legend>
    <div class="ui-fh__campos">
      <BaseDate :model-value="dia" aria-label="Fecha" :min="min.slice(0, 10)" :obligatorio="obligatorio" :disabled="disabled" :error="falta === 'fecha' ? 'Elige también la fecha.' : ''" mostrar-errores @update:model-value="cambiarDia" />
      <BaseTime :model-value="hora" aria-label="Hora" :obligatorio="obligatorio" :disabled="disabled" :error="falta === 'hora' ? 'Elige también la hora.' : ''" mostrar-errores @update:model-value="cambiarHora" />
    </div>
  </fieldset>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import BaseDate from './BaseDate.vue';
import BaseTime from './BaseTime.vue';

// Fecha y hora juntas. v-model 'AAAA-MM-DDTHH:MM' (como el antiguo datetime-local), o '' si falta una parte.
const props = defineProps({
  modelValue: { type: [String, null], default: '' },
  etiqueta: { type: String, default: '' },
  obligatorio: { type: Boolean, default: false },
  min: { type: String, default: '' }, // 'AAAA-MM-DDTHH:MM'
  disabled: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue']);

const dia = ref('');
const hora = ref('');

const falta = computed(() => (dia.value && !hora.value ? 'hora' : !dia.value && hora.value ? 'fecha' : ''));

watch(
  () => props.modelValue,
  (v) => {
    if (v) {
      dia.value = String(v).slice(0, 10);
      hora.value = String(v).slice(11, 16);
    } else if (dia.value && hora.value) {
      dia.value = '';
      hora.value = '';
    }
  },
  { immediate: true }
);

function publicar() {
  emit('update:modelValue', dia.value && hora.value ? `${dia.value}T${hora.value}` : '');
}

function cambiarDia(v) {
  dia.value = v;
  publicar();
}

function cambiarHora(v) {
  hora.value = v;
  publicar();
}
</script>

<style scoped>
.ui-fh {
  min-width: 0;
  margin: 0;
  padding: 0;
  border: 0;
}

.ui-fh__etiqueta {
  margin-bottom: 6px;
  padding: 0;
  font-size: 14px;
  font-weight: 700;
  color: var(--t-111827);
}

.ui-fh__req {
  color: var(--t-b91c1c);
}

.ui-fh__campos {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(200px, 100%), 1fr));
  gap: 10px;
  align-items: start;
}
</style>
