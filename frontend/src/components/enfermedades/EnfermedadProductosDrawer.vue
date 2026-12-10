<template>
  <DetailDrawer
    :model-value="modelValue"
    :titulo="`Productos para ${enfermedad?.nombre_comun || 'la enfermedad'}`"
    subtitulo="Insumos del inventario que se sugieren en las alertas de esta enfermedad."
    :ancho="620"
    @update:model-value="cerrar"
  >
    <p v-if="error" class="epd__error" role="alert">{{ error }}</p>

    <section class="epd__seccion">
      <h3>Vinculados</h3>
      <p v-if="cargando" class="epd__texto">Cargando…</p>
      <ul v-else-if="vinculados.length" class="epd__lista">
        <li v-for="p in vinculados" :key="p.id" :class="{ 'is-editando': editando?.id === p.id }">
          <div>
            <strong>{{ p.nombre_producto }}</strong>
            <small>{{ [p.pivot?.tipo_recomendacion, p.pivot?.prioridad ? `prioridad ${p.pivot.prioridad.toLowerCase()}` : '', p.pivot?.dosis_recomendada].filter(Boolean).join(' · ') }}</small>
          </div>
          <StatusBadge :tono="stock(p) > 0 ? 'verde' : 'rojo'" :texto="stock(p) > 0 ? `${numero(stock(p))} ${p.unidad_medida || ''}`.trim() : 'Sin stock'" />
          <div class="epd__acciones">
            <BaseButton variante="fantasma" icono="ti-pencil" :aria-label="`Editar ${p.nombre_producto}`" @click="editar(p)">Editar</BaseButton>
            <BaseButton variante="fantasma" icono="ti-unlink" :aria-label="`Quitar ${p.nombre_producto}`" @click="quitar = p">Quitar</BaseButton>
          </div>
        </li>
      </ul>
      <p v-else class="epd__texto">Todavía no hay productos recomendados.</p>
    </section>

    <section class="epd__seccion epd__form">
      <h3>{{ editando ? `Editar ${editando.nombre_producto}` : 'Vincular un producto' }}</h3>
      <BaseSelect
        v-if="!editando"
        v-model="form.id_producto"
        etiqueta="Producto"
        obligatorio
        placeholder="Busca el producto del inventario"
        :opciones="opcionesProducto"
        :cargando="cargando"
        pie="Solo productos activos que todavía no están vinculados."
        :error="errores.id_producto"
        :mostrar-errores="intento"
      />
      <BaseRadioCards v-model="form.tipo_recomendacion" etiqueta="Tipo de recomendación" obligatorio :opciones="TIPOS" :columnas="5" />
      <BaseRadioCards v-model="form.prioridad" etiqueta="Prioridad" obligatorio :opciones="PRIORIDADES" :columnas="3" />
      <BaseInput v-model="form.dosis_recomendada" etiqueta="Dosis recomendada" maxlength="150" placeholder="Ej.: 20 ml por mochila de 20 L" :error="errores.dosis_recomendada" :mostrar-errores="intento" />
      <BaseInput v-model="form.observaciones" etiqueta="Observaciones" multilinea :filas="2" placeholder="Frecuencia, restricciones, carencia…" />
      <div class="epd__botones">
        <BaseButton v-if="editando" variante="secundario" @click="limpiar">Cancelar edición</BaseButton>
        <BaseButton icono="ti-check" :cargando="guardando" texto-cargando="Guardando…" @click="guardar">{{ editando ? 'Guardar cambios' : 'Vincular producto' }}</BaseButton>
      </div>
    </section>

    <template #acciones>
      <BaseButton variante="secundario" @click="cerrar(false)">Cerrar</BaseButton>
    </template>
  </DetailDrawer>

  <ConfirmDialog
    :model-value="Boolean(quitar)"
    :titulo="`¿Quitar ${quitar?.nombre_producto || ''} de las recomendaciones?`"
    texto-confirmar="Sí, quitar"
    texto-cargando="Quitando…"
    :cargando="guardando"
    @update:model-value="(v) => !v && (quitar = null)"
    @confirmar="confirmarQuitar"
  >
    Dejará de sugerirse en las alertas nuevas de {{ enfermedad?.nombre_comun }}. El producto sigue en el inventario y se puede volver a vincular.
  </ConfirmDialog>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import DetailDrawer from '@/components/ui/DetailDrawer.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import BaseRadioCards from '@/components/ui/BaseRadioCards.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import productoRecomendadoService from '@/services/modules/productoRecomendadoService';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { normalizeList } from '@/utils/datos';
import { numero } from '@/utils/formato';
import { opcionProducto } from '@/utils/opcionesSelect';

// Productos recomendados de una enfermedad (antes, una ventana aparte). Mismas reglas que
// Store/UpdateProductoRecomendadoRequest; «Quitar» desactiva la recomendación (no borra el producto).
const props = defineProps({
  modelValue: { type: Boolean, default: false },
  enfermedad: { type: Object, default: null },
});

const emit = defineEmits(['update:modelValue', 'cambio']);
const toast = useToast();

const TIPOS = ['Preventivo', 'Curativo', 'Control', 'Apoyo', 'Otro'].map((t) => ({ valor: t, titulo: t }));
const PRIORIDADES = ['Alta', 'Media', 'Baja'].map((t) => ({ valor: t, titulo: t }));

const productos = ref([]);
const vinculados = ref([]);
const cargando = ref(false);
const guardando = ref(false);
const error = ref('');
const editando = ref(null);
const quitar = ref(null);
const intento = ref(false);
const errores = reactive({ id_producto: '', dosis_recomendada: '' });
const vacio = () => ({ id_producto: null, tipo_recomendacion: 'Control', prioridad: 'Media', dosis_recomendada: '', observaciones: '' });
const form = reactive(vacio());

const stock = (p) => (p.inventarios || []).reduce((s, i) => s + Number(i.stock_actual || 0), 0);
const opcionesProducto = computed(() => productos.value.map((p) => opcionProducto(p, { stock: stock(p) })));

async function cargar() {
  if (!props.enfermedad?.id) return;

  cargando.value = true;
  error.value = '';

  try {
    const [disponibles, recomendados] = await Promise.all([
      productoRecomendadoService.disponibles(props.enfermedad.id),
      productoRecomendadoService.listar(props.enfermedad.id),
    ]);

    productos.value = normalizeList(disponibles.data).map((p) => ({ ...p, stock_total: stock(p) }));
    vinculados.value = normalizeList(recomendados.data);
  } catch (e) {
    error.value = obtenerMensajeError(e, 'No se pudieron cargar los productos.');
  } finally {
    cargando.value = false;
  }
}

watch(
  () => props.modelValue,
  (abierto) => {
    if (!abierto) return;

    limpiar();
    cargar();
  },
  { immediate: true }
);

function limpiar() {
  editando.value = null;
  intento.value = false;
  errores.id_producto = errores.dosis_recomendada = '';
  Object.assign(form, vacio());
}

function editar(p) {
  editando.value = p;
  intento.value = false;
  Object.assign(form, {
    id_producto: p.id,
    tipo_recomendacion: p.pivot?.tipo_recomendacion || 'Control',
    prioridad: p.pivot?.prioridad || 'Media',
    dosis_recomendada: p.pivot?.dosis_recomendada || '',
    observaciones: p.pivot?.observaciones || '',
  });
}

function validar() {
  errores.id_producto = form.id_producto ? '' : 'Elige el producto que quieres recomendar.';
  errores.dosis_recomendada = String(form.dosis_recomendada).trim().length > 150 ? 'La dosis no debe superar los 150 caracteres.' : '';

  return !errores.id_producto && !errores.dosis_recomendada;
}

async function guardar() {
  if (guardando.value) return;

  intento.value = true;

  if (!validar()) return;

  guardando.value = true;
  error.value = '';

  const datos = {
    tipo_recomendacion: form.tipo_recomendacion,
    prioridad: form.prioridad,
    dosis_recomendada: String(form.dosis_recomendada).trim() || null,
    observaciones: String(form.observaciones).trim() || null,
    activo: true,
  };

  try {
    if (editando.value) await productoRecomendadoService.actualizar(props.enfermedad.id, editando.value.id, datos);
    else await productoRecomendadoService.vincular(props.enfermedad.id, { id_producto: form.id_producto, ...datos });

    toast.exito(editando.value ? 'Recomendación actualizada' : 'Producto vinculado');
    limpiar();
    await cargar();
    emit('cambio');
  } catch (e) {
    const errs = e?.response?.data?.errors;

    error.value = errs ? Object.values(errs).flat()[0] : obtenerMensajeError(e, 'No se pudo guardar la recomendación.');
  } finally {
    guardando.value = false;
  }
}

async function confirmarQuitar() {
  if (guardando.value || !quitar.value) return;

  guardando.value = true;

  try {
    await productoRecomendadoService.desactivar(props.enfermedad.id, quitar.value.id);
    toast.exito(`${quitar.value.nombre_producto} ya no se recomienda`);
    quitar.value = null;
    limpiar();
    await cargar();
    emit('cambio');
  } catch (e) {
    error.value = obtenerMensajeError(e, 'No se pudo quitar el producto.');
    quitar.value = null;
  } finally {
    guardando.value = false;
  }
}

function cerrar(v = false) {
  if (!v) emit('update:modelValue', false);
}
</script>

<style scoped>
.epd__error {
  margin: 0;
  padding: 12px 14px;
  background: var(--f-fef2f2);
  color: var(--t-b91c1c);
  border-radius: 12px;
  font-size: 13px;
  font-weight: 600;
}

.epd__seccion {
  display: grid;
  gap: 12px;
  padding: 16px;
  background: var(--f-f8fafc);
  border-radius: 16px;
}

.epd__form {
  background: var(--f-fff);
  border: 2px solid var(--b-eef2f6);
}

.epd__seccion h3 {
  margin: 0;
  font-size: 12px;
  font-weight: 800;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  color: var(--t-4a6070);
}

.epd__texto {
  margin: 0;
  font-size: 14px;
  color: var(--t-4a6070);
}

.epd__lista {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.epd__lista li {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: center;
  gap: 8px 10px;
  padding: 10px 12px;
  background: var(--f-fff);
  border: 2px solid transparent;
  border-radius: 12px;
}

.epd__lista li.is-editando {
  border-color: var(--b-1a5c3e);
}

.epd__lista li > div:first-child {
  display: grid;
  gap: 2px;
}

.epd__lista small {
  font-size: 12px;
  color: var(--t-4a6070);
}

.epd__acciones {
  grid-column: 1 / -1;
  display: flex;
  gap: 6px;
}

.epd__botones {
  display: flex;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
