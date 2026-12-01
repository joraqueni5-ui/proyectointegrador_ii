<template>
  <div class="inventario-panel-head almacenes-panel-head">
    <div>
      <h2>Listado de almacenes</h2>
      <p>
        Filtra por nombre, ubicación, departamento o estado del almacén.
      </p>
    </div>

    <div class="inventario-filters almacenes-filters">
      <BaseSelect
        :model-value="estado"
        aria-label="Estado"
        :opciones="[
          { valor: 'Activo', etiqueta: 'Activos' },
          { valor: 'Inactivo', etiqueta: 'Inactivos' },
        ]"
        vacio="Todos los estados"
        :valor-vacio="''"
        variante="filtro"
        @update:model-value="(v) => $emit('update:estado', v)"
      />

      <BaseSelect
        :model-value="departamento"
        aria-label="Departamento"
        :opciones="[
          { valor: 'La Paz', etiqueta: 'La Paz' },
          { valor: 'Cochabamba', etiqueta: 'Cochabamba' },
          { valor: 'Santa Cruz', etiqueta: 'Santa Cruz' },
          { valor: 'Oruro', etiqueta: 'Oruro' },
          { valor: 'Potosí', etiqueta: 'Potosí' },
          { valor: 'Chuquisaca', etiqueta: 'Chuquisaca' },
          { valor: 'Tarija', etiqueta: 'Tarija' },
          { valor: 'Beni', etiqueta: 'Beni' },
          { valor: 'Pando', etiqueta: 'Pando' },
        ]"
        vacio="Todos los departamentos"
        :valor-vacio="''"
        variante="filtro"
        @update:model-value="(v) => $emit('update:departamento', v)"
      />

      <div class="almacenes-search">
        <i class="ti ti-search"></i>
        <input
          :value="search"
          placeholder="Buscar almacén, ubicación o responsable..."
          @input="$emit('update:search', $event.target.value)"
          @keyup.enter="$emit('buscar')"
        />
      </div>

      <button class="inventario-btn-secondary" type="button" @click="$emit('buscar')">
        <i class="ti ti-filter"></i>
        Buscar
      </button>

      <button class="inventario-btn-secondary" type="button" @click="$emit('limpiar')">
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
  departamento: {
    type: String,
    default: '',
  },
});

defineEmits([
  'update:search',
  'update:estado',
  'update:departamento',
  'buscar',
  'limpiar',
]);
</script>