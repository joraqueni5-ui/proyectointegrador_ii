<template>
  <div class="inventario-panel-head movimientos-panel-head">
    <div>
      <h2>Historial de movimientos</h2>
      <p>
        Filtra por producto, almacén o tipo de movimiento.
      </p>
    </div>

    <div class="inventario-filters movimientos-filters">
      <BaseSelect
        :model-value="idProducto"
        variante="filtro"
        aria-label="Producto"
        vacio="Todos los productos"
        :valor-vacio="''"
        :opciones="productos.map((p) => comoTexto(opcionProducto(p)))"
        @update:model-value="(v) => $emit('update:idProducto', v)"
      />

      <BaseSelect
        :model-value="idAlmacen"
        variante="filtro"
        aria-label="Almacén"
        vacio="Todos los almacenes"
        :valor-vacio="''"
        :opciones="almacenes.map((a) => comoTexto(opcionAlmacen(a)))"
        @update:model-value="(v) => $emit('update:idAlmacen', v)"
      />

      <BaseSelect
        :model-value="tipo"
        aria-label="Tipo de movimiento"
        :opciones="[
          { valor: 'Entrada', etiqueta: 'Entradas' },
          { valor: 'Salida', etiqueta: 'Salidas' },
        ]"
        vacio="Todos"
        :valor-vacio="''"
        variante="filtro"
        @update:model-value="(v) => $emit('update:tipo', v)"
      />

      <button
        class="inventario-btn-secondary"
        type="button"
        @click="$emit('buscar')"
      >
        <i class="ti ti-filter"></i>
        Buscar
      </button>

      <button
        class="inventario-btn-secondary"
        type="button"
        @click="$emit('limpiar')"
      >
        <i class="ti ti-eraser"></i>
        Limpiar
      </button>
    </div>
  </div>
</template>

<script setup>
import BaseSelect from '@/components/ui/BaseSelect.vue';
import { comoTexto, opcionAlmacen, opcionProducto } from '@/utils/opcionesSelect';
defineProps({
  productos: {
    type: Array,
    default: () => [],
  },
  almacenes: {
    type: Array,
    default: () => [],
  },
  idProducto: {
    type: [String, Number],
    default: '',
  },
  idAlmacen: {
    type: [String, Number],
    default: '',
  },
  tipo: {
    type: String,
    default: '',
  },
});

defineEmits([
  'update:idProducto',
  'update:idAlmacen',
  'update:tipo',
  'buscar',
  'limpiar',
]);
</script>