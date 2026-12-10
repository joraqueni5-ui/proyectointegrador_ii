<template>
  <FormDrawer
    :model-value="modelValue"
    :titulo="enfermedad ? 'Editar enfermedad' : 'Nueva enfermedad'"
    :subtitulo="enfermedad ? enfermedad.nombre_comun : 'Se agrega al catálogo para corregir diagnósticos y emitir alertas.'"
    :guardando="guardando"
    :texto-guardar="enfermedad ? 'Guardar cambios' : 'Crear enfermedad'"
    @update:model-value="(v) => $emit('update:modelValue', v)"
    @guardar="guardar"
  >
    <p v-if="errorGeneral" class="ef-error" role="alert">{{ errorGeneral }}</p>
    <p v-if="esDeLaCnn" class="ef-nota"><i class="ti ti-lock" aria-hidden="true"></i> Es una de las 3 clases que reconoce la CNN: su código no se puede cambiar.</p>

    <FormSection titulo="Identificación" :columnas="2">
      <div class="ef-ancho">
        <BaseInput v-model="form.nombre_comun" etiqueta="Nombre común" obligatorio maxlength="150" placeholder="Ej.: Tizón tardío" :error="mensaje('nombre_comun')" :mostrar-errores="intento" @blur="validarCampo('nombre_comun')" />
      </div>
      <BaseInput v-model="form.nombre_cientifico" etiqueta="Nombre científico" maxlength="200" placeholder="Ej.: Phytophthora infestans" :error="mensaje('nombre_cientifico')" :mostrar-errores="intento" @blur="validarCampo('nombre_cientifico')" />
      <BaseInput v-model="form.codigo_enfermedad" etiqueta="Código" obligatorio maxlength="20" placeholder="Ej.: ROYA-01" ayuda="Único. Se guarda en mayúsculas." :disabled="esDeLaCnn" :error="mensaje('codigo_enfermedad')" :mostrar-errores="intento" @blur="mayusculas" />
      <div class="ef-ancho">
        <BaseRadioCards v-model="form.tipo" etiqueta="Tipo" obligatorio :opciones="TIPOS" :columnas="5" :error="mensaje('tipo')" :mostrar-errores="intento" />
      </div>
      <div class="ef-ancho">
        <BaseRadioCards v-model="form.nivel_riesgo_base" etiqueta="Riesgo base" obligatorio :opciones="RIESGOS" :columnas="4" :error="mensaje('nivel_riesgo_base')" :mostrar-errores="intento" />
      </div>
    </FormSection>

    <FormSection titulo="Para el agrónomo">
      <BaseInput v-model="form.sintomas" etiqueta="Síntomas" multilinea :filas="3" placeholder="Cómo se ve en la hoja y en la planta." />
      <BaseInput v-model="form.medidas_control" etiqueta="Medidas de control" multilinea :filas="4" placeholder="Prácticas y tratamientos; se copian en la alerta." ayuda="Este texto aparece en las alertas que genera la enfermedad." />
      <BaseInput v-model="form.descripcion" etiqueta="Descripción" multilinea :filas="3" />
    </FormSection>
  </FormDrawer>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import FormDrawer from '@/components/ui/FormDrawer.vue';
import FormSection from '@/components/ui/FormSection.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseRadioCards from '@/components/ui/BaseRadioCards.vue';
import { CODIGOS_CNN } from '@/config/referenciasEnfermedades';
import { longitud, requerido, unoDe, useValidacion } from '@/utils/validaciones';

// Crear y editar enfermedades. Mismas reglas que Store/UpdateEnfermedadRequest. La foto de
// referencia no se edita aquí (las fotos viven en public/referencias, no en la base).
const props = defineProps({
  modelValue: { type: Boolean, default: false },
  enfermedad: { type: Object, default: null },
  guardando: { type: Boolean, default: false },
  erroresServidor: { type: Object, default: () => ({}) },
  errorGeneral: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue', 'guardar']);

const TIPOS = ['Hongo', 'Bacteria', 'Virus', 'Nematodo', 'Otro'].map((t) => ({ valor: t, titulo: t }));
const RIESGOS = [
  { valor: 'Bajo', titulo: 'Bajo' },
  { valor: 'Medio', titulo: 'Medio' },
  { valor: 'Alto', titulo: 'Alto', descripcion: 'Siempre genera alerta.' },
  { valor: 'Critico', titulo: 'Crítico', descripcion: 'Siempre genera alerta.' },
];

const vacio = () => ({ nombre_comun: '', nombre_cientifico: '', codigo_enfermedad: '', tipo: null, nivel_riesgo_base: null, sintomas: '', medidas_control: '', descripcion: '' });

const form = reactive(vacio());
const intento = ref(false);
const esDeLaCnn = computed(() => Boolean(props.enfermedad && CODIGOS_CNN.includes(props.enfermedad.codigo_enfermedad)));

const esquema = {
  nombre_comun: [requerido('Escribe el nombre común de la enfermedad.'), longitud(0, 150, 'El nombre común')],
  nombre_cientifico: [longitud(0, 200, 'El nombre científico')],
  codigo_enfermedad: [requerido('Escribe un código único (por ejemplo ROYA-01).'), longitud(0, 20, 'El código')],
  tipo: [requerido('Elige el tipo de enfermedad.'), unoDe(TIPOS.map((t) => t.valor), 'El tipo no es válido.')],
  nivel_riesgo_base: [requerido('Elige el riesgo base.'), unoDe(RIESGOS.map((r) => r.valor), 'El riesgo no es válido.')],
};

const { errores, validarCampo, validarTodo, limpiar } = useValidacion(form, esquema);
const mensaje = (campo) => errores[campo] || props.erroresServidor?.[campo] || '';

watch(
  () => [props.modelValue, props.enfermedad],
  ([abierto]) => {
    if (!abierto) return;

    intento.value = false;
    limpiar();

    const e = props.enfermedad;

    Object.assign(form, e
      ? {
          nombre_comun: e.nombre_comun || '',
          nombre_cientifico: e.nombre_cientifico || '',
          codigo_enfermedad: e.codigo_enfermedad || '',
          tipo: e.tipo || null,
          nivel_riesgo_base: e.nivel_riesgo_base === 'Crítico' ? 'Critico' : e.nivel_riesgo_base || null,
          sintomas: e.sintomas || '',
          medidas_control: e.medidas_control || '',
          descripcion: e.descripcion || '',
        }
      : vacio());
  },
  { immediate: true }
);

watch(
  form,
  () => {
    for (const campo of Object.keys(esquema)) if (errores[campo]) validarCampo(campo);
  },
  { deep: true }
);

watch(
  () => props.erroresServidor,
  (e) => {
    if (Object.keys(e || {}).length) intento.value = true;
  }
);

function mayusculas() {
  form.codigo_enfermedad = String(form.codigo_enfermedad).trim().toUpperCase();
  validarCampo('codigo_enfermedad');
}

const texto = (v) => String(v ?? '').trim();

function guardar() {
  intento.value = true;
  mayusculas();

  if (!validarTodo()) return;

  emit('guardar', {
    nombre_comun: texto(form.nombre_comun).replace(/\s{2,}/g, ' '),
    nombre_cientifico: texto(form.nombre_cientifico) || null,
    codigo_enfermedad: texto(form.codigo_enfermedad).toUpperCase(),
    tipo: form.tipo,
    nivel_riesgo_base: form.nivel_riesgo_base,
    sintomas: texto(form.sintomas) || null,
    medidas_control: texto(form.medidas_control) || null,
    descripcion: texto(form.descripcion) || null,
  });
}
</script>

<style scoped>
.ef-ancho {
  grid-column: 1 / -1;
}

.ef-error {
  margin: 0;
  padding: 12px 14px;
  background: var(--f-fef2f2);
  color: var(--t-b91c1c);
  border-radius: 12px;
  font-size: 13px;
  font-weight: 600;
}

.ef-nota {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 10px 12px;
  border-radius: 12px;
  background: var(--f-eff6ff);
  color: var(--t-1d4ed8);
  font-size: 13px;
  font-weight: 600;
}
</style>
