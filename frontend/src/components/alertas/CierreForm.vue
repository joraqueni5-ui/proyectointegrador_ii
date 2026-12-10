<template>
  <FormDrawer
    :model-value="Boolean(modo)"
    :titulo="TITULOS[modo] || ''"
    :subtitulo="subtitulo"
    :guardando="guardando"
    :texto-guardar="modo === 'escalar' ? 'Escalar' : 'Resolver alerta'"
    :ancho="480"
    @update:model-value="(v) => !v && $emit('cerrar')"
    @guardar="guardar"
  >
    <div class="fa">
      <template v-if="modo === 'forzar'">
        <p class="fa__resumen"><strong>Falta evidencia para cerrar:</strong></p>
        <ul class="fa__lista"><li v-for="f in pendientes" :key="f">{{ f }}</li></ul>
      </template>
      <p v-else-if="modo === 'resolver'" class="fa__resumen">Las aplicaciones y la revisión de control cumplen la meta.</p>

      <BaseInput v-model="texto" :etiqueta="ETIQUETAS[modo] || ''" :obligatorio="modo !== 'resolver'" multilinea :maxlength="1000" :error="errores.motivo || errores.justificacion || errores.observaciones" mostrar-errores />
      <p v-if="errores.general || errores.estado_seguimiento" class="fa__error" role="alert">{{ errores.general || errores.estado_seguimiento }}</p>
    </div>
  </FormDrawer>
</template>

<script setup>
import { ref, watch } from 'vue';
import FormDrawer from '@/components/ui/FormDrawer.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import alertaService from '@/services/modules/alertaService';
import { erroresDe } from '@/utils/errores';
import '@/styles/seguimiento.css';

const props = defineProps({
  modo: { type: String, default: '' }, // resolver | forzar | escalar
  idAlerta: { type: Number, default: null },
  subtitulo: { type: String, default: '' },
  pendientes: { type: Array, default: () => [] },
});
const emit = defineEmits(['cerrar', 'guardado']);

const TITULOS = { resolver: 'Resolver alerta', forzar: 'Cerrar sin evidencia completa', escalar: 'Escalar alerta' };
const ETIQUETAS = { resolver: 'Observación de cierre (opcional)', forzar: 'Justificación', escalar: 'Motivo' };
const MINIMOS = { forzar: 30, escalar: 10 };

const texto = ref('');
const errores = ref({});
const guardando = ref(false);

watch(
  () => props.modo,
  () => {
    texto.value = '';
    errores.value = {};
  },
);

async function guardar() {
  const valor = texto.value.trim();
  const minimo = MINIMOS[props.modo] || 0;

  if (valor.length < minimo) {
    errores.value = { motivo: `Escribe al menos ${minimo} caracteres.` };

    return;
  }

  guardando.value = true;

  try {
    if (props.modo === 'escalar') await alertaService.escalar(props.idAlerta, { motivo: valor });
    else await alertaService.resolver(props.idAlerta, props.modo === 'forzar' ? { justificacion: valor } : { observaciones: valor || null });

    emit('guardado', props.modo === 'escalar' ? 'Alerta escalada.' : 'Alerta resuelta.');
    emit('cerrar');
  } catch (e) {
    errores.value = erroresDe(e, 'No se pudo guardar.');
  } finally {
    guardando.value = false;
  }
}
</script>
