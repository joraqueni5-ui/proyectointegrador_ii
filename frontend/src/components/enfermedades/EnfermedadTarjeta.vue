<template>
  <article class="et" :class="{ 'is-inactiva': !enfermedad.activo, 'is-resaltada': resaltada }">
    <button type="button" class="et__abrir" :aria-label="`Ver ${enfermedad.nombre_comun}`" @click="$emit('ver', enfermedad)"></button>

    <div class="et__cabeza">
      <span class="et__foto" :style="{ '--color': colorEnfermedad(enfermedad) }">
        <img v-if="referencia?.foto" :src="referencia.foto" :alt="`Foto de referencia de ${enfermedad.nombre_comun}`" loading="lazy" />
        <i v-else :class="['ti', ICONOS[enfermedad.tipo] || 'ti-virus']" aria-hidden="true"></i>
      </span>
      <div class="et__nombres">
        <strong>{{ enfermedad.nombre_comun }}</strong>
        <em v-if="enfermedad.nombre_cientifico">{{ enfermedad.nombre_cientifico }}</em>
        <span class="codigo">{{ enfermedad.codigo_enfermedad }}</span>
      </div>
      <div class="et__menu">
        <RowMenu v-if="acciones.length" :acciones="acciones" :etiqueta="enfermedad.nombre_comun" @accion="(id) => $emit('accion', { id, fila: enfermedad })" />
      </div>
    </div>

    <div class="et__insignias">
      <StatusBadge :tono="TONO_RIESGO[riesgo]" :texto="`Riesgo ${riesgo === 'Critico' ? 'crítico' : riesgo.toLowerCase()}`" />
      <StatusBadge tono="gris" :texto="enfermedad.tipo || 'Sin tipo'" />
      <StatusBadge v-if="!enfermedad.activo" estado="Inactiva" />
    </div>

    <p class="et__sintomas">{{ enfermedad.sintomas || 'Sin síntomas registrados.' }}</p>

    <div class="et__productos">
      <template v-if="productos.length">
        <span v-for="p in productos.slice(0, 3)" :key="p.id" class="et__chip" :class="{ 'sin-stock': p.stock <= 0 }" :title="p.stock > 0 ? `Stock: ${numero(p.stock)} ${p.unidad_medida || ''}` : 'Sin stock'">{{ p.nombre_producto }}</span>
        <span v-if="productos.length > 3" class="et__chip et__chip--mas">+{{ productos.length - 3 }}</span>
      </template>
      <span v-else class="et__sin">Sin productos recomendados</span>
    </div>

    <p class="et__pie">{{ numero(enfermedad.diagnosticos_count ?? 0, { decimales: 0 }) }} {{ Number(enfermedad.diagnosticos_count) === 1 ? 'diagnóstico' : 'diagnósticos' }}</p>
  </article>
</template>

<script setup>
import { computed } from 'vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import RowMenu from '@/components/ui/RowMenu.vue';
import { referenciaDe } from '@/config/referenciasEnfermedades';
import { colorEnfermedad } from '@/utils/diagnostico';
import { numero } from '@/utils/formato';

const props = defineProps({
  enfermedad: { type: Object, required: true },
  acciones: { type: Array, default: () => [] },
  resaltada: { type: Boolean, default: false },
});

defineEmits(['ver', 'accion']);

const ICONOS = { Hongo: 'ti-mushroom', Bacteria: 'ti-microscope', Virus: 'ti-virus', Nematodo: 'ti-bug', Otro: 'ti-leaf' };
const TONO_RIESGO = { Critico: 'rojo', Alto: 'naranja', Medio: 'ambar', Bajo: 'verde' };

const referencia = computed(() => referenciaDe(props.enfermedad.codigo_enfermedad));
const riesgo = computed(() => (props.enfermedad.nivel_riesgo_base === 'Crítico' ? 'Critico' : props.enfermedad.nivel_riesgo_base) || 'Bajo');
const productos = computed(() =>
  (props.enfermedad.productos_recomendados || []).map((p) => ({ ...p, stock: Number(p.stock_total ?? 0) }))
);
</script>

<style scoped>
.et {
  position: relative;
  display: grid;
  gap: 12px;
  align-content: start;
  padding: 16px;
  background: var(--f-fff);
  border: 2px solid var(--b-eef2f6);
  border-radius: 18px;
}

.et:hover {
  border-color: var(--b-a8e6c6);
}

.et.is-resaltada {
  border-color: var(--b-1a5c3e);
  box-shadow: 0 0 0 4px #edfaf4;
}

.et.is-inactiva {
  background: var(--f-f8fafc);
}

.et__abrir {
  position: absolute;
  inset: 0;
  border: 0;
  border-radius: inherit;
  background: transparent;
  cursor: pointer;
}

.et__abrir:focus-visible {
  outline: 3px solid var(--b-2563eb);
  outline-offset: 2px;
}

.et__cabeza {
  display: flex;
  gap: 12px;
  align-items: flex-start;
}

.et__foto {
  flex: none;
  display: grid;
  place-items: center;
  width: 64px;
  height: 64px;
  border-radius: 14px;
  background: color-mix(in srgb, var(--color) 12%, var(--f-fff));
  color: var(--color);
  font-size: 28px;
  overflow: hidden;
}

.et__foto img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.et__nombres {
  display: grid;
  gap: 2px;
  min-width: 0;
  flex: 1;
}

.et__nombres strong {
  font-size: 16px;
  font-weight: 800;
}

.et__nombres em {
  font-size: 13px;
  color: var(--t-4a6070);
}

.et__nombres .codigo {
  justify-self: start;
}

.et__menu {
  position: relative;
  z-index: 1;
}

.et__menu:focus-within {
  z-index: 5;
}

.et__insignias,
.et__productos {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.et__sintomas {
  display: -webkit-box;
  margin: 0;
  overflow: hidden;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
  font-size: 13px;
  line-height: 1.45;
  color: var(--t-4a6070);
}

.et__chip {
  padding: 3px 10px;
  border-radius: 999px;
  background: var(--f-edfaf4);
  color: var(--t-0d3d2b);
  font-size: 12px;
  font-weight: 700;
}

.et__chip.sin-stock {
  background: var(--f-fef2f2);
  color: var(--t-b91c1c);
}

.et__chip--mas {
  background: var(--f-eef2f6);
  color: var(--t-4a6070);
}

.et__sin,
.et__pie {
  margin: 0;
  font-size: 12px;
  color: var(--t-4a6070);
}
</style>
