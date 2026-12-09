<template>
  <FormDrawer
    :model-value="modelValue"
    titulo="Registrar movimiento"
    subtitulo="El stock se actualiza por producto y almacén."
    :guardando="guardando"
    texto-guardar="Registrar movimiento"
    @update:model-value="(v) => $emit('update:modelValue', v)"
    @guardar="guardar"
  >
    <p v-if="errorGeneral" class="mf-error" role="alert">{{ errorGeneral }}</p>

    <FormSection titulo="Tipo de movimiento" :columnas="1">
      <BaseRadioCards v-model="form.clase" etiqueta="¿Qué vas a registrar?" obligatorio :opciones="CLASES" :columnas="3" />
    </FormSection>

    <FormSection titulo="Producto y almacén" :columnas="2">
      <div class="mf-ancho">
        <BaseSelect
          v-model="form.id_almacen"
          etiqueta="Almacén"
          obligatorio
          placeholder="Elige el almacén"
          :opciones="almacenesActivos.map(opcionAlmacen)"
          :error="mensaje('id_almacen')"
          :mostrar-errores="intento"
        />
      </div>
      <div class="mf-ancho">
        <BaseSelect
          v-model="form.id_producto"
          etiqueta="Producto"
          obligatorio
          placeholder="Busca por nombre o código"
          :opciones="opcionesProducto"
          :pie="almacen ? '' : 'Elige primero el almacén para ver cuánto hay de cada producto.'"
          :error="mensaje('id_producto')"
          :mostrar-errores="intento"
        />
      </div>
    </FormSection>

    <FormSection :titulo="form.clase === 'Ajuste' ? 'Conteo' : 'Cantidad'" :columnas="2">
      <template v-if="form.clase === 'Ajuste'">
        <BaseRadioCards
          v-model="form.razonAjuste"
          class="mf-ancho"
          etiqueta="Razón del ajuste"
          obligatorio
          :opciones="RAZONES_AJUSTE"
          :columnas="2"
        />
        <BaseInput
          v-if="form.razonAjuste === 'conteo'"
          v-model="form.contado"
          etiqueta="Stock contado"
          obligatorio
          :unidad="unidad"
          inputmode="decimal"
          placeholder="Ej.: 120"
          ayuda="Lo que hay físicamente en el almacén."
          :error="mensaje('contado')"
          :mostrar-errores="intento"
        />
        <BaseInput
          v-else
          v-model="form.cantidad"
          etiqueta="Cantidad vencida que se retira"
          obligatorio
          :unidad="unidad"
          inputmode="decimal"
          placeholder="Ej.: 10"
          :error="mensaje('cantidad')"
          :mostrar-errores="intento"
        />
        <BaseDate
          v-if="form.razonAjuste === 'vencimiento' && resultado > 0"
          v-model="form.fecha_vencimiento_siguiente"
          etiqueta="Vencimiento del siguiente lote"
          obligatorio
          :min="manana"
          ayuda="Fecha del lote que queda en el almacén."
          :error="mensaje('fecha_vencimiento_siguiente')"
          :mostrar-errores="intento"
        />
      </template>
      <template v-else>
        <BaseInput
          v-model="form.cantidad"
          etiqueta="Cantidad"
          obligatorio
          :unidad="unidad"
          inputmode="decimal"
          placeholder="Ej.: 10"
          ayuda="Mayor a 0, hasta 3 decimales."
          :error="mensaje('cantidad')"
          :mostrar-errores="intento"
        />
        <BaseSelect
          v-model="form.motivo"
          etiqueta="Motivo"
          obligatorio
          :opciones="motivos.map((m) => ({ valor: m, etiqueta: textoMotivo(m) }))"
          :error="mensaje('motivo')"
          :mostrar-errores="intento"
        />
        <BaseDate
          v-if="form.clase === 'Entrada'"
          v-model="form.fecha_vencimiento"
          etiqueta="Vencimiento del lote"
          :min="hoy"
          ayuda="Opcional. Si es anterior al guardado, pasa a ser el vencimiento más próximo."
          :error="mensaje('fecha_vencimiento')"
          :mostrar-errores="intento"
        />
      </template>
      <BaseDate
        v-model="form.fecha_movimiento"
        etiqueta="Fecha del movimiento"
        :max="hoy"
        :error="mensaje('fecha_movimiento')"
        :mostrar-errores="intento"
      />
    </FormSection>

    <div class="mf-resultado" :class="{ 'mf-resultado--mal': resultado !== null && resultado < 0 }" role="status" aria-live="polite">
      <div>
        <span>Stock actual</span>
        <strong>{{ producto && almacen ? cantidadTxt(stockActual) : '—' }}</strong>
      </div>
      <i class="ti ti-arrow-right" aria-hidden="true"></i>
      <div>
        <span>Stock resultante</span>
        <strong>{{ resultado === null ? '—' : cantidadTxt(resultado) }}</strong>
      </div>
      <small v-if="resultado !== null && resultado < 0">La salida supera el stock del almacén.</small>
      <small v-else-if="vencimientoActual">Vence el {{ fecha(vencimientoActual) }}</small>
    </div>

    <BaseInput
      v-model="form.observaciones"
      class="mf-obs"
      etiqueta="Observaciones"
      multilinea
      placeholder="Documento de respaldo, proveedor, responsable…"
      :error="mensaje('observaciones')"
      :mostrar-errores="intento"
    />
  </FormDrawer>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import FormDrawer from '@/components/ui/FormDrawer.vue';
import FormSection from '@/components/ui/FormSection.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseDate from '@/components/ui/BaseDate.vue';
import BaseRadioCards from '@/components/ui/BaseRadioCards.vue';
import movimientoService from '@/services/modules/movimientoService';
import { obtenerMensajeError } from '@/services/errorService';
import { opcionAlmacen, opcionProducto } from '@/utils/opcionesSelect';
import { hoyIso, sumarDias } from '@/utils/fechas';
import { fecha, numero } from '@/utils/formato';

const CLASES = [
  { valor: 'Entrada', titulo: 'Entrada', descripcion: 'Compra, devolución o traslado que llega', icono: 'ti-arrow-down-to-arc' },
  { valor: 'Salida', titulo: 'Salida', descripcion: 'Venta, uso o traslado que sale', icono: 'ti-arrow-up-from-arc' },
  { valor: 'Ajuste', titulo: 'Ajuste', descripcion: 'Corregir el stock o retirar lo vencido', icono: 'ti-adjustments' },
];

const RAZONES_AJUSTE = [
  { valor: 'conteo', titulo: 'Conteo físico', descripcion: 'El stock real es distinto al del sistema' },
  { valor: 'vencimiento', titulo: 'Producto vencido', descripcion: 'Se retira lo vencido del almacén' },
];

const MOTIVOS = {
  Entrada: ['Compra', 'Devolucion', 'Traslado_entrada', 'Otro'],
  Salida: ['Venta', 'Traslado_salida', 'Otro'],
};

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  productos: { type: Array, default: () => [] },
  almacenes: { type: Array, default: () => [] },
  inicial: { type: Object, default: () => ({}) }, // { clase, id_producto, id_almacen, razonAjuste }
});

const emit = defineEmits(['update:modelValue', 'guardado']);

const hoy = hoyIso();
const manana = sumarDias(hoy, 1);
const vacio = () => ({
  clase: 'Entrada',
  id_producto: null,
  id_almacen: null,
  cantidad: '',
  contado: '',
  motivo: 'Compra',
  razonAjuste: 'conteo',
  fecha_movimiento: hoy,
  fecha_vencimiento: '',
  fecha_vencimiento_siguiente: '',
  observaciones: '',
});

const form = reactive(vacio());
const errores = reactive({});
const intento = ref(false);
const guardando = ref(false);
const errorGeneral = ref('');

const almacenesActivos = computed(() => props.almacenes.filter((a) => a.estado !== 'Inactivo'));
const almacen = computed(() => almacenesActivos.value.find((a) => a.id === form.id_almacen) || null);
const producto = computed(() => props.productos.find((p) => p.id === form.id_producto) || null);
const unidad = computed(() => producto.value?.unidad_medida || '');
const motivos = computed(() => MOTIVOS[form.clase] || []);

const inventario = computed(() => (producto.value?.inventarios || []).find((i) => i.id_almacen === form.id_almacen) || null);
const stockActual = computed(() => Number(inventario.value?.stock_actual ?? 0));
const vencimientoActual = computed(() => inventario.value?.fecha_vencimiento || null);

const opcionesProducto = computed(() =>
  props.productos
    .filter((p) => p.activo !== false)
    .map((p) => {
      if (!almacen.value) return opcionProducto(p);

      const inv = (p.inventarios || []).find((i) => i.id_almacen === almacen.value.id);

      return opcionProducto(p, { almacen: almacen.value.nombre_almacen, stock: Number(inv?.stock_actual ?? 0) });
    }),
);

// Número escrito con coma o punto decimal («12,5» o «12.5»).
function aNumero(texto) {
  const t = String(texto ?? '').trim().replace(/\s/g, '');

  if (!t) return null;

  const normal = t.includes(',') ? t.replace(/\./g, '').replace(',', '.') : t;

  return /^-?\d+(\.\d+)?$/.test(normal) ? Number(normal) : NaN;
}

const cantidadNum = computed(() => aNumero(form.cantidad));

// Lo que realmente se envía al backend (tipo, motivo, cantidad).
const envio = computed(() => {
  if (form.clase === 'Ajuste') {
    if (form.razonAjuste === 'vencimiento') return { tipo: 'Salida', motivo: 'Ajuste_salida', cantidad: cantidadNum.value, por_vencimiento: true };

    const contado = aNumero(form.contado);

    if (contado === null || Number.isNaN(contado)) return { tipo: null, motivo: null, cantidad: null };

    const diferencia = Math.round((contado - stockActual.value) * 1000) / 1000;

    return diferencia >= 0
      ? { tipo: 'Entrada', motivo: 'Ajuste_entrada', cantidad: diferencia }
      : { tipo: 'Salida', motivo: 'Ajuste_salida', cantidad: -diferencia };
  }

  return { tipo: form.clase, motivo: form.motivo, cantidad: cantidadNum.value };
});

const resultado = computed(() => {
  if (!producto.value || !almacen.value) return null;
  if (form.clase === 'Ajuste' && form.razonAjuste === 'conteo') {
    const c = aNumero(form.contado);

    return c === null || Number.isNaN(c) ? null : c;
  }

  const c = envio.value.cantidad;

  if (c === null || Number.isNaN(c)) return null;

  return envio.value.tipo === 'Entrada' ? stockActual.value + c : stockActual.value - c;
});

const cantidadTxt = (v) => `${numero(v, { decimales: 3 })} ${unidad.value}`.trim();

function validar() {
  for (const k of Object.keys(errores)) delete errores[k];

  if (!form.id_almacen) errores.id_almacen = 'Elige el almacén.';
  if (!form.id_producto) errores.id_producto = 'Elige el producto.';

  const conteo = form.clase === 'Ajuste' && form.razonAjuste === 'conteo';

  if (conteo) {
    const c = aNumero(form.contado);

    if (c === null) errores.contado = 'Escribe el stock contado.';
    else if (Number.isNaN(c) || c < 0) errores.contado = 'Escribe un número igual o mayor a 0, por ejemplo 120 o 12,5.';
    else if (/[.,]\d{4,}$/.test(String(form.contado).trim())) errores.contado = 'Usa como máximo 3 decimales.';
    else if (producto.value && almacen.value && envio.value.cantidad === 0) errores.contado = 'El conteo es igual al stock actual: no hay nada que ajustar.';
  } else {
    const c = cantidadNum.value;

    if (c === null) errores.cantidad = 'Escribe la cantidad.';
    else if (Number.isNaN(c) || c <= 0) errores.cantidad = 'La cantidad debe ser mayor a 0, por ejemplo 10 o 2,5.';
    else if (c > 1000000) errores.cantidad = 'La cantidad no puede superar 1.000.000.';
    else if (/[.,]\d{4,}$/.test(String(form.cantidad).trim())) errores.cantidad = 'Usa como máximo 3 decimales.';
    else if (resultado.value !== null && resultado.value < 0) errores.cantidad = `Solo hay ${cantidadTxt(stockActual.value)} en este almacén.`;
  }

  if (form.clase !== 'Ajuste' && !form.motivo) errores.motivo = 'Elige el motivo.';
  if (form.fecha_movimiento && form.fecha_movimiento > hoy) errores.fecha_movimiento = 'La fecha del movimiento no puede ser futura.';
  if (form.clase === 'Entrada' && form.fecha_vencimiento && form.fecha_vencimiento < hoy) errores.fecha_vencimiento = 'El lote no puede estar vencido: elige hoy o una fecha posterior.';

  if (form.clase === 'Ajuste' && form.razonAjuste === 'vencimiento' && resultado.value > 0) {
    if (!form.fecha_vencimiento_siguiente) errores.fecha_vencimiento_siguiente = 'Indica cuándo vence el lote que queda en el almacén.';
    else if (form.fecha_vencimiento_siguiente <= hoy) errores.fecha_vencimiento_siguiente = 'El siguiente lote debe vencer después de hoy.';
  }

  return !Object.keys(errores).length;
}

const mensaje = (campo) => errores[campo] || '';

watch(
  () => form.clase,
  (clase) => {
    if (MOTIVOS[clase] && !MOTIVOS[clase].includes(form.motivo)) form.motivo = MOTIVOS[clase][0];
  },
);

watch(form, () => intento.value && validar(), { deep: true });

watch(
  () => props.modelValue,
  (abierto) => {
    if (!abierto) return;

    Object.assign(form, vacio(), props.inicial || {});

    if (!form.id_almacen && almacenesActivos.value.length === 1) form.id_almacen = almacenesActivos.value[0].id;

    for (const k of Object.keys(errores)) delete errores[k];
    intento.value = false;
    errorGeneral.value = '';
  },
  { immediate: true },
);

async function guardar() {
  if (guardando.value) return;

  intento.value = true;
  errorGeneral.value = '';

  if (!validar()) return;

  const e = envio.value;
  const datos = {
    id_producto: form.id_producto,
    id_almacen: form.id_almacen,
    tipo: e.tipo,
    motivo: e.motivo,
    cantidad: e.cantidad,
    fecha_movimiento: form.fecha_movimiento || null,
    observaciones: String(form.observaciones || '').trim() || null,
  };

  if (form.clase === 'Ajuste' && form.razonAjuste === 'conteo') {
    datos.observaciones = [`Ajuste por conteo físico: ${cantidadTxt(aNumero(form.contado))}.`, datos.observaciones].filter(Boolean).join(' ');
  }

  if (e.tipo === 'Entrada' && form.clase === 'Entrada' && form.fecha_vencimiento) datos.fecha_vencimiento = form.fecha_vencimiento;

  if (e.por_vencimiento) {
    datos.por_vencimiento = true;

    if (resultado.value > 0) datos.fecha_vencimiento_siguiente = form.fecha_vencimiento_siguiente;
  }

  guardando.value = true;

  try {
    const { data } = await movimientoService.registrar(datos);

    emit('guardado', data);
    emit('update:modelValue', false);
  } catch (err) {
    const del = err?.response?.data?.errors || {};
    const mapa = { tipo: 'cantidad', motivo: form.clase === 'Ajuste' ? 'cantidad' : 'motivo', por_vencimiento: 'cantidad' };

    for (const [campo, lista] of Object.entries(del)) errores[mapa[campo] || campo] = Array.isArray(lista) ? lista[0] : String(lista);

    errorGeneral.value = Object.keys(del).length ? 'Revisa los campos marcados.' : obtenerMensajeError(err, 'No se pudo registrar el movimiento.');
  } finally {
    guardando.value = false;
  }
}

function textoMotivo(m) {
  return { Compra: 'Compra', Venta: 'Venta', Devolucion: 'Devolución', Traslado_entrada: 'Traslado (llega)', Traslado_salida: 'Traslado (sale)', Otro: 'Otro' }[m] || m;
}
</script>

<style scoped>
.mf-ancho { grid-column: 1 / -1; }
.mf-error { margin: 0 0 12px; padding: 10px 12px; border-radius: 12px; background: #fef2f2; color: #b91c1c; font-weight: 600; font-size: 13px; }
.mf-resultado { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 18px; margin: 4px 0 16px; padding: 14px 16px; border-radius: 16px; background: #edfaf4; color: #0d3d2b; }
.mf-resultado div { display: grid; gap: 2px; }
.mf-resultado span { font-size: 12px; color: #4a6070; font-weight: 600; }
.mf-resultado strong { font-size: 18px; }
.mf-resultado small { flex-basis: 100%; font-size: 12px; font-weight: 600; }
.mf-resultado--mal { background: #fef2f2; color: #b91c1c; }
.mf-obs { margin-top: 4px; }
</style>
