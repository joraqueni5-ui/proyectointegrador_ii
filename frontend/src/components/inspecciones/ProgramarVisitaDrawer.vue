<template>
  <FormDrawer
    :model-value="modelValue"
    titulo="Programar visita"
    subtitulo="La visita queda «Programada» en la agenda del técnico."
    :guardando="guardando"
    texto-guardar="Programar visita"
    @update:model-value="(v) => $emit('update:modelValue', v)"
    @guardar="guardar"
  >
    <p v-if="errorGeneral" class="pv-error" role="alert">{{ errorGeneral }}</p>

    <FormSection titulo="¿Dónde?" :columnas="1">
      <BaseSelect
        v-model="form.id_parcela"
        etiqueta="Parcela"
        obligatorio
        placeholder="Busca por nombre, productor, comunidad o código"
        :opciones="opcionesParcela"
        :cargando="cargando"
        :error="mensaje('id_parcela')"
        :mostrar-errores="intento"
        :nota="notaParcela"
      />
    </FormSection>

    <FormSection titulo="¿Quién y cuándo?" :columnas="2">
      <div class="pv-ancho">
        <BaseSelect
          v-model="form.id_usuario"
          etiqueta="Técnico"
          obligatorio
          placeholder="Elige quién hará la visita"
          :opciones="opcionesTecnico"
          :cargando="cargando"
          :error="mensaje('id_usuario')"
          :mostrar-errores="intento"
        />
      </div>
      <BaseDate
        v-model="form.fecha_visita"
        etiqueta="Fecha"
        obligatorio
        :min="hoy"
        ayuda="Desde hoy en adelante."
        :error="mensaje('fecha_visita')"
        :mostrar-errores="intento"
      />
      <BaseTime
        v-model="form.hora_visita"
        etiqueta="Hora"
        obligatorio
        ayuda="Deja al menos 1 hora entre visitas del mismo técnico."
        :error="mensaje('hora_visita')"
        :mostrar-errores="intento"
      />
      <div v-if="ocupadas.length" class="pv-ancho pv-dia" :class="{ 'pv-dia--choque': choque }" role="status">
        <strong>{{ choque ? `Choca con otra visita de ${nombreTecnicoElegido}` : `${nombreTecnicoElegido} ya tiene ese día:` }}</strong>
        <ul>
          <li v-for="v in ocupadas" :key="v.id">{{ horaCorta(v.hora_visita) || 'Sin hora' }} · {{ v.parcela?.nombre_visible || v.parcela?.codigo_parcela }}</li>
        </ul>
      </div>
    </FormSection>

    <FormSection titulo="Motivo" :columnas="1">
      <BaseRadioCards
        v-model="form.motivo"
        etiqueta="Motivo de la visita"
        obligatorio
        :opciones="MOTIVOS"
        :columnas="3"
        :error="mensaje('motivo')"
        :mostrar-errores="intento"
      />
    </FormSection>
  </FormDrawer>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import FormDrawer from '@/components/ui/FormDrawer.vue';
import FormSection from '@/components/ui/FormSection.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import BaseDate from '@/components/ui/BaseDate.vue';
import BaseTime from '@/components/ui/BaseTime.vue';
import BaseRadioCards from '@/components/ui/BaseRadioCards.vue';
import inspeccionService from '@/services/modules/inspeccionService';
import { obtenerMensajeError } from '@/services/errorService';
import { opcionParcela, opcionTecnico } from '@/utils/opcionesSelect';
import { hoyIso } from '@/utils/fechas';
import { MOTIVOS, horaCorta, minutos, nombreTecnico, observacionesConMotivo } from '@/utils/agenda';

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  parcelas: { type: Array, default: () => [] },
  tecnicos: { type: Array, default: () => [] },
  sinVisita: { type: Array, default: () => [] }, // ids de parcelas sin visita hace más de 30 días
  cargando: { type: Boolean, default: false },
  inicial: { type: Object, default: () => ({}) }, // { id_usuario, fecha_visita, id_parcela }
});

const emit = defineEmits(['update:modelValue', 'guardada']);

const hoy = hoyIso();
const vacio = () => ({ id_parcela: null, id_usuario: null, fecha_visita: hoy, hora_visita: '', motivo: 'Rutina' });
const form = reactive(vacio());
const errores = reactive({});
const intento = ref(false);
const guardando = ref(false);
const errorGeneral = ref('');
const delDia = ref([]);
let diaCargado = '';
let cargaDia = null;

const parcela = computed(() => props.parcelas.find((p) => p.id === form.id_parcela) || null);

const opcionesParcela = computed(() => {
  const sin = new Set(props.sinVisita);

  return props.parcelas
    .filter((p) => p.estado !== 'Inactiva')
    .map((p) => ({ ...opcionParcela(p), grupo: sin.has(p.id) ? 'Sin visita hace más de 30 días' : 'Otras parcelas' }))
    .sort((a, b) => (a.grupo === b.grupo ? 0 : a.grupo.startsWith('Sin') ? -1 : 1));
});

const opcionesTecnico = computed(() => props.tecnicos.map(opcionTecnico));

const notaParcela = computed(() => {
  if (!parcela.value) return '';

  return parcela.value.cultivo_activo
    ? `Visita de cultivo: ${parcela.value.cultivo_activo.variedad_papa}.`
    : 'La parcela no tiene un cultivo activo: se programa como visita de pre-siembra.';
});

const nombreTecnicoElegido = computed(() => nombreTecnico(props.tecnicos.find((t) => t.id === form.id_usuario)));

const ocupadas = computed(() => delDia.value.filter((v) => v.estado !== 'No_realizada'));

const choque = computed(() => {
  const m = minutos(form.hora_visita);

  return m !== null && ocupadas.value.some((v) => minutos(v.hora_visita) !== null && Math.abs(minutos(v.hora_visita) - m) < 60);
});

function validar() {
  for (const k of Object.keys(errores)) delete errores[k];

  if (!form.id_parcela) errores.id_parcela = 'Elige la parcela que se va a visitar.';
  if (!form.id_usuario) errores.id_usuario = 'Elige el técnico que hará la visita.';
  if (!form.fecha_visita) errores.fecha_visita = 'Elige la fecha de la visita.';
  else if (form.fecha_visita < hoy) errores.fecha_visita = 'La fecha no puede ser anterior a hoy.';
  if (minutos(form.hora_visita) === null) errores.hora_visita = 'Escribe la hora en formato HH:MM, por ejemplo 09:30.';
  else if (choque.value) errores.hora_visita = `${nombreTecnicoElegido.value} ya tiene otra visita a menos de 1 hora. Elige otra hora u otro técnico.`;
  if (!form.motivo) errores.motivo = 'Elige el motivo de la visita.';

  return !Object.keys(errores).length;
}

const mensaje = (campo) => errores[campo] || '';

function cargarDia() {
  delDia.value = [];
  diaCargado = '';

  if (!form.id_usuario || !form.fecha_visita) return Promise.resolve();

  const clave = `${form.id_usuario}|${form.fecha_visita}`;

  cargaDia = inspeccionService
    .agenda({ desde: form.fecha_visita, hasta: form.fecha_visita, id_usuario: form.id_usuario })
    .then(({ data }) => {
      if (clave !== `${form.id_usuario}|${form.fecha_visita}`) return;
      delDia.value = data?.visitas ?? [];
      diaCargado = clave;
    })
    .catch(() => {
      // Solo es una ayuda: el backend vuelve a validar el choque al guardar.
    });

  return cargaDia;
}

watch(() => [form.id_usuario, form.fecha_visita], cargarDia);
watch(
  () => [form.id_parcela, form.id_usuario, form.fecha_visita, form.hora_visita, form.motivo],
  () => intento.value && validar(),
);

watch(
  () => props.modelValue,
  (abierto) => {
    if (!abierto) return;

    Object.assign(form, vacio(), props.inicial || {});
    for (const k of Object.keys(errores)) delete errores[k];
    intento.value = false;
    errorGeneral.value = '';
    cargarDia();
  },
  { immediate: true },
);

async function guardar() {
  if (guardando.value) return;

  intento.value = true;
  errorGeneral.value = '';

  // El aviso de choque necesita la agenda de ese día: si todavía se está cargando, se espera.
  if (form.id_usuario && form.fecha_visita && diaCargado !== `${form.id_usuario}|${form.fecha_visita}`) await (cargaDia || cargarDia());

  if (!validar()) return;

  const cultivo = parcela.value?.cultivo_activo;

  guardando.value = true;

  try {
    const { data } = await inspeccionService.crear({
      id_parcela: form.id_parcela,
      id_usuario: form.id_usuario,
      fecha_visita: form.fecha_visita,
      hora_visita: horaCorta(form.hora_visita),
      tipo_inspeccion: cultivo ? 'Cultivo' : 'Pre_siembra',
      id_cultivo: cultivo?.id ?? null,
      estado: 'Pendiente',
      observaciones: observacionesConMotivo(form.motivo),
    });

    emit('guardada', data?.inspeccion ?? data);
    emit('update:modelValue', false);
  } catch (e) {
    const del = e?.response?.data?.errors || {};

    for (const [campo, lista] of Object.entries(del)) errores[campo] = Array.isArray(lista) ? lista[0] : String(lista);

    errorGeneral.value = Object.keys(del).length ? 'Revisa los campos marcados.' : obtenerMensajeError(e, 'No se pudo programar la visita.');
  } finally {
    guardando.value = false;
  }
}
</script>

<style scoped>
.pv-ancho { grid-column: 1 / -1; }
.pv-error { margin: 0 0 12px; padding: 10px 12px; border-radius: 12px; background: var(--f-fef2f2); color: var(--t-b91c1c); font-weight: 600; font-size: 13px; }
.pv-dia { padding: 10px 12px; border-radius: 12px; background: var(--f-edfaf4); color: var(--t-0d3d2b); font-size: 13px; }
.pv-dia--choque { background: var(--f-fef2f2); color: var(--t-b91c1c); }
.pv-dia ul { margin: 6px 0 0; padding-left: 18px; }
</style>
