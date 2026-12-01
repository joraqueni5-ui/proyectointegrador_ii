<template>
  <div class="inventario-panel-head alertas-stock-panel-head">
    <div>
      <h2>Listado de alertas</h2>
      <p>
        Revisa productos sin stock, bajo mínimo o con alerta preventiva.
      </p>
    </div>

    <div class="inventario-filters alertas-stock-filters">
      <div class="alertas-stock-search">
        <i class="ti ti-search"></i>

        <input
          :value="search"
          placeholder="Buscar producto, código o almacén..."
          @input="$emit('update:search', $event.target.value)"
          @keyup.enter="$emit('buscar')"
        />
      </div>

      <BaseSelect
        :model-value="estado"
        aria-label="Estado del stock"
        :opciones="[
          { valor: 'sin_stock', etiqueta: 'Sin stock' },
          { valor: 'bajo_minimo', etiqueta: 'Bajo mínimo' },
          { valor: 'alerta', etiqueta: 'Alerta preventiva' },
        ]"
        vacio="Todos los estados"
        :valor-vacio="''"
        variante="filtro"
        @update:model-value="(v) => $emit('update:estado', v)"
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
defineProps({
  search: {
    type: String,
    default: '',
  },
  estado: {
    type: String,
    default: '',
  },
});

defineEmits([
  'update:search',
  'update:estado',
  'buscar',
  'limpiar',
]);
</script>