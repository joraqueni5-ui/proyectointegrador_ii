<template>
  <FormDrawer
    :model-value="Boolean(idAlerta)"
    titulo="Registrar revisión"
    :subtitulo="subtitulo"
    :guardando="guardando"
    :texto-guardando="foto ? 'Analizando la foto…' : 'Guardando…'"
    texto-guardar="Registrar revisión"
    :ancho="480"
    @update:model-value="(v) => !v && $emit('cerrar')"
    @guardar="guardar"
  >
    <div class="fa">
      <BaseInput v-model="form.pct" etiqueta="Plantas afectadas" unidad="%" obligatorio inputmode="decimal" :error="errores.pct_plantas_afectadas" mostrar-errores />
      <BaseRadioCards v-model="form.severidad" etiqueta="Severidad observada" obligatorio :opciones="SEVERIDADES" :columnas="2" :error="errores.nivel_severidad" mostrar-errores />

      <div class="fa__foto">
        <span class="fa__etiqueta">Foto de control (opcional)</span>
        <label class="fa__archivo">
          <i class="ti ti-camera" aria-hidden="true"></i>
          <span>{{ foto ? foto.name : 'Tomar o elegir una foto de la hoja' }}</span>
          <input type="file" accept="image/jpeg,image/png,image/webp" capture="environment" @change="elegirFoto" />
        </label>
        <BaseButton v-if="foto" variante="fantasma" icono="ti-trash" @click="foto = null">Quitar foto</BaseButton>
        <p v-if="errores.fotografia" class="fa__error">{{ errores.fotografia }}</p>
      </div>

      <BaseDate v-model="form.fecha" etiqueta="Fecha de la revisión" obligatorio :max="hoy" :error="errores.fecha" mostrar-errores />
      <BaseInput v-model="form.observaciones" etiqueta="Observaciones" multilinea :maxlength="1500" :error="errores.observaciones" mostrar-errores />
      <p v-if="errores.general || errores.estado_seguimiento" class="fa__error" role="alert">
        {{ errores.general || errores.estado_seguimiento }}
        <template v-if="foto"> Puedes quitar la foto y registrar la revisión sin ella.</template>
      </p>
    </div>
  </FormDrawer>
</template>

<script setup>
import { reactive, ref, watch } from 'vue';
import FormDrawer from '@/components/ui/FormDrawer.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDate from '@/components/ui/BaseDate.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseRadioCards from '@/components/ui/BaseRadioCards.vue';
import alertaService from '@/services/modules/alertaService';
import { erroresDe } from '@/utils/errores';
import { SEVERIDADES_OTRAS, SEVERIDADES_PRINCIPALES } from '@/utils/diagnostico';
import { hoyIso } from '@/utils/fechas';
import { aNumero } from '@/utils/numeros';
import '@/styles/seguimiento.css';

const props = defineProps({
  idAlerta: { type: Number, default: null },
  subtitulo: { type: String, default: '' },
});
const emit = defineEmits(['cerrar', 'guardado']);

const SEVERIDADES = [SEVERIDADES_OTRAS[0], ...SEVERIDADES_PRINCIPALES, SEVERIDADES_OTRAS[1]];

const hoy = hoyIso();
const guardando = ref(false);
const errores = ref({});
const foto = ref(null);
const form = reactive({ pct: '', severidad: null, observaciones: '', fecha: hoy });

watch(
  () => props.idAlerta,
  (id) => {
    if (!id) return;

    errores.value = {};
    foto.value = null;
    Object.assign(form, { pct: '', severidad: null, observaciones: '', fecha: hoy });
  },
);

// Al corregir algo se quitan los avisos; se vuelven a calcular al guardar.
watch(form, () => (errores.value = {}), { deep: true });

function elegirFoto(evento) {
  const archivo = evento.target.files?.[0] || null;

  evento.target.value = '';
  errores.value = { ...errores.value, fotografia: '', general: '' };

  if (archivo && archivo.size > 5 * 1024 * 1024) {
    errores.value = { ...errores.value, fotografia: 'La imagen no debe superar los 5 MB.' };

    return;
  }

  foto.value = archivo;
}

async function guardar() {
  const e = {};
  const pct = aNumero(form.pct);

  if (!(pct >= 0 && pct <= 100)) e.pct_plantas_afectadas = 'Indica un porcentaje entre 0 y 100.';
  if (!form.severidad) e.nivel_severidad = 'Elige la severidad observada.';
  if (!form.fecha || form.fecha > hoy) e.fecha = 'Indica una fecha que no sea futura.';

  errores.value = e;

  if (Object.keys(e).length) return;

  const datos = new FormData();

  datos.append('pct_plantas_afectadas', String(pct));
  datos.append('nivel_severidad', form.severidad);
  datos.append('fecha', form.fecha);
  if (form.observaciones.trim()) datos.append('observaciones', form.observaciones.trim());
  if (foto.value) datos.append('fotografia', foto.value);

  guardando.value = true;

  try {
    await alertaService.registrarRevision(props.idAlerta, datos);
    emit('guardado', 'Revisión registrada.');
    emit('cerrar');
  } catch (err) {
    errores.value = erroresDe(err, 'No se pudo registrar la revisión.');
  } finally {
    guardando.value = false;
  }
}
</script>
