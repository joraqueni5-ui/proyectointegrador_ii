<template>
  <FormDrawer
    :model-value="modelValue"
    :titulo="cosecha ? 'Editar cosecha' : 'Registrar cosecha'"
    :subtitulo="cosecha ? `${cosecha.cultivo?.variedad_papa || 'Sin cultivo'} · ${fecha(cosecha.fecha_cosecha)}` : 'Al guardar, el cultivo pasa a «Cosechado» y su parcela queda libre para otra siembra.'"
    :guardando="guardando"
    :texto-guardar="cosecha ? 'Guardar cambios' : 'Registrar cosecha'"
    @update:model-value="(v) => $emit('update:modelValue', v)"
    @guardar="guardar"
  >
    <p v-if="errorGeneral" class="kf-error" role="alert">{{ errorGeneral }}</p>

    <FormSection titulo="¿Qué se cosechó?" :columnas="2">
      <div class="kf-ancho">
        <BaseSelect
          v-model="form.id_parcela"
          etiqueta="Parcela"
          obligatorio
          placeholder="Busca por nombre, productor, comunidad o código"
          :opciones="opcionesParcela"
          :disabled="!opcionesParcela.length"
          motivo-deshabilitado="Ninguna parcela tiene un cultivo activo para cosechar. Registra primero la siembra en Cultivos."
          pie="Solo se muestran parcelas con un cultivo activo."
          :error="mensaje('id_parcela')"
          :mostrar-errores="intento"
          @cambio="alCambiarParcela"
        />
      </div>
      <div class="kf-ancho">
        <BaseSelect
          v-model="form.id_cultivo"
          etiqueta="Cultivo"
          :obligatorio="!cosecha || Boolean(cosecha.id_cultivo)"
          placeholder="Elige el cultivo"
          :limpiable="Boolean(cosecha) && !cosecha.id_cultivo"
          :opciones="opcionesCultivo"
          :disabled="!form.id_parcela"
          motivo-deshabilitado="Primero elige una parcela."
          :nota="notaCultivo"
          :error="mensaje('id_cultivo')"
          :mostrar-errores="intento"
          @cambio="notaCultivo = ''"
        />
      </div>
      <BaseDate
        v-model="form.fecha_cosecha"
        etiqueta="Fecha de cosecha"
        obligatorio
        :min="siembra"
        :max="hoy"
        :ayuda="siembra ? `Entre la siembra (${fecha(siembra)}) y hoy.` : 'No puede ser una fecha futura.'"
        :error="mensaje('fecha_cosecha')"
        :mostrar-errores="intento"
        @blur="validarCampo('fecha_cosecha')"
      />
      <div class="kf-dato">
        <span>Superficie de la parcela</span>
        <strong>{{ parcela?.superficie_ha ? hectareas(parcela.superficie_ha) : '—' }}</strong>
      </div>
    </FormSection>

    <FormSection titulo="Producción" :columnas="2">
      <BaseInput
        v-model="form.cantidad_toneladas"
        etiqueta="Cantidad cosechada"
        obligatorio
        unidad="t"
        inputmode="decimal"
        placeholder="Ej.: 12,5"
        ayuda="Entre 0,001 y 10.000 t, hasta 3 decimales."
        :error="mensaje('cantidad_toneladas')"
        :mostrar-errores="intento"
        @blur="validarCampo('cantidad_toneladas')"
      />
      <div class="kf-dato kf-dato--verde">
        <span>Rendimiento</span>
        <strong>{{ rendimiento !== null ? `${numero(rendimiento, { decimales: 2 })} t/ha` : '—' }}</strong>
        <small>{{ rendimiento !== null ? 'Se calcula con la superficie de la parcela.' : 'Escribe la cantidad para calcularlo.' }}</small>
      </div>
      <div class="kf-ancho kf-compacto">
        <BaseRadioCards v-model="form.calidad" etiqueta="Calidad" obligatorio :opciones="CALIDADES" :columnas="4" />
      </div>
      <div class="kf-ancho kf-compacto">
        <BaseRadioCards v-model="form.destino" etiqueta="Destino" obligatorio :opciones="DESTINOS" :columnas="4" />
      </div>
    </FormSection>

    <FormSection titulo="Valor estimado" :columnas="2">
      <BaseInput
        v-model="form.precio_unitario_bs"
        etiqueta="Precio por quintal"
        unidad="Bs/qq"
        inputmode="decimal"
        placeholder="Ej.: 120"
        ayuda="1 tonelada ≈ 10 quintales."
        :error="mensaje('precio_unitario_bs')"
        :mostrar-errores="intento"
        @blur="validarCampo('precio_unitario_bs')"
      />
      <BaseInput
        v-model="form.ingreso_estimado_bs"
        etiqueta="Ingreso estimado"
        unidad="Bs"
        inputmode="decimal"
        :placeholder="ingresoCalculado !== null ? numero(ingresoCalculado, { decimales: 2 }) : 'Se calcula con el precio'"
        :ayuda="ayudaIngreso"
        :error="mensaje('ingreso_estimado_bs')"
        :mostrar-errores="intento"
        @blur="validarCampo('ingreso_estimado_bs')"
      />
    </FormSection>

    <FormSection titulo="Notas">
      <BaseInput v-model="form.observaciones" etiqueta="Observaciones" multilinea :filas="3" placeholder="Condiciones de la cosecha, incidencias, comprador…" />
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
import BaseRadioCards from '@/components/ui/BaseRadioCards.vue';
import { errorDeFechas } from '@/utils/fechaCampo';
import { fecha, hectareas, numero } from '@/utils/formato';
import { hoyIso } from '@/utils/fechas';
import { opcionCultivo, opcionParcela } from '@/utils/opcionesSelect';
import { numeroEntre, requerido, useValidacion } from '@/utils/validaciones';

// Registrar y editar cosechas. Mismas reglas que Store/UpdateCosechaRequest. Una cosecha por cultivo:
// al crearla el servidor marca el cultivo como «Cosechado».
const props = defineProps({
  modelValue: { type: Boolean, default: false },
  cosecha: { type: Object, default: null },
  parcelas: { type: Array, default: () => [] },
  cultivos: { type: Array, default: () => [] },
  cultivoInicial: { type: [Number, String, null], default: null },
  guardando: { type: Boolean, default: false },
  erroresServidor: { type: Object, default: () => ({}) },
  errorGeneral: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue', 'guardar']);

const CALIDADES = [
  { valor: 'Primera', titulo: 'Primera' },
  { valor: 'Segunda', titulo: 'Segunda' },
  { valor: 'Tercera', titulo: 'Tercera' },
  { valor: 'Descarte', titulo: 'Descarte' },
];
const DESTINOS = [
  { valor: 'Venta', titulo: 'Venta' },
  { valor: 'Semilla', titulo: 'Semilla' },
  { valor: 'Autoconsumo', titulo: 'Autoconsumo' },
  { valor: 'Mixto', titulo: 'Mixto' },
];

const vacio = () => ({
  id_parcela: null, id_cultivo: null, fecha_cosecha: hoyIso(), cantidad_toneladas: '', calidad: 'Primera', destino: 'Venta',
  precio_unitario_bs: '', ingreso_estimado_bs: '', observaciones: '',
});

const form = reactive(vacio());
const intento = ref(false);
const hoy = ref(hoyIso());
const notaCultivo = ref('');

const aNumero = (v) => {
  const t = String(v ?? '').trim().replace(',', '.');

  return t === '' ? null : Number(t);
};

const maxDecimales = (n, mensaje) => (v) => {
  const t = String(v ?? '').trim().replace(',', '.');

  return t !== '' && new RegExp(`\\.\\d{${n + 1},}$`).test(t) ? mensaje : '';
};

const cultivo = computed(() => props.cultivos.find((c) => Number(c.id) === Number(form.id_cultivo)) || props.cosecha?.cultivo || null);
const siembra = computed(() => (cultivo.value?.fecha_siembra ? String(cultivo.value.fecha_siembra).slice(0, 10) : ''));
const parcela = computed(() => props.parcelas.find((p) => Number(p.id) === Number(form.id_parcela)) || props.cosecha?.parcela || null);

const esquema = {
  id_parcela: [(v) => (v ? '' : 'Elige la parcela que se cosechó.')],
  id_cultivo: [(v) => (v || (props.cosecha && !props.cosecha.id_cultivo) ? '' : 'Elige el cultivo que se cosechó.')],
  fecha_cosecha: [
    requerido('Indica la fecha de cosecha.'),
    (v) => (v && v > hoy.value ? `La fecha de cosecha no puede ser posterior a hoy (${fecha(hoy.value)}).` : ''),
    (v) => (v && siembra.value && v < siembra.value ? `La fecha de cosecha no puede ser anterior a la siembra (${fecha(siembra.value)}).` : ''),
  ],
  cantidad_toneladas: [
    requerido('Escribe cuántas toneladas se cosecharon.'),
    numeroEntre(0.001, 10000, 'La cantidad cosechada', 't'),
    maxDecimales(3, 'La cantidad cosechada admite como máximo 3 decimales.'),
  ],
  precio_unitario_bs: [numeroEntre(0, 999999.99, 'El precio por quintal', 'Bs'), maxDecimales(2, 'El precio admite como máximo 2 decimales.')],
  ingreso_estimado_bs: [numeroEntre(0, 99999999.99, 'El ingreso estimado', 'Bs'), maxDecimales(2, 'El ingreso admite como máximo 2 decimales.')],
};

const { errores, validarCampo, validarTodo, limpiar } = useValidacion(form, esquema);
const mensaje = (campo) => errores[campo] || props.erroresServidor?.[campo] || '';

// Cultivos activos (sin cosecha); al editar también el cultivo actual de la cosecha.
const esDeLaCosecha = (c) => props.cosecha && Number(c.id) === Number(props.cosecha.id_cultivo);
const cultivosElegibles = computed(() => props.cultivos.filter((c) => c.estado === 'Activo' || esDeLaCosecha(c)));

const opcionesParcela = computed(() => {
  const conCultivo = new Map(cultivosElegibles.value.map((c) => [Number(c.id_parcela), c]));
  const actual = props.cosecha ? Number(props.cosecha.id_parcela) : null;

  return props.parcelas
    .filter((p) => conCultivo.has(Number(p.id)) || Number(p.id) === actual)
    .map((p) => opcionParcela(p, { cultivo: conCultivo.get(Number(p.id)) || null }));
});

const opcionesCultivo = computed(() =>
  cultivosElegibles.value.filter((c) => Number(c.id_parcela) === Number(form.id_parcela)).map((c) => opcionCultivo(c))
);

const rendimiento = computed(() => {
  const t = aNumero(form.cantidad_toneladas);
  const ha = Number(parcela.value?.superficie_ha);

  return t && t > 0 && ha > 0 ? t / ha : null;
});

const ingresoCalculado = computed(() => {
  const t = aNumero(form.cantidad_toneladas);
  const precio = aNumero(form.precio_unitario_bs);

  return t && precio !== null && Number.isFinite(t * precio) ? Math.round(t * 10 * precio * 100) / 100 : null;
});

const ayudaIngreso = computed(() => {
  if (ingresoCalculado.value === null) return 'Opcional. Si lo dejas vacío y hay precio, se calcula solo.';

  const qq = numero(aNumero(form.cantidad_toneladas) * 10, { decimales: 2 });

  return `Vacío = ${qq} qq × Bs ${numero(aNumero(form.precio_unitario_bs), { decimales: 2 })} = Bs ${numero(ingresoCalculado.value, { decimales: 2 })}.`;
});

function alCambiarParcela() {
  form.id_cultivo = null;
  notaCultivo.value = '';

  if (opcionesCultivo.value.length === 1) {
    form.id_cultivo = opcionesCultivo.value[0].valor;
    notaCultivo.value = 'Se completó solo porque la parcela tiene un único cultivo activo.';
  }
}

watch(
  () => [props.modelValue, props.cosecha],
  ([abierto]) => {
    if (!abierto) return;

    hoy.value = hoyIso();
    intento.value = false;
    notaCultivo.value = '';
    limpiar();

    const k = props.cosecha;

    if (k) {
      Object.assign(form, {
        id_parcela: k.id_parcela ?? null,
        id_cultivo: k.id_cultivo ?? null,
        fecha_cosecha: k.fecha_cosecha ? String(k.fecha_cosecha).slice(0, 10) : '',
        cantidad_toneladas: k.cantidad_toneladas !== null && k.cantidad_toneladas !== undefined ? String(Number(k.cantidad_toneladas)) : '',
        calidad: k.calidad || 'Primera',
        destino: k.destino || 'Venta',
        precio_unitario_bs: k.precio_unitario_bs !== null && k.precio_unitario_bs !== undefined ? String(Number(k.precio_unitario_bs)) : '',
        ingreso_estimado_bs: k.ingreso_estimado_bs !== null && k.ingreso_estimado_bs !== undefined ? String(Number(k.ingreso_estimado_bs)) : '',
        observaciones: k.observaciones || '',
      });
      return;
    }

    Object.assign(form, vacio());

    // Desde «Registrar cosecha» de un cultivo: parcela y cultivo ya elegidos.
    const inicial = cultivosElegibles.value.find((c) => String(c.id) === String(props.cultivoInicial));

    if (inicial) {
      form.id_parcela = Number(inicial.id_parcela);
      form.id_cultivo = inicial.id;
    }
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

function guardar() {
  intento.value = true;

  if (!validarTodo() || errorDeFechas()) return;

  emit('guardar', {
    id_parcela: form.id_parcela,
    id_cultivo: form.id_cultivo || null,
    fecha_cosecha: form.fecha_cosecha,
    cantidad_toneladas: aNumero(form.cantidad_toneladas),
    calidad: form.calidad,
    destino: form.destino,
    precio_unitario_bs: aNumero(form.precio_unitario_bs),
    ingreso_estimado_bs: aNumero(form.ingreso_estimado_bs),
    observaciones: String(form.observaciones ?? '').trim() || null,
  });
}
</script>

<style scoped>
.kf-ancho {
  grid-column: 1 / -1;
}

/* Opciones cortas: en celular quedan en 2 columnas en lugar de 4 filas. */
@media (max-width: 560px) {
  .kf-compacto :deep(.ui-rc__rejilla) {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

.kf-error {
  margin: 0;
  padding: 12px 14px;
  background: var(--f-fef2f2);
  color: var(--t-b91c1c);
  border-radius: 12px;
  font-size: 13px;
  font-weight: 600;
}

.kf-dato {
  display: grid;
  align-content: start;
  gap: 4px;
  padding: 12px 14px;
  border-radius: 14px;
  background: var(--f-f8fafc);
  font-size: 13px;
  color: var(--t-4a6070);
}

.kf-dato strong {
  font-size: 18px;
  color: var(--t-111827);
}

.kf-dato small {
  font-size: 12px;
}

.kf-dato--verde {
  background: var(--f-edfaf4);
}

.kf-dato--verde strong {
  color: var(--t-0d3d2b);
}
</style>
