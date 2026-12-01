<template>
  <div class="reportes-filtros-card">
    <div class="reportes-filtros-head">
      <div>
        <h2>Filtros del reporte</h2>
        <p>
          Ajusta los parámetros antes de generar la vista previa, Excel o PDF.
        </p>
      </div>

      <span class="reportes-filter-badge">
        {{ etiquetaTipo(filtros.tipo) }}
      </span>
    </div>

    <div class="reportes-filtros-grid">
      <div v-if="usaFechas" class="form-group">
        <BaseDate
          :model-value="filtros.fecha_inicio"
          @update:model-value="(v) => updateField('fecha_inicio', v)"
          etiqueta="Fecha inicio"
        />
      </div>

      <div v-if="usaFechas" class="form-group">
        <BaseDate
          :model-value="filtros.fecha_fin"
          @update:model-value="(v) => updateField('fecha_fin', v)"
          etiqueta="Fecha fin"
        />
      </div>

      <div v-if="usaProducto" class="form-group">
        <BaseSelect
          :model-value="filtros.id_producto"
          etiqueta="Producto"
          variante="filtro"
          vacio="Todos los productos"
          :valor-vacio="''"
          :opciones="productos.map((p) => comoTexto(opcionProducto(p)))"
          @update:model-value="(v) => updateField('id_producto', v)"
        />
      </div>

      <div v-if="usaCategoria" class="form-group">
        <BaseSelect
          :model-value="filtros.categoria"
          etiqueta="Categoría"
          :opciones="[
            { valor: 'Semilla', etiqueta: 'Semilla' },
            { valor: 'Bioinsumo', etiqueta: 'Bioinsumo' },
            { valor: 'Agroquimico', etiqueta: 'Agroquímico' },
            { valor: 'Fertilizante', etiqueta: 'Fertilizante' },
            { valor: 'Equipo', etiqueta: 'Equipo' },
            { valor: 'Otro', etiqueta: 'Otro' },
          ]"
          vacio="Todas las categorías"
          :valor-vacio="''"
          variante="filtro"
          @update:model-value="(v) => updateField('categoria', v)"
        />
      </div>

      <div v-if="usaAlmacen" class="form-group">
        <BaseSelect
          :model-value="filtros.id_almacen"
          etiqueta="Almacén"
          variante="filtro"
          vacio="Todos los almacenes"
          :valor-vacio="''"
          :opciones="almacenes.map((a) => comoTexto(opcionAlmacen(a)))"
          @update:model-value="(v) => updateField('id_almacen', v)"
        />
      </div>

      <div v-if="usaResponsable" class="form-group">
        <BaseSelect
          :model-value="filtros.id_responsable"
          etiqueta="Responsable del almacén"
          variante="filtro"
          vacio="Todos los responsables"
          :valor-vacio="''"
          :opciones="responsables.map((r) => ({ valor: String(r.id), etiqueta: r.nombre }))"
          @update:model-value="(v) => updateField('id_responsable', v)"
        />
      </div>

      <div v-if="usaProductor" class="form-group">
        <BaseSelect
          :model-value="filtros.id_productor"
          etiqueta="Productor"
          variante="filtro"
          vacio="Todos los productores"
          :valor-vacio="''"
          :opciones="productores.map((p) => comoTexto(opcionProductor(p)))"
          @update:model-value="(v) => updateField('id_productor', v)"
        />
      </div>

      <div v-if="usaEstado" class="form-group">
        <BaseSelect
          :model-value="filtros.estado"
          etiqueta="Estado"
          variante="filtro"
          vacio="Todos los estados"
          :valor-vacio="''"
          :opciones="estadosDisponibles.map((e) => ({ valor: e, etiqueta: e }))"
          @update:model-value="(v) => updateField('estado', v)"
        />
      </div>

      <div v-if="usaMetodoPago" class="form-group">
        <BaseSelect
          :model-value="filtros.metodo_pago"
          etiqueta="Método de pago"
          :opciones="[
            { valor: 'Efectivo', etiqueta: 'Efectivo' },
            { valor: 'Transferencia', etiqueta: 'Transferencia' },
            { valor: 'QR', etiqueta: 'QR' },
            { valor: 'Credito', etiqueta: 'Crédito' },
            { valor: 'Otro', etiqueta: 'Otro' },
          ]"
          vacio="Todos los métodos"
          :valor-vacio="''"
          variante="filtro"
          @update:model-value="(v) => updateField('metodo_pago', v)"
        />
      </div>

      <div v-if="usaTipoMovimiento" class="form-group">
        <BaseSelect
          :model-value="filtros.tipo_movimiento"
          etiqueta="Tipo de movimiento"
          :opciones="[
            { valor: 'Entrada', etiqueta: 'Entrada' },
            { valor: 'Salida', etiqueta: 'Salida' },
          ]"
          vacio="Todos"
          :valor-vacio="''"
          variante="filtro"
          @update:model-value="(v) => updateField('tipo_movimiento', v)"
        />
      </div>

      <div v-if="usaMotivo" class="form-group">
        <BaseSelect
          :model-value="filtros.motivo"
          etiqueta="Motivo"
          :opciones="[
            { valor: 'Compra', etiqueta: 'Compra' },
            { valor: 'Venta', etiqueta: 'Venta' },
            { valor: 'Devolucion', etiqueta: 'Devolución' },
            { valor: 'Ajuste_entrada', etiqueta: 'Ajuste entrada' },
            { valor: 'Ajuste_salida', etiqueta: 'Ajuste salida' },
            { valor: 'Traslado_entrada', etiqueta: 'Traslado entrada' },
            { valor: 'Traslado_salida', etiqueta: 'Traslado salida' },
            { valor: 'Otro', etiqueta: 'Otro' },
          ]"
          vacio="Todos los motivos"
          :valor-vacio="''"
          variante="filtro"
          @update:model-value="(v) => updateField('motivo', v)"
        />
      </div>

      <div v-if="usaMontos" class="form-group">
        <label>Monto mínimo</label>
        <input
          :value="filtros.monto_min"
          type="number"
          min="0"
          step="0.01"
          placeholder="0.00"
          @input="updateField('monto_min', $event.target.value)"
        />
      </div>

      <div v-if="usaMontos" class="form-group">
        <label>Monto máximo</label>
        <input
          :value="filtros.monto_max"
          type="number"
          min="0"
          step="0.01"
          placeholder="0.00"
          @input="updateField('monto_max', $event.target.value)"
        />
      </div>
    </div>
  </div>
</template>

<script setup>
import BaseDate from '@/components/ui/BaseDate.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import { comoTexto, opcionAlmacen, opcionProducto, opcionProductor } from '@/utils/opcionesSelect';
const props = defineProps({
  filtros: {
    type: Object,
    required: true,
  },
  productos: {
    type: Array,
    default: () => [],
  },
  almacenes: {
    type: Array,
    default: () => [],
  },
  productores: {
    type: Array,
    default: () => [],
  },
  responsables: {
    type: Array,
    default: () => [],
  },
  estadosDisponibles: {
    type: Array,
    default: () => [],
  },
  usaFechas: Boolean,
  usaProducto: Boolean,
  usaCategoria: Boolean,
  usaAlmacen: Boolean,
  usaResponsable: Boolean,
  usaProductor: Boolean,
  usaEstado: Boolean,
  usaMetodoPago: Boolean,
  usaTipoMovimiento: Boolean,
  usaMotivo: Boolean,
  usaMontos: Boolean,
});

const emit = defineEmits(['update:filtros']);

function updateField(field, value) {
  emit('update:filtros', {
    ...props.filtros,
    [field]: value,
  });
}

function etiquetaTipo(tipo) {
  return {
    inventario: 'Inventario',
    movimientos: 'Movimientos',
    ventas: 'Ventas',
    cotizaciones: 'Cotizaciones',
    alertas_stock: 'Alertas de stock',
  }[tipo] || 'Reporte';
}
</script>