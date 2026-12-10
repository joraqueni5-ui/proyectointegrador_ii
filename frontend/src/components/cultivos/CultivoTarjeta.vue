<template>
  <article class="ct" :class="{ 'is-resaltada': resaltada }">
    <button type="button" class="ct__abrir" :aria-label="`Ver el cultivo ${cultivo.variedad_papa} en ${nombreParcela}`" @click="$emit('ver', cultivo)"></button>

    <header class="ct__cabeza">
      <div class="ct__titulo">
        <strong>{{ cultivo.variedad_papa || 'Sin variedad' }}</strong>
        <span>
          {{ nombreParcela }}
          <span v-if="cultivo.parcela?.codigo_parcela" class="codigo">{{ cultivo.parcela.codigo_parcela }}</span>
        </span>
      </div>
      <div class="ct__estado">
        <StatusBadge :estado="cultivo.estado" />
        <RowMenu v-if="acciones.length" :acciones="acciones" :etiqueta="cultivo.variedad_papa" @accion="(id) => $emit('accion', { id, fila: cultivo })" />
      </div>
    </header>

    <p class="ct__sec">
      <i class="ti ti-user" aria-hidden="true"></i>{{ productor || 'Sin productor' }}
      <template v-if="comunidad"> · {{ comunidad }}</template>
      <template v-if="cultivo.parcela?.superficie_ha"> · {{ hectareas(cultivo.parcela.superficie_ha) }}</template>
    </p>

    <CultivoCiclo :cultivo="cultivo" :etapas="etapas" compacto />

    <p class="ct__pie">
      <span><i class="ti ti-seeding" aria-hidden="true"></i>{{ cultivo.cantidad_semilla_kg ? `${numero(cultivo.cantidad_semilla_kg)} kg de semilla` : 'Semilla sin registrar' }}</span>
      <span v-if="cultivo.procedencia_semilla">{{ cultivo.procedencia_semilla }}</span>
    </p>
  </article>
</template>

<script setup>
import { computed } from 'vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import RowMenu from '@/components/ui/RowMenu.vue';
import CultivoCiclo from '@/components/cultivos/CultivoCiclo.vue';
import { hectareas, numero } from '@/utils/formato';
import { nombreCortoProductor } from '@/utils/opcionesSelect';

const props = defineProps({
  cultivo: { type: Object, required: true },
  etapas: { type: Array, default: () => [] },
  acciones: { type: Array, default: () => [] },
  resaltada: { type: Boolean, default: false },
});

defineEmits(['ver', 'accion']);

const nombreParcela = computed(() => props.cultivo.parcela?.nombre_visible || props.cultivo.parcela?.codigo_parcela || 'Parcela sin datos');
const productor = computed(() => nombreCortoProductor(props.cultivo.parcela?.productor));
const comunidad = computed(() => props.cultivo.parcela?.productor?.comunidad?.nombre_comunidad || '');
</script>

<style scoped>
.ct {
  position: relative;
  display: grid;
  gap: 12px;
  align-content: start;
  padding: 16px;
  background: var(--f-fff);
  border: 2px solid var(--b-eef2f6);
  border-radius: 18px;
  transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.ct:hover {
  border-color: var(--b-a8e6c6);
  box-shadow: var(--s-23);
}

.ct.is-resaltada {
  border-color: var(--b-1a5c3e);
  box-shadow: 0 0 0 4px #edfaf4;
}

/* Botón que cubre la tarjeta: toda la tarjeta abre el detalle; el menú queda por encima. */
.ct__abrir {
  position: absolute;
  inset: 0;
  z-index: 0;
  border: 0;
  border-radius: inherit;
  background: transparent;
  cursor: pointer;
}

.ct__abrir:focus-visible {
  outline: 3px solid var(--b-2563eb);
  outline-offset: 2px;
}

.ct__cabeza {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
}

.ct__titulo {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.ct__titulo strong {
  font-size: 17px;
  font-weight: 800;
  color: var(--t-111827);
}

.ct__titulo > span {
  font-size: 13px;
  color: var(--t-4a6070);
}

.ct__estado {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  gap: 4px;
  flex: none;
}

.ct__estado:focus-within {
  z-index: 5; /* el menú abierto queda sobre las tarjetas vecinas */
}

.ct__sec,
.ct__pie {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 10px;
  margin: 0;
  font-size: 13px;
  color: var(--t-4a6070);
}

.ct__sec i,
.ct__pie i {
  margin-right: 4px;
}

.ct__pie {
  justify-content: space-between;
  padding-top: 10px;
  border-top: 1px solid var(--b-eef2f6);
  font-size: 12px;
}
</style>
