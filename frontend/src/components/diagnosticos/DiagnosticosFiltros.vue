<template>
  <div class="diagnosticos-panel-head">
    <div>
      <h2>Historial de diagnósticos</h2>
      <p>
        Filtra los análisis por inspección, estado de validación o búsqueda general.
      </p>
    </div>

    <div class="diagnosticos-filters">
      <div class="diagnosticos-search">
        <i class="ti ti-search"></i>

        <input
          :value="search"
          placeholder="Buscar enfermedad, parcela o productor..."
          @input="$emit('update:search', $event.target.value)"
          @keyup.enter="$emit('buscar')"
        />
      </div>

      <BaseSelect
        :model-value="idInspeccion"
        variante="filtro"
        aria-label="Inspección"
        vacio="Todas las inspecciones"
        :valor-vacio="''"
        :opciones="inspecciones.map((i) => comoTexto(opcionInspeccion(i)))"
        @update:model-value="(v) => $emit('update:idInspeccion', v)"
      />

      <BaseSelect
        :model-value="estadoValidacion"
        aria-label="Estado de validación"
        :opciones="[
          { valor: 'Pendiente', etiqueta: 'Pendiente' },
          { valor: 'Confirmado', etiqueta: 'Confirmado' },
          { valor: 'Corregido', etiqueta: 'Corregido' },
          { valor: 'Rechazado', etiqueta: 'Rechazado' },
        ]"
        vacio="Todos los estados"
        :valor-vacio="''"
        variante="filtro"
        @update:model-value="(v) => $emit('update:estadoValidacion', v)"
      />

      <button
        class="btn btn-s"
        type="button"
        @click="$emit('buscar')"
      >
        <i class="ti ti-filter"></i>
        Filtrar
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
import { comoTexto, opcionInspeccion } from '@/utils/opcionesSelect';
defineProps({
  inspecciones: {
    type: Array,
    default: () => [],
  },
  search: {
    type: String,
    default: '',
  },
  idInspeccion: {
    type: [String, Number],
    default: '',
  },
  estadoValidacion: {
    type: String,
    default: '',
  },
});

defineEmits([
  'update:search',
  'update:idInspeccion',
  'update:estadoValidacion',
  'buscar',
  'limpiar',
]);

function formatDate(fecha) {
  if (!fecha) {
    return '—';
  }

  return new Date(fecha).toLocaleDateString('es-BO', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
  });
}
</script>