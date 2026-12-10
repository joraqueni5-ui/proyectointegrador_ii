<template>
  <FormDrawer
    :model-value="Boolean(aplicacion)"
    titulo="Registrar aplicación"
    :subtitulo="subtitulo"
    :guardando="guardando"
    texto-guardar="Registrar"
    :ancho="480"
    @update:model-value="(v) => !v && $emit('cerrar')"
    @guardar="guardar"
  >
    <div v-if="aplicacion" class="fa">
      <p class="fa__resumen">
        <strong>{{ aplicacion.producto }}</strong>
        Planificado: {{ numero(aplicacion.dosis, { decimales: 3 }) }} {{ aplicacion.unidad }}
      </p>
      <BaseDate v-model="form.fecha_aplicacion" etiqueta="Fecha de aplicación" obligatorio :max="hoy" :error="errores.fecha_aplicacion" mostrar-errores />
      <BaseInput v-model="form.dosis" etiqueta="Dosis aplicada" :unidad="aplicacion.unidad" obligatorio inputmode="decimal" :error="errores.dosis" mostrar-errores />
      <BaseSelect v-model="form.vinculo" etiqueta="Venta o salida de inventario (opcional)" :opciones="opcionesVinculo" :cargando="cargando" vacio="Sin vincular" valor-vacio="" :error="errores.id_factura || errores.id_movimiento" mostrar-errores />
      <BaseInput v-model="form.observaciones" :etiqueta="difiere ? '¿Por qué cambió la dosis?' : 'Observaciones'" :obligatorio="difiere" multilinea :maxlength="1000" :error="errores.observaciones" mostrar-errores />
      <p v-if="errores.general || errores.aplicacion || errores.estado_seguimiento" class="fa__error" role="alert">{{ errores.general || errores.aplicacion || errores.estado_seguimiento }}</p>
    </div>
  </FormDrawer>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import FormDrawer from '@/components/ui/FormDrawer.vue';
import BaseDate from '@/components/ui/BaseDate.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import alertaService from '@/services/modules/alertaService';
import { erroresDe } from '@/utils/errores';
import { fecha, numero } from '@/utils/formato';
import { hoyIso } from '@/utils/fechas';
import { aNumero } from '@/utils/numeros';
import '@/styles/seguimiento.css';

const props = defineProps({
  aplicacion: { type: Object, default: null }, // { id, producto, dosis, unidad }
  subtitulo: { type: String, default: '' },
});
const emit = defineEmits(['cerrar', 'guardado']);

const hoy = hoyIso();
const vinculos = ref({ ventas: [], salidas: [] });
const cargando = ref(false);
const guardando = ref(false);
const errores = ref({});
const form = reactive({ fecha_aplicacion: hoy, dosis: '', vinculo: '', observaciones: '' });

const difiere = computed(() => {
  const real = aNumero(form.dosis);
  const plan = Number(props.aplicacion?.dosis);

  return Number.isFinite(real) && plan > 0 && Math.abs(real - plan) > plan * 0.2 + 0.00001;
});

const opcionesVinculo = computed(() => [
  ...vinculos.value.ventas.map((v) => ({ valor: `f${v.id}`, etiqueta: `Venta ${v.nro_factura}`, detalle: `${fecha(v.fecha_emision)} · ${numero(v.cantidad, { decimales: 3 })}`, grupo: 'Ventas al productor' })),
  ...vinculos.value.salidas.map((s) => ({ valor: `m${s.id}`, etiqueta: `Salida de ${s.almacen}`, detalle: `${fecha(s.fecha_movimiento)} · ${numero(s.cantidad, { decimales: 3 })}`, grupo: 'Salidas de inventario' })),
]);

watch(
  () => props.aplicacion?.id,
  async (id) => {
    if (!id) return;

    errores.value = {};
    Object.assign(form, { fecha_aplicacion: hoy, dosis: String(props.aplicacion.dosis).replace('.', ','), vinculo: '', observaciones: '' });
    vinculos.value = { ventas: [], salidas: [] };
    cargando.value = true;

    try {
      vinculos.value = (await alertaService.vinculos(id)).data;
    } catch {
      // El vínculo es opcional: sin la lista igual se puede registrar.
    } finally {
      cargando.value = false;
    }
  },
  { immediate: true },
);

// Al corregir algo se quitan los avisos; se vuelven a calcular al guardar.
watch(form, () => (errores.value = {}), { deep: true });

async function guardar() {
  const e = {};
  const dosis = aNumero(form.dosis);

  if (!form.fecha_aplicacion || form.fecha_aplicacion > hoy) e.fecha_aplicacion = 'Indica una fecha que no sea futura.';
  if (!(dosis > 0 && dosis <= 10000)) e.dosis = 'La dosis debe ser mayor que 0 y como máximo 10.000.';
  if (difiere.value && form.observaciones.trim().length < 5) e.observaciones = 'La dosis difiere más del 20 % de la planificada: explica por qué.';

  errores.value = e;

  if (Object.keys(e).length) return;

  guardando.value = true;

  try {
    await alertaService.registrarAplicacion(props.aplicacion.id, {
      fecha_aplicacion: form.fecha_aplicacion,
      dosis,
      id_factura: form.vinculo.startsWith('f') ? Number(form.vinculo.slice(1)) : null,
      id_movimiento: form.vinculo.startsWith('m') ? Number(form.vinculo.slice(1)) : null,
      observaciones: form.observaciones.trim() || null,
    });
    emit('guardado', 'Aplicación registrada.');
    emit('cerrar');
  } catch (err) {
    errores.value = erroresDe(err, 'No se pudo registrar la aplicación.');
  } finally {
    guardando.value = false;
  }
}
</script>
