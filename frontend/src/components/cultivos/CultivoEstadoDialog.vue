<template>
  <Teleport to="body">
    <div v-if="modelValue" v-modal="cerrar" class="ced__fondo" @mousedown.self="cerrar">
      <div class="ced" role="dialog" aria-modal="true" :aria-labelledby="`${uid}-t`">
        <h2 :id="`${uid}-t`">Cambiar el estado de {{ cultivo?.variedad_papa }}</h2>
        <p class="ced__texto">No se borra el historial de visitas ni de cosechas; solo cambia en qué etapa de su vida está el cultivo.</p>

        <BaseRadioCards v-model="estado" :opciones="opciones" :columnas="1" />

        <p v-if="error" class="ced__error" role="alert">{{ error }}</p>

        <div class="ced__acciones">
          <BaseButton variante="secundario" :disabled="guardando" @click="cerrar">No, volver</BaseButton>
          <BaseButton :cargando="guardando" texto-cargando="Guardando…" :disabled="estado === cultivo?.estado" @click="$emit('confirmar', estado)">Cambiar estado</BaseButton>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { computed, ref, useId, watch } from 'vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseRadioCards from '@/components/ui/BaseRadioCards.vue';

// Cambio de estado de un cultivo. Las opciones que el servidor rechazaría (por ejemplo, marcar como
// perdido un cultivo con cosechas) se muestran deshabilitadas con el motivo; el servidor decide igual.
const props = defineProps({
  modelValue: { type: Boolean, default: false },
  cultivo: { type: Object, default: null },
  guardando: { type: Boolean, default: false },
  error: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue', 'confirmar']);

const uid = `ced-${useId()}`;
const estado = ref('Activo');

const opciones = computed(() => {
  const c = props.cultivo;
  const conCosechas = Number(c?.cosechas_count || 0) > 0;
  const reactivar = c?.estado !== 'Activo';

  return [
    {
      valor: 'Activo',
      titulo: 'Activo',
      icono: 'ti-plant-2',
      descripcion: reactivar && conCosechas ? 'No se puede: ya tiene cosechas registradas.' : 'En campo: se le pueden registrar visitas y cosechas.',
      deshabilitada: reactivar && conCosechas,
    },
    { valor: 'Cosechado', titulo: 'Cosechado', icono: 'ti-basket', descripcion: 'Terminó su ciclo; libera la parcela para una nueva siembra.' },
    {
      valor: 'Perdido',
      titulo: 'Perdido',
      icono: 'ti-cloud-storm',
      descripcion: conCosechas ? 'No se puede: ya tiene cosechas registradas.' : 'Se perdió por helada, granizo, plaga u otra causa.',
      deshabilitada: conCosechas,
    },
    {
      valor: 'Abandonado',
      titulo: 'Abandonado',
      icono: 'ti-circle-off',
      descripcion: conCosechas ? 'No se puede: ya tiene cosechas registradas.' : 'Se dejó de atender antes de cosecharlo.',
      deshabilitada: conCosechas,
    },
  ];
});

watch(
  () => props.modelValue,
  (abierto) => {
    if (abierto) estado.value = props.cultivo?.estado || 'Activo';
  }
);

function cerrar() {
  if (props.guardando) return;

  emit('update:modelValue', false);
}
</script>

<style scoped>
.ced__fondo {
  position: fixed;
  inset: 0;
  z-index: var(--z-confirm);
  display: grid;
  place-items: center;
  padding: 16px;
  background: var(--f-rgb-15-23-42-0_55);
}

.ced {
  width: min(480px, 100%);
  max-height: calc(100vh - 48px);
  overflow-y: auto;
  display: grid;
  gap: 14px;
  padding: 24px;
  background: var(--f-fff);
  border-radius: 20px;
  box-shadow: var(--s-4);
}

.ced h2 {
  margin: 0;
  font-size: 19px;
  font-weight: 800;
}

.ced__texto {
  margin: 0;
  font-size: 14px;
  color: var(--t-4a6070);
}

.ced__error {
  margin: 0;
  padding: 10px 12px;
  background: var(--f-fef2f2);
  color: var(--t-b91c1c);
  border-radius: 12px;
  font-size: 13px;
  font-weight: 600;
}

.ced__acciones {
  display: flex;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: 10px;
}
</style>
