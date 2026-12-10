<template>
  <FormDrawer
    :model-value="modelValue"
    titulo="Planificar tratamiento"
    :subtitulo="subtitulo"
    :guardando="guardando"
    texto-guardar="Guardar plan"
    @update:model-value="$emit('update:modelValue', $event)"
    @guardar="guardar"
  >
    <div class="fa">
      <BaseSelect v-model="form.id_responsable" etiqueta="Responsable" obligatorio :opciones="opcionesResponsable" :cargando="cargando" :error="errores.id_responsable" mostrar-errores />

      <fieldset class="fa__grupo">
        <legend>Productos y dosis</legend>
        <div v-for="(p, i) in form.productos" :key="p.clave" class="fa__producto">
          <BaseSelect v-model="p.id_producto" etiqueta="Producto" obligatorio :opciones="opcionesProducto" :cargando="cargando" :error="errores[`productos.${i}.id_producto`]" mostrar-errores />
          <BaseInput v-model="p.dosis" etiqueta="Dosis" obligatorio inputmode="decimal" :error="errores[`productos.${i}.dosis`]" mostrar-errores />
          <BaseSelect v-model="p.unidad" etiqueta="Unidad" obligatorio :opciones="UNIDADES" :error="errores[`productos.${i}.unidad`]" mostrar-errores />
          <p v-if="sugerencia(p.id_producto)" class="fa__ayuda">Dosis sugerida: {{ sugerencia(p.id_producto) }}</p>
          <BaseButton v-if="form.productos.length > 1" variante="fantasma" icono="ti-trash" @click="form.productos.splice(i, 1)">Quitar</BaseButton>
        </div>
        <BaseButton v-if="form.productos.length < 4" variante="secundario" icono="ti-plus" @click="agregar">Añadir producto</BaseButton>
        <p v-if="errores.productos" class="fa__error">{{ errores.productos }}</p>
      </fieldset>

      <BaseInput v-if="hayNoRecomendado" v-model="form.justificacion" etiqueta="¿Por qué un producto no recomendado?" obligatorio multilinea :maxlength="1000" :error="errores.justificacion" mostrar-errores />

      <div class="fa__fila">
        <BaseSelect v-model="form.numero" etiqueta="Número de aplicaciones" obligatorio :opciones="NUMEROS" :error="errores.numero" mostrar-errores />
        <BaseInput v-if="Number(form.numero) > 1" v-model="form.intervalo" etiqueta="Intervalo" unidad="días" obligatorio inputmode="numeric" :error="errores.intervalo" mostrar-errores />
      </div>
      <BaseDate v-model="form.fecha_inicio" etiqueta="Primera aplicación" obligatorio :min="hoy" :error="errores.fecha_inicio" mostrar-errores />
      <BaseInput v-model="form.indicaciones" etiqueta="Indicaciones" multilinea :maxlength="1000" :error="errores.indicaciones" mostrar-errores />
      <p v-if="errores.general" class="fa__error" role="alert">{{ errores.general }}</p>
    </div>
  </FormDrawer>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import FormDrawer from '@/components/ui/FormDrawer.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDate from '@/components/ui/BaseDate.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import alertaService from '@/services/modules/alertaService';
import { erroresDe } from '@/utils/errores';
import { opcionTecnico } from '@/utils/opcionesSelect';
import { hoyIso } from '@/utils/fechas';
import { aNumero } from '@/utils/numeros';
import '@/styles/seguimiento.css';

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  idAlerta: { type: Number, default: null },
  subtitulo: { type: String, default: '' },
  recomendados: { type: Array, default: () => [] },
  idResponsable: { type: Number, default: null },
});
const emit = defineEmits(['update:modelValue', 'guardado']);

const UNIDADES = ['kg/ha', 'L/ha', 'g/L'].map((u) => ({ valor: u, etiqueta: u }));
const NUMEROS = [1, 2, 3, 4, 5, 6].map((n) => ({ valor: n, etiqueta: String(n) }));

const hoy = hoyIso();
const responsables = ref([]);
const productos = ref([]);
const cargando = ref(false);
const guardando = ref(false);
const errores = ref({});
let clave = 0;

const form = reactive({ id_responsable: null, productos: [], numero: 1, intervalo: '7', fecha_inicio: hoy, justificacion: '', indicaciones: '' });

const ids = computed(() => new Set(props.recomendados.map((r) => r.id)));
const opcionesResponsable = computed(() => responsables.value.map((u) => opcionTecnico(u)));
const opcionesProducto = computed(() => [
  ...props.recomendados.map((r) => ({ valor: r.id, etiqueta: r.nombre, detalle: `Recomendado · stock ${r.stock} ${r.unidad || ''}`, grupo: 'Recomendados' })),
  ...productos.value.filter((p) => !ids.value.has(p.id)).map((p) => ({ valor: p.id, etiqueta: p.nombre, grupo: 'Otros productos' })),
]);
const hayNoRecomendado = computed(() => form.productos.some((p) => p.id_producto && !ids.value.has(p.id_producto)));
const sugerencia = (id) => props.recomendados.find((r) => r.id === id)?.dosis || '';

function agregar() {
  form.productos.push({ clave: ++clave, id_producto: null, dosis: '', unidad: 'kg/ha' });
}

watch(
  () => props.modelValue,
  async (abierto) => {
    if (!abierto) return;

    errores.value = {};
    Object.assign(form, { id_responsable: props.idResponsable, productos: [], numero: 1, intervalo: '7', fecha_inicio: hoy, justificacion: '', indicaciones: '' });
    agregar();
    form.productos[0].id_producto = props.recomendados[0]?.id ?? null;
    cargando.value = true;

    try {
      const { data } = await alertaService.opciones();

      responsables.value = data.responsables;
      productos.value = data.productos;
    } catch (e) {
      errores.value = erroresDe(e, 'No se pudieron cargar los responsables y productos.');
    } finally {
      cargando.value = false;
    }
  },
);

// Al corregir algo se quitan los avisos; se vuelven a calcular al guardar.
watch(form, () => (errores.value = {}), { deep: true });

function validar() {
  const e = {};

  if (!form.id_responsable) e.id_responsable = 'Asigna un responsable.';

  form.productos.forEach((p, i) => {
    const dosis = aNumero(p.dosis);

    if (!p.id_producto) e[`productos.${i}.id_producto`] = 'Elige el producto.';
    if (!(dosis > 0 && dosis <= 10000)) e[`productos.${i}.dosis`] = 'La dosis debe ser mayor que 0 y como máximo 10.000.';
  });

  if (new Set(form.productos.map((p) => p.id_producto)).size < form.productos.length) e.productos = 'No repitas el mismo producto.';

  const intervalo = Number(form.intervalo);

  if (Number(form.numero) > 1 && !(Number.isInteger(intervalo) && intervalo >= 1 && intervalo <= 60)) e.intervalo = 'El intervalo debe estar entre 1 y 60 días.';
  if (!form.fecha_inicio || form.fecha_inicio < hoy) e.fecha_inicio = 'La primera aplicación no puede ser anterior a hoy.';
  if (hayNoRecomendado.value && form.justificacion.trim().length < 10) e.justificacion = 'Explica por qué usas un producto no recomendado (mínimo 10 caracteres).';

  errores.value = e;

  return !Object.keys(e).length;
}

async function guardar() {
  if (!validar()) return;

  guardando.value = true;

  try {
    await alertaService.planificar(props.idAlerta, {
      id_responsable: form.id_responsable,
      productos: form.productos.map((p) => ({ id_producto: p.id_producto, dosis: aNumero(p.dosis), unidad: p.unidad })),
      numero: Number(form.numero),
      intervalo: Number(form.numero) > 1 ? Number(form.intervalo) : null,
      fecha_inicio: form.fecha_inicio,
      justificacion: form.justificacion.trim() || null,
      indicaciones: form.indicaciones.trim() || null,
    });
    emit('update:modelValue', false);
    emit('guardado', 'Plan de tratamiento registrado.');
  } catch (e) {
    errores.value = erroresDe(e, 'No se pudo registrar el plan.');
  } finally {
    guardando.value = false;
  }
}
</script>
