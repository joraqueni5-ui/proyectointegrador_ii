<template>
  <div class="cotizaciones-filtros-card">
    <div class="cotizaciones-filtros-head">
      <div>
        <h2>Listado de cotizaciones</h2>
        <p>
          Busca por número de cotización, productor o estado comercial.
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

    <div class="cotizaciones-filtros-body">
      <div class="cotizaciones-search">
        <i class="ti ti-search"></i>

        <input
          :value="busqueda"
          placeholder="Buscar cotización o productor..."
          @input="$emit('update:busqueda', $event.target.value)"
          @keyup.enter="$emit('buscar')"
        />
      </div>

      <BaseSelect
        :model-value="estado"
        aria-label="Estado"
        :opciones="[
          { valor: 'Pendiente', etiqueta: 'Pendiente' },
          { valor: 'Aprobada', etiqueta: 'Aprobada' },
          { valor: 'Rechazada', etiqueta: 'Rechazada' },
          { valor: 'Convertida', etiqueta: 'Convertida' },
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