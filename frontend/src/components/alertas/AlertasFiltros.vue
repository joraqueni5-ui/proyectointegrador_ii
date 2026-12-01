<template>
  <div class="alertas-filtros-card">
    <!-- CABECERA -->
    <div class="alertas-filtros-head">
      <div>
        <h2>Filtros</h2>

        <p>Filtra las alertas por prioridad, estado general y etapa de seguimiento.</p>
      </div>

      <button type="button" class="btn btn-s" :disabled="loading" @click="$emit('actualizar')">
        <i class="ti ti-refresh"></i>

        Actualizar
      </button>
    </div>

    <!-- CUERPO -->
    <div class="alertas-filtros-body">
      <!-- NIVEL DE RIESGO -->
      <div class="alertas-filter-group">
        <BaseSelect
          :model-value="nivel"
          etiqueta="Nivel de riesgo"
          :opciones="[
            { valor: 'Critico', etiqueta: 'Crítico' },
            { valor: 'Alto', etiqueta: 'Alto' },
            { valor: 'Medio', etiqueta: 'Medio' },
            { valor: 'Bajo', etiqueta: 'Bajo' },
          ]"
          vacio="Todos"
          :valor-vacio="''"
          variante="filtro"
          :disabled="loading"
          @update:model-value="(v) => $emit('update:nivel', v)"
        />
      </div>

      <!-- ESTADO GENERAL -->
      <div class="alertas-filter-group">
        <BaseSelect
          :model-value="estado"
          etiqueta="Estado general"
          :opciones="[
            { valor: 'Activa', etiqueta: 'Activa' },
            { valor: 'Atendida', etiqueta: 'Atendida' },
            { valor: 'Ignorada', etiqueta: 'Ignorada' },
            { valor: 'Vencida', etiqueta: 'Vencida' },
          ]"
          vacio="Todos"
          :valor-vacio="''"
          variante="filtro"
          :disabled="loading"
          @update:model-value="(v) => $emit('update:estado', v)"
        />
      </div>

      <!-- ESTADO DE SEGUIMIENTO -->
      <div class="alertas-filter-group">
        <BaseSelect
          :model-value="estadoSeguimiento"
          etiqueta="Estado de seguimiento"
          :opciones="[
            { valor: 'Nueva', etiqueta: 'Nueva' },
            { valor: 'En_revision', etiqueta: 'En revisión' },
            { valor: 'Planificada', etiqueta: 'Planificada' },
            { valor: 'En_tratamiento', etiqueta: 'En tratamiento' },
            { valor: 'En_seguimiento', etiqueta: 'En seguimiento' },
            { valor: 'Resuelta', etiqueta: 'Resuelta' },
            { valor: 'Escalada', etiqueta: 'Escalada' },
            { valor: 'Reincidente', etiqueta: 'Reincidente' },
            { valor: 'Descartada', etiqueta: 'Descartada' },
          ]"
          vacio="Todos"
          :valor-vacio="''"
          variante="filtro"
          :disabled="loading"
          @update:model-value="(v) => $emit('update:estadoSeguimiento', v)"
        />
      </div>

      <!-- SOLO MIS ALERTAS -->
      <label class="alertas-check-filter">
        <input
          type="checkbox"
          :checked="soloMias"
          :disabled="loading"
          @change="$emit('update:soloMias', $event.target.checked)"
        />

        <span>
          <i class="ti ti-user"></i>

          Solo mis alertas
        </span>
      </label>

      <!-- BOTONES -->
      <button type="button" class="btn btn-p" :disabled="loading" @click="$emit('buscar')">
        <i class="ti ti-search"></i>

        Buscar
      </button>

      <button type="button" class="btn btn-s" :disabled="loading" @click="$emit('limpiar')">
        <i class="ti ti-eraser"></i>

        Limpiar
      </button>
    </div>
  </div>
</template>

<script setup>
import BaseSelect from '@/components/ui/BaseSelect.vue';
defineProps({
  nivel: {
    type: String,
    default: '',
  },
  estado: {
    type: String,
    default: '',
  },
  estadoSeguimiento: {
    type: String,
    default: '',
  },
  soloMias: {
    type: Boolean,
    default: false,
  },
  loading: {
    type: Boolean,
    default: false,
  },
});

defineEmits([
  'update:nivel',
  'update:estado',
  'update:estadoSeguimiento',
  'update:soloMias',
  'buscar',
  'limpiar',
  'actualizar',
]);
</script>
