<template>
  <div ref="raiz" class="ui-fecha" :class="[`ui-fecha--${variante}`, { 'tiene-error': mensaje, 'is-deshabilitado': disabled }]">
    <label v-if="etiqueta" class="ui-fecha__etiqueta" :for="idCampo">
      {{ etiqueta }}<span v-if="obligatorio" class="ui-fecha__req" aria-hidden="true"> *</span>
    </label>

    <div class="ui-fecha__caja">
      <input
        :id="idCampo"
        class="ui-fecha__control"
        type="text"
        inputmode="numeric"
        autocomplete="off"
        maxlength="10"
        placeholder="dd/mm/aaaa"
        :value="texto"
        :disabled="disabled"
        :required="obligatorio"
        :aria-label="etiqueta ? undefined : ariaLabel || undefined"
        :aria-invalid="mensaje ? 'true' : undefined"
        :aria-describedby="mensaje ? `${idCampo}-error` : ayuda ? `${idCampo}-ayuda` : undefined"
        @input="alEscribir"
        @blur="alSalir"
      />
      <button type="button" class="ui-fecha__boton" :disabled="disabled" :aria-label="`Abrir calendario${etiqueta ? ': ' + etiqueta : ''}`" @click="abrirCalendario">
        <i class="ti ti-calendar" aria-hidden="true"></i>
      </button>
      <!-- Selector nativo oculto: lo abre el botón -->
      <input ref="nativo" class="ui-fecha__nativo" type="date" tabindex="-1" aria-hidden="true" :value="modelValue ? String(modelValue).slice(0, 10) : ''" :min="min || undefined" :max="max || undefined" :disabled="disabled" @input="alElegir" />
    </div>

    <p v-if="mensaje" :id="`${idCampo}-error`" class="ui-fecha__error" role="alert">{{ mensaje }}</p>
    <p v-else-if="ayuda" :id="`${idCampo}-ayuda`" class="ui-fecha__ayuda">{{ ayuda }}</p>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import { dmaAIso, enmascararFecha, errorDeFecha, isoADma, registrarCampoInvalido } from '@/utils/fechaCampo';

// Fecha con máscara dd/mm/aaaa y botón de calendario. v-model siempre en AAAA-MM-DD ('' si está vacía
// o mal escrita). Valida que la fecha exista y respete min/max.
const props = defineProps({
  modelValue: { type: [String, null], default: '' },
  etiqueta: { type: String, default: '' },
  ariaLabel: { type: String, default: '' },
  id: { type: String, default: '' },
  obligatorio: { type: Boolean, default: false },
  min: { type: String, default: '' },
  max: { type: String, default: '' },
  ayuda: { type: String, default: '' },
  error: { type: String, default: '' },
  mostrarErrores: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  variante: { type: String, default: 'formulario' }, // formulario | filtro
});

const emit = defineEmits(['update:modelValue', 'cambio', 'blur']);

const uid = useId();
const idCampo = computed(() => props.id || `fecha-${uid}`);
const raiz = ref(null);
const nativo = ref(null);
const texto = ref(isoADma(props.modelValue));
const tocado = ref(false);

const errorPropio = computed(() => errorDeFecha(texto.value, { min: props.min, max: props.max }));

// El error de escritura aparece al salir del campo (o al completar los 10 caracteres).
const mensaje = computed(() => {
  if (errorPropio.value && (tocado.value || texto.value.length === 10)) return errorPropio.value;

  return props.error && (tocado.value || props.mostrarErrores) ? props.error : '';
});

watch(errorPropio, (m) => registrarCampoInvalido(raiz.value, props.disabled ? '' : m));
onMounted(() => registrarCampoInvalido(raiz.value, props.disabled ? '' : errorPropio.value));
onBeforeUnmount(() => registrarCampoInvalido(raiz.value, ''));

// Cambios desde fuera (editar un registro, limpiar filtros)
watch(
  () => props.modelValue,
  (v) => {
    const iso = v ? String(v).slice(0, 10) : '';

    if (iso !== (dmaAIso(texto.value) || '')) texto.value = isoADma(iso);
  }
);

function publicar(iso) {
  if (iso !== (props.modelValue || '')) {
    emit('update:modelValue', iso);
    emit('cambio', iso);
  }
}

function alEscribir(evento) {
  const nuevo = enmascararFecha(evento.target.value);

  texto.value = nuevo;
  evento.target.value = nuevo;

  if (nuevo === '') publicar('');
  else publicar(dmaAIso(nuevo) || ''); // incompleta o inexistente: vacío (y el campo queda marcado)
}

function alSalir(evento) {
  tocado.value = true;
  emit('blur', evento);
}

function alElegir(evento) {
  const iso = evento.target.value;

  texto.value = isoADma(iso);
  tocado.value = true;
  publicar(iso);
}

function abrirCalendario() {
  const campo = nativo.value;

  if (!campo) return;

  try {
    campo.showPicker();
  } catch {
    // navegadores sin showPicker()
    campo.focus();
    campo.click();
  }
}
</script>

<style scoped>
.ui-fecha {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  align-content: start;
  gap: 6px;
  width: 100%;
  min-width: 0;
}

.ui-fecha__etiqueta {
  font-size: 14px;
  font-weight: 700;
  color: var(--t-111827);
}

.ui-fecha__req {
  color: var(--t-b91c1c);
}

.ui-fecha__caja {
  position: relative;
  display: flex;
  align-items: center;
  min-height: 48px;
  background: var(--f-fff);
  border: 2px solid var(--b-cbd5e1);
  border-radius: 12px;
}

.ui-fecha__caja:focus-within {
  border-color: var(--b-3da87a);
  box-shadow: 0 0 0 4px rgba(61, 168, 122, 0.14);
}

.tiene-error .ui-fecha__caja {
  border-color: var(--b-dc2626);
}

.is-deshabilitado .ui-fecha__caja {
  background: var(--f-f4f7f9);
}

/* Estas reglas pisan los estilos de "input" de cada módulo */
.ui-fecha .ui-fecha__caja .ui-fecha__control {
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

.ui-fecha__boton {
  flex: none;
  width: 44px;
  height: 44px;
  border: 0;
  border-radius: 10px;
  background: transparent;
  color: var(--t-1a5c3e);
  font-size: 19px;
  cursor: pointer;
}

.ui-fecha__boton:hover:not(:disabled) {
  background: var(--f-edfaf4);
}

.ui-fecha__boton:focus-visible {
  outline: 3px solid var(--b-3da87a);
}

.ui-fecha__boton:disabled {
  color: var(--t-8ba3b5);
  cursor: not-allowed;
}

.ui-fecha .ui-fecha__caja .ui-fecha__nativo {
  position: absolute;
  right: 22px;
  bottom: 0;
  width: 1px;
  height: 1px;
  min-height: 0;
  padding: 0;
  border: 0;
  opacity: 0;
  pointer-events: none;
}

.ui-fecha--filtro .ui-fecha__caja {
  min-height: 42px;
  border-width: 1px;
  border-radius: 10px;
}

.ui-fecha--filtro .ui-fecha__caja .ui-fecha__control {
  height: 38px;
  font-size: 14px;
}

.ui-fecha--filtro .ui-fecha__etiqueta {
  font-size: 12px;
  color: var(--t-4a6070);
}

.ui-fecha--filtro .ui-fecha__boton {
  width: 38px;
  height: 38px;
}

.ui-fecha__error {
  margin: 0;
  font-size: 13px;
  font-weight: 600;
  color: var(--t-b91c1c);
}

.ui-fecha__ayuda {
  margin: 0;
  font-size: 12px;
  color: var(--t-4a6070);
}
</style>
