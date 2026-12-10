<template>
  <DetailDrawer
    :model-value="modelValue"
    :titulo="enfermedad?.nombre_comun || 'Enfermedad'"
    :codigo="enfermedad?.codigo_enfermedad || ''"
    :subtitulo="enfermedad?.nombre_cientifico || ''"
    :ancho="620"
    @update:model-value="(v) => $emit('update:modelValue', v)"
  >
    <template #estado>
      <StatusBadge v-if="enfermedad" :estado="enfermedad.activo ? 'Activa' : 'Inactiva'" />
    </template>

    <p v-if="cargando" class="edd__texto">Cargando el detalle…</p>

    <template v-else-if="enfermedad">
      <figure v-if="referencia" class="edd__ref">
        <img :src="referencia.foto" :alt="`Foto de referencia de ${enfermedad.nombre_comun}`" />
        <figcaption>{{ ATRIBUCION_REFERENCIAS }}</figcaption>
      </figure>

      <DetailBlock
        titulo="Datos"
        :datos="[
          { etiqueta: 'Tipo', valor: enfermedad.tipo },
          { etiqueta: 'Riesgo base', valor: enfermedad.nivel_riesgo_base === 'Critico' ? 'Crítico' : enfermedad.nivel_riesgo_base },
          { etiqueta: 'Diagnósticos', valor: numero(enfermedad.diagnosticos_count ?? 0, { decimales: 0 }) },
          { etiqueta: 'Código', valor: enfermedad.codigo_enfermedad },
        ]"
      />

      <section class="edd__seccion">
        <h3>Síntomas</h3>
        <p>{{ enfermedad.sintomas || 'Sin síntomas registrados.' }}</p>
        <template v-if="enfermedad.descripcion">
          <h3>Descripción</h3>
          <p>{{ enfermedad.descripcion }}</p>
        </template>
      </section>

      <section class="edd__seccion edd__seccion--control">
        <h3>Medidas de control</h3>
        <p>{{ enfermedad.medidas_control || 'Sin medidas de control registradas.' }}</p>
      </section>

      <section class="edd__seccion">
        <h3>Productos recomendados</h3>
        <ul v-if="productos.length" class="edd__lista">
          <li v-for="p in productos" :key="p.id">
            <div>
              <strong>{{ p.nombre_producto }}</strong>
              <small>{{ [p.pivot?.tipo_recomendacion, p.pivot?.prioridad ? `prioridad ${p.pivot.prioridad.toLowerCase()}` : '', p.pivot?.dosis_recomendada].filter(Boolean).join(' · ') }}</small>
              <small v-if="p.almacenes">{{ p.almacenes }}</small>
            </div>
            <StatusBadge :tono="p.stock > 0 ? 'verde' : 'rojo'" :texto="p.stock > 0 ? `${numero(p.stock)} ${p.unidad_medida || ''}`.trim() : 'Sin stock'" />
          </li>
        </ul>
        <p v-else>Sin productos recomendados.</p>
      </section>
    </template>

    <template #acciones>
      <BaseButton variante="secundario" @click="$emit('update:modelValue', false)">Cerrar</BaseButton>
      <template v-if="puedeGestionar && enfermedad">
        <BaseButton variante="secundario" icono="ti-package" @click="$emit('productos', enfermedad)">Productos</BaseButton>
        <BaseButton variante="secundario" :icono="enfermedad.activo ? 'ti-circle-off' : 'ti-circle-check'" @click="$emit('cambiar-estado', enfermedad)">{{ enfermedad.activo ? 'Desactivar' : 'Activar' }}</BaseButton>
        <BaseButton icono="ti-pencil" @click="$emit('editar', enfermedad)">Editar</BaseButton>
      </template>
    </template>
  </DetailDrawer>
</template>

<script setup>
import { computed } from 'vue';
import DetailDrawer from '@/components/ui/DetailDrawer.vue';
import DetailBlock from '@/components/ui/DetailBlock.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import { ATRIBUCION_REFERENCIAS, referenciaDe } from '@/config/referenciasEnfermedades';
import { numero } from '@/utils/formato';

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  enfermedad: { type: Object, default: null },
  cargando: { type: Boolean, default: false },
  puedeGestionar: { type: Boolean, default: false },
});

defineEmits(['update:modelValue', 'editar', 'cambiar-estado', 'productos']);

const referencia = computed(() => referenciaDe(props.enfermedad?.codigo_enfermedad));

const productos = computed(() =>
  (props.enfermedad?.productos_recomendados || []).map((p) => {
    const inv = p.inventarios || [];

    return {
      ...p,
      stock: inv.reduce((s, i) => s + Number(i.stock_actual || 0), 0),
      almacenes: inv.filter((i) => Number(i.stock_actual) > 0 && i.almacen).map((i) => `${i.almacen.nombre_almacen}: ${numero(i.stock_actual)}`).join(' · '),
    };
  })
);
</script>

<style scoped>
.edd__texto {
  margin: 0;
  color: var(--t-4a6070);
}

.edd__ref {
  margin: 0;
  border-radius: 16px;
  overflow: hidden;
  background: var(--f-0f172a);
}

.edd__ref img {
  display: block;
  width: 100%;
  height: 220px;
  object-fit: cover;
}

.edd__ref figcaption {
  padding: 6px 12px;
  background: var(--f-fff);
  font-size: 11px;
  color: var(--t-4a6070);
}

.edd__seccion {
  display: grid;
  gap: 8px;
  padding: 16px;
  background: var(--f-f8fafc);
  border-radius: 16px;
}

.edd__seccion--control {
  background: var(--f-edfaf4);
}

.edd__seccion h3 {
  margin: 0;
  font-size: 12px;
  font-weight: 800;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  color: var(--t-4a6070);
}

.edd__seccion p {
  margin: 0;
  font-size: 14px;
  line-height: 1.5;
  white-space: pre-line;
}

.edd__lista {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.edd__lista li {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 10px 12px;
  background: var(--f-fff);
  border-radius: 12px;
}

.edd__lista li > div {
  display: grid;
  gap: 2px;
}

.edd__lista small {
  font-size: 12px;
  color: var(--t-4a6070);
}
</style>
