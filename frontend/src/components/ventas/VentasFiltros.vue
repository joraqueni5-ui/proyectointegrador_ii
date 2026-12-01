<template>
  <div class="ventas-filtros-card">
    <div class="ventas-filtros-head">
      <div>
        <h2>Historial de ventas</h2>
        <p>
          Busca ventas por número de factura, productor, método de pago o estado.
        </p>
      </div>

      <button
        class="btn btn-s"
        type="button"
        :disabled="loading"
        @click="$emit('actualizar')"
      >
        <i class="ti ti-refresh"></i>
        {{ loading ? 'Actualizando...' : 'Actualizar' }}
      </button>
    </div>

    <div class="ventas-filtros-body">
      <div class="ventas-search">
        <i class="ti ti-search"></i>

        <input
          :value="busqueda"
          placeholder="Buscar factura o productor..."
          @input="$emit('update:busqueda', $event.target.value)"
          @keyup.enter="$emit('buscar')"
        />
      </div>

      <BaseSelect
        :model-value="estado"
        aria-label="Estado"
        :opciones="[
          { valor: 'Pagada', etiqueta: 'Pagada' },
          { valor: 'Pendiente', etiqueta: 'Pendiente' },
          { valor: 'Parcial', etiqueta: 'Parcial' },
          { valor: 'Anulada', etiqueta: 'Anulada' },
        ]"
        vacio="Todos los estados"
        :valor-vacio="''"
        variante="filtro"
        @update:model-value="(v) => $emit('update:estado', v)"
      />

      <button
        class="btn btn-p"
        type="button"
        @click="$emit('buscar')"
      >
        <i class="ti ti-filter"></i>
        Buscar
      </button>

      <button
        class="btn btn-s"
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
defineProps({
  busqueda: {
    type: String,
    default: '',
  },
  estado: {
    type: String,
    default: '',
  },
  loading: {
    type: Boolean,
    default: false,
  },
});

defineEmits([
  'update:busqueda',
  'update:estado',
  'buscar',
  'limpiar',
  'actualizar',
]);
</script>