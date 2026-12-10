<template>
  <FormDrawer
    :model-value="modelValue"
    :titulo="cultivo ? 'Editar cultivo' : 'Nuevo cultivo'"
    :subtitulo="cultivo ? `${cultivo.variedad_papa} · ${cultivo.parcela?.nombre_visible || cultivo.parcela?.codigo_parcela || ''}` : 'La siembra de una variedad en una parcela. Empieza como cultivo activo.'"
    :guardando="guardando"
    :texto-guardar="cultivo ? 'Guardar cambios' : 'Registrar cultivo'"
    @update:model-value="(v) => $emit('update:modelValue', v)"
    @guardar="guardar"
  >
    <p v-if="errorGeneral" class="cf-error" role="alert">{{ errorGeneral }}</p>

    <FormSection titulo="Parcela y variedad" :columnas="2">
      <div class="cf-ancho">
        <BaseSelect
          v-model="form.id_parcela"
          etiqueta="Parcela"
          obligatorio
          placeholder="Busca por nombre, productor, comunidad o código"
          :opciones="opcionesParcela"
          :disabled="!opcionesParcela.length"
          motivo-deshabilitado="Todas las parcelas activas ya tienen un cultivo activo. Cambia el estado de uno a Cosechado, Perdido o Abandonado para liberar su parcela."
          pie="Solo se muestran parcelas activas sin otro cultivo activo."
          :error="mensaje('id_parcela')"
          :mostrar-errores="intento"
        />
      </div>

      <div class="cf-ancho">
        <BaseInput
          v-model="form.variedad_papa"
          etiqueta="Variedad de papa"
          obligatorio
          maxlength="120"
          placeholder="Ej.: Waych'a, Huaycha, Desiree"
          :error="mensaje('variedad_papa')"
          :mostrar-errores="intento"
          @blur="validarCampo('variedad_papa')"
        />
        <div v-if="sugerencias.length" class="cf-chips" aria-label="Variedades ya registradas">
          <span>Usadas antes:</span>
          <button v-for="v in sugerencias" :key="v" type="button" class="cf-chip" :class="{ 'is-elegida': v === form.variedad_papa.trim() }" @click="elegirVariedad(v)">{{ v }}</button>
        </div>
      </div>

      <BaseDate
        v-model="form.fecha_siembra"
        etiqueta="Fecha de siembra"
        obligatorio
        :max="hoy"
        ayuda="No puede ser una fecha futura."
        :error="mensaje('fecha_siembra')"
        :mostrar-errores="intento"
        @blur="validarCampo('fecha_siembra')"
      />
      <BaseDate
        v-model="form.fecha_estimada_cosecha"
        etiqueta="Cosecha estimada"
        :min="form.fecha_siembra || ''"
        :ayuda="ayudaCosecha"
        :error="mensaje('fecha_estimada_cosecha')"
        :mostrar-errores="intento"
        @blur="validarCampo('fecha_estimada_cosecha')"
      />
    </FormSection>

    <FormSection titulo="Semilla y etapa" :columnas="2">
      <BaseInput
        v-model="form.cantidad_semilla_kg"
        etiqueta="Semilla sembrada"
        unidad="kg"
        inputmode="decimal"
        placeholder="Ej.: 1200"
        ayuda="Entre 0,01 y 100.000 kg."
        :error="mensaje('cantidad_semilla_kg')"
        :mostrar-errores="intento"
        @blur="validarCampo('cantidad_semilla_kg')"
      />
      <BaseInput
        v-model="form.procedencia_semilla"
        etiqueta="Procedencia de la semilla"
        maxlength="150"
        placeholder="Ej.: propia, certificada, de la comunidad"
        :error="mensaje('procedencia_semilla')"
        :mostrar-errores="intento"
        @blur="validarCampo('procedencia_semilla')"
      />
      <div class="cf-ancho">
        <BaseSelect
          v-model="form.id_etapa_fenologica"
          etiqueta="Etapa fenológica actual"
          placeholder="Sin etapa registrada"
          limpiable
          :opciones="opcionesEtapa"
          :nota="notaEtapa"
          :error="mensaje('id_etapa_fenologica')"
          :mostrar-errores="intento"
        />
      </div>
    </FormSection>

    <FormSection titulo="Notas">
      <BaseInput v-model="form.observaciones" etiqueta="Observaciones" multilinea :filas="3" placeholder="Condiciones de la siembra, abonado, etc." />
    </FormSection>
  </FormDrawer>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import FormDrawer from '@/components/ui/FormDrawer.vue';
import FormSection from '@/components/ui/FormSection.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseDate from '@/components/ui/BaseDate.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import { errorDeFechas } from '@/utils/fechaCampo';
import { fecha } from '@/utils/formato';
import { hoyIso, sumarDias } from '@/utils/fechas';
import { diaDeCultivo, etapaSegunDias } from '@/utils/cultivo';
import { opcionEtapa, opcionParcela } from '@/utils/opcionesSelect';
import { longitud, numeroEntre, requerido, useValidacion } from '@/utils/validaciones';

// Crear y editar cultivos. Mismas reglas que Store/UpdateCultivoVariedadRequest; el estado no se
// cambia aquí (tiene su propio diálogo) y los errores del servidor aparecen bajo cada campo.
const props = defineProps({
  modelValue: { type: Boolean, default: false },
  cultivo: { type: Object, default: null },
  parcelas: { type: Array, default: () => [] },
  etapas: { type: Array, default: () => [] },
  variedades: { type: Array, default: () => [] }, // [nombre] ordenadas por uso
  parcelaInicial: { type: [Number, String, null], default: null },
  guardando: { type: Boolean, default: false },
  erroresServidor: { type: Object, default: () => ({}) },
  errorGeneral: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue', 'guardar']);

const vacio = () => ({
  id_parcela: null, variedad_papa: '', fecha_siembra: '', fecha_estimada_cosecha: '', cantidad_semilla_kg: '',
  procedencia_semilla: '', id_etapa_fenologica: null, observaciones: '',
});

const form = reactive(vacio());
const intento = ref(false);
const hoy = ref(hoyIso());

const esquema = {
  id_parcela: [(v) => (v ? '' : 'Elige la parcela donde se sembró.')],
  variedad_papa: [requerido('Escribe la variedad de papa sembrada.'), longitud(0, 120, 'La variedad')],
  fecha_siembra: [
    requerido('Indica la fecha de siembra.'),
    (v) => (v && v > hoy.value ? `La fecha de siembra no puede ser posterior a hoy (${fecha(hoy.value)}).` : ''),
  ],
  fecha_estimada_cosecha: [
    (v, f) => (v && f.fecha_siembra && v < f.fecha_siembra ? 'La cosecha estimada debe ser igual o posterior a la fecha de siembra.' : ''),
  ],
  cantidad_semilla_kg: [numeroEntre(0.01, 100000, 'La cantidad de semilla', 'kg')],
  procedencia_semilla: [longitud(0, 150, 'La procedencia')],
  id_etapa_fenologica: [],
};

const { errores, validarCampo, validarTodo, limpiar } = useValidacion(form, esquema);
const mensaje = (campo) => errores[campo] || props.erroresServidor?.[campo] || '';

// Parcelas activas sin cultivo activo; al editar, también la parcela actual del cultivo.
const opcionesParcela = computed(() => {
  const actual = props.cultivo ? Number(props.cultivo.id_parcela) : null;

  return props.parcelas
    .filter((p) => Number(p.id) === actual || (p.estado === 'Activa' && !p.cultivo_activo))
    .map((p) => opcionParcela(p));
});

const opcionesEtapa = computed(() => props.etapas.map(opcionEtapa));

const sugerencias = computed(() => props.variedades.slice(0, 6));

// Rango de cosecha según el catálogo (etapa «Cosecha»: días mínimos y máximos desde la siembra).
const etapaCosecha = computed(() => [...props.etapas].sort((a, b) => Number(b.orden) - Number(a.orden))[0] || null);

const ayudaCosecha = computed(() => {
  const e = etapaCosecha.value;

  if (!e?.dias_desde_siembra_min || !e?.dias_desde_siembra_max) return 'Opcional. Igual o posterior a la siembra.';
  if (!form.fecha_siembra) return `Opcional. Según el catálogo, se cosecha entre ${e.dias_desde_siembra_min} y ${e.dias_desde_siembra_max} días después de la siembra.`;

  return `Opcional. Según el catálogo, entre el ${fecha(sumarDias(form.fecha_siembra, Number(e.dias_desde_siembra_min)))} y el ${fecha(sumarDias(form.fecha_siembra, Number(e.dias_desde_siembra_max)))}.`;
});

const notaEtapa = computed(() => {
  if (!form.fecha_siembra || form.fecha_siembra > hoy.value) return '';

  const segun = etapaSegunDias(diaDeCultivo({ fecha_siembra: form.fecha_siembra }), props.etapas);

  return segun ? `Por los días desde la siembra correspondería «${segun.nombre}» (referencial).` : '';
});

function elegirVariedad(v) {
  form.variedad_papa = v;
  validarCampo('variedad_papa');
}

watch(
  () => [props.modelValue, props.cultivo],
  ([abierto]) => {
    if (!abierto) return;

    hoy.value = hoyIso();
    intento.value = false;
    limpiar();

    const c = props.cultivo;

    Object.assign(form, c
      ? {
          id_parcela: c.id_parcela ?? c.parcela?.id ?? null,
          variedad_papa: c.variedad_papa || '',
          fecha_siembra: c.fecha_siembra ? String(c.fecha_siembra).slice(0, 10) : '',
          fecha_estimada_cosecha: c.fecha_estimada_cosecha ? String(c.fecha_estimada_cosecha).slice(0, 10) : '',
          cantidad_semilla_kg: c.cantidad_semilla_kg ?? '',
          procedencia_semilla: c.procedencia_semilla || '',
          id_etapa_fenologica: c.id_etapa_fenologica ?? null,
          observaciones: c.observaciones || '',
        }
      : { ...vacio(), id_parcela: opcionesParcela.value.some((o) => String(o.valor) === String(props.parcelaInicial)) ? Number(props.parcelaInicial) : null });
  },
  { immediate: true }
);

watch(
  form,
  () => {
    for (const campo of Object.keys(esquema)) {
      if (errores[campo]) validarCampo(campo);
    }
  },
  { deep: true }
);

watch(
  () => props.erroresServidor,
  (e) => {
    if (Object.keys(e || {}).length) intento.value = true;
  }
);

const texto = (v) => String(v ?? '').replace(/\s{2,}/g, ' ').trim();

const numeroONulo = (v) => {
  const t = String(v ?? '').trim().replace(',', '.');

  return t === '' ? null : Number(t);
};

function guardar() {
  intento.value = true;

  if (!validarTodo() || errorDeFechas()) return;

  // Al editar, la parcela solo se envía si cambió: así un cultivo cuya parcela ya no está activa
  // se puede seguir corrigiendo (el servidor solo valida la parcela cuando llega).
  const cambioParcela = !props.cultivo || Number(form.id_parcela) !== Number(props.cultivo.id_parcela);

  emit('guardar', {
    ...(cambioParcela ? { id_parcela: form.id_parcela } : {}),
    variedad_papa: texto(form.variedad_papa),
    fecha_siembra: form.fecha_siembra,
    fecha_estimada_cosecha: form.fecha_estimada_cosecha || null,
    cantidad_semilla_kg: numeroONulo(form.cantidad_semilla_kg),
    procedencia_semilla: texto(form.procedencia_semilla) || null,
    id_etapa_fenologica: form.id_etapa_fenologica || null,
    observaciones: String(form.observaciones ?? '').trim() || null,
    // El estado de un cultivo existente se cambia desde «Cambiar estado».
    ...(props.cultivo ? {} : { estado: 'Activo' }),
  });
}
</script>

<style scoped>
.cf-ancho {
  grid-column: 1 / -1;
}

.cf-error {
  margin: 0;
  padding: 12px 14px;
  background: var(--f-fef2f2);
  color: var(--t-b91c1c);
  border-radius: 12px;
  font-size: 13px;
  font-weight: 600;
}

.cf-chips {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin-top: 8px;
  font-size: 12px;
  color: var(--t-4a6070);
}

.cf-chip {
  padding: 4px 10px;
  border: 1px solid var(--b-dce6ed);
  border-radius: 999px;
  background: var(--f-fff);
  color: var(--t-111827);
  font-family: inherit;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
}

.cf-chip:hover,
.cf-chip.is-elegida {
  border-color: var(--b-1a5c3e);
  background: var(--f-edfaf4);
  color: var(--t-0d3d2b);
}
</style>
