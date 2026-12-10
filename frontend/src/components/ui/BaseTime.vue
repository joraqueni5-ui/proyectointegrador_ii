<template>
  <div ref="raiz" class="ui-hora" :class="{ 'tiene-error': mensaje, 'is-deshabilitado': disabled }">
    <label v-if="etiqueta" class="ui-hora__etiqueta" :for="idCampo">
      {{ etiqueta }}<span v-if="obligatorio" class="ui-hora__req" aria-hidden="true"> *</span>
    </label>

    <div class="ui-hora__caja">
      <input
        :id="idCampo"
        class="ui-hora__control"
        type="text"
        inputmode="numeric"
        autocomplete="off"
        maxlength="5"
        placeholder="HH:MM"
        :value="texto"
        :disabled="disabled"
        :required="obligatorio"
        :aria-label="etiqueta ? undefined : ariaLabel || undefined"
        :aria-invalid="mensaje ? 'true' : undefined"
        :aria-describedby="mensaje ? `${idCampo}-error` : undefined"
        @input="alEscribir"
        @blur="tocado = true"
      />
      <i class="ti ti-clock ui-hora__icono" aria-hidden="true"></i>
    </div>

    <div v-if="atajos.length && !disabled" class="ui-hora__atajos" role="group" aria-label="Horas frecuentes">
      <button v-for="a in atajos" :key="a.valor" type="button" :class="{ 'is-activa': modelValue === a.valor }" :aria-pressed="modelValue === a.valor" @click="usar(a.valor)">
        {{ a.etiqueta }} {{ a.valor }}
      </button>
    </div>

    <p v-if="mensaje" :id="`${idCampo}-error`" class="ui-hora__error" role="alert">{{ mensaje }}</p>
    <p v-else-if="ayuda" class="ui-hora__ayuda">{{ ayuda }}</p>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import { enmascararHora, errorDeHora, registrarCampoInvalido } from '@/utils/fechaCampo';

// Hora en formato de 24 h con máscara HH:MM y píldoras de atajo. v-model 'HH:MM' o ''.
const props = defineProps({
  modelValue: { type: [String, null], default: '' },
  etiqueta: { type: String, default: '' },
  ariaLabel: { type: String, default: '' },
  id: { type: String, default: '' },
  obligatorio: { type: Boolean, default: false },
  ayuda: { type: String, default: '' },
  error: { type: String, default: '' },
  mostrarErrores: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  atajos: {
    type: Array,
    default: () => [
      { etiqueta: 'Mañana', valor: '08:00' },
      { etiqueta: 'Mediodía', valor: '12:00' },
      { etiqueta: 'Tarde', valor: '15:00' },
    ],
  },
});

const emit = defineEmits(['update:modelValue', 'cambio']);

const uid = useId();
const idCampo = computed(() => props.id || `hora-${uid}`);
const raiz = ref(null);
const corta = (v) => (v ? String(v).slice(0, 5) : '');
const texto = ref(corta(props.modelValue));
const tocado = ref(false);

const errorPropio = computed(() => errorDeHora(texto.value));
const mensaje = computed(() => {
  if (errorPropio.value && (tocado.value || texto.value.length === 5)) return errorPropio.value;

  return props.error && (tocado.value || props.mostrarErrores) ? props.error : '';
});

watch(errorPropio, (m) => registrarCampoInvalido(raiz.value, props.disabled ? '' : m));
onMounted(() => registrarCampoInvalido(raiz.value, props.disabled ? '' : errorPropio.value));
onBeforeUnmount(() => registrarCampoInvalido(raiz.value, ''));

watch(
  () => props.modelValue,
  (v) => {
    const h = corta(v);

    if (h !== (errorDeHora(texto.value) ? '' : texto.value)) texto.value = h;
  }
);

function publicar(v) {
  if (v !== corta(props.modelValue)) {
    emit('update:modelValue', v);
    emit('cambio', v);
  }
}

function alEscribir(evento) {
  const nuevo = enmascararHora(evento.target.value);

  texto.value = nuevo;
  evento.target.value = nuevo;
  publicar(nuevo.length === 5 && !errorDeHora(nuevo) ? nuevo : '');
}

function usar(hora) {
  texto.value = hora;
  tocado.value = true;
  publicar(hora);
}
</script>

<style scoped>
.ui-hora {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  align-content: start;
  gap: 6px;
  width: 100%;
  min-width: 0;
}

.ui-hora__etiqueta {
  font-size: 14px;
  font-weight: 700;
  color: var(--t-111827);
}

.ui-hora__req {
  color: var(--t-b91c1c);
}

.ui-hora__caja {
  display: flex;
  align-items: center;
  min-height: 48px;
  background: var(--f-fff);
  border: 2px solid var(--b-cbd5e1);
  border-radius: 12px;
}

.ui-hora__caja:focus-within {
  border-color: var(--b-3da87a);
  box-shadow: 0 0 0 4px rgba(61, 168, 122, 0.14);
}

.tiene-error .ui-hora__caja {
  border-color: var(--b-dc2626);
}

.is-deshabilitado .ui-hora__caja {
  background: var(--f-f4f7f9);
}

.ui-hora .ui-hora__caja .ui-hora__control {
  flex: 1;
  width: auto;
  min-width: 0;
  height: 44px;
  min-height: 0;
  margin: 0;
  padding: 0 8px 0 14px;
  border: 0;
  border-radius: 12px;
  outline: 0;
  background: transparent;
  box-shadow: none;
  font-family: inherit;
  font-size: 15px;
  color: var(--t-111827);
}

.ui-hora__icono {
  padding: 0 14px 0 6px;
  color: var(--t-4a6070);
  font-size: 19px;
}

.ui-hora__atajos {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.ui-hora__atajos button {
  flex: 1 1 auto;
  min-height: 34px;
  padding: 0 12px;
  border: 2px solid var(--b-dce6ed);
  border-radius: 999px;
  background: var(--f-fff);
  font-family: inherit;
  font-size: 12px;
  font-weight: 700;
  color: var(--t-111827);
  cursor: pointer;
}

.ui-hora__atajos button.is-activa {
  background: var(--f-activo-0d3d2b);
  border-color: var(--b-0d3d2b);
  color: var(--t-activo-fff);
}

.ui-hora__error {
  margin: 0;
  font-size: 13px;
  font-weight: 600;
  color: var(--t-b91c1c);
}

.ui-hora__ayuda {
  margin: 0;
  font-size: 12px;
  color: var(--t-4a6070);
}
</style>
