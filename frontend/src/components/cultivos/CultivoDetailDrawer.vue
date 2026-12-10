<template>
  <DetailDrawer
    :model-value="modelValue"
    :titulo="cultivo?.variedad_papa || 'Cultivo'"
    :codigo="cultivo?.parcela?.codigo_parcela || ''"
    :subtitulo="subtitulo"
    @update:model-value="(v) => $emit('update:modelValue', v)"
  >
    <template #estado>
      <StatusBadge v-if="cultivo" :estado="cultivo.estado" />
    </template>

    <template v-if="cultivo">
      <section class="cd-seccion">
        <h3>Ciclo del cultivo</h3>
        <CultivoCiclo :cultivo="cultivo" :etapas="etapas" />
        <ol v-if="cultivo.estado === 'Activo' && etapas.length" class="cd-etapas" aria-label="Etapas fenológicas">
          <li
            v-for="e in etapas"
            :key="e.id"
            :title="`${e.nombre} (${e.dias_desde_siembra_min}–${e.dias_desde_siembra_max} días)`"
            :class="{ 'is-actual': e.id === etapa?.id, 'is-pasada': etapa && Number(e.orden) < Number(etapa.orden) }"
            :aria-current="e.id === etapa?.id ? 'step' : undefined"
          >
            <span></span><b class="cd-sr">{{ e.nombre }}</b>
          </li>
        </ol>
        <p v-if="cultivo.estado === 'Activo' && etapa" class="cd-texto">
          Etapa {{ posicionEtapa }} de {{ etapas.length }}: <strong>{{ etapa.nombre }}</strong>
        </p>
      </section>

      <DetailBlock
        titulo="Parcela"
        :datos="[
          { etiqueta: 'Parcela', valor: cultivo.parcela?.nombre_visible || cultivo.parcela?.codigo_parcela },
          { etiqueta: 'Superficie', valor: cultivo.parcela?.superficie_ha ? hectareas(cultivo.parcela.superficie_ha) : '' },
          { etiqueta: 'Productor', valor: cultivo.parcela?.productor?.nombre_completo },
          { etiqueta: 'Comunidad', valor: cultivo.parcela?.productor?.comunidad?.nombre_comunidad },
        ]"
      />

      <DetailBlock
        titulo="Siembra"
        :datos="[
          { etiqueta: 'Fecha de siembra', valor: fecha(cultivo.fecha_siembra) },
          { etiqueta: 'Cosecha estimada', valor: cultivo.fecha_estimada_cosecha ? fecha(cultivo.fecha_estimada_cosecha) : 'Sin estimar' },
          { etiqueta: 'Semilla', valor: cultivo.cantidad_semilla_kg ? `${numero(cultivo.cantidad_semilla_kg)} kg` : 'Sin registrar' },
          { etiqueta: 'Procedencia', valor: cultivo.procedencia_semilla || 'Sin registrar' },
        ]"
      />

      <section class="cd-seccion">
        <h3>Cosechas<span v-if="Number(cultivo.cosechas_count) > 0"> · {{ toneladas(cultivo.produccion_toneladas) }} en total</span></h3>
        <p v-if="cargando" class="cd-texto">Cargando…</p>
        <ul v-else-if="cosechas.length" class="cd-lista">
          <li v-for="c in cosechas" :key="c.id">
            <span>
              <strong>{{ toneladas(c.cantidad_toneladas) }}</strong>
              <small>{{ fecha(c.fecha_cosecha) }}<template v-if="c.rendimiento_t_ha"> · {{ numero(c.rendimiento_t_ha) }} t/ha</template></small>
            </span>
            <span class="cd-lista__der">{{ [c.calidad, c.destino].filter(Boolean).join(' · ') }}</span>
          </li>
        </ul>
        <p v-else class="cd-texto">Todavía no tiene cosechas registradas.</p>
      </section>

      <section class="cd-seccion">
        <h3>Últimas visitas</h3>
        <p v-if="cargando" class="cd-texto">Cargando…</p>
        <ul v-else-if="visitas.length" class="cd-lista">
          <li v-for="v in visitas" :key="v.id">
            <span>
              <strong>{{ fecha(v.fecha_visita) }}</strong>
              <small>{{ v.tipo_inspeccion || 'Visita' }}</small>
            </span>
            <StatusBadge :estado="v.estado" />
          </li>
        </ul>
        <p v-else class="cd-texto">Todavía no tiene visitas registradas.</p>
      </section>

      <DetailBlock v-if="cultivo.observaciones" titulo="Observaciones" :datos="[{ etiqueta: 'Notas', valor: cultivo.observaciones, completo: true }]" />
    </template>

    <template #acciones>
      <BaseButton variante="secundario" @click="$emit('update:modelValue', false)">Cerrar</BaseButton>
      <BaseButton v-if="puedeGestionar" variante="secundario" icono="ti-refresh" @click="$emit('cambiar-estado', cultivo)">Cambiar estado</BaseButton>
      <BaseButton v-if="puedeCosechar && cultivo?.estado === 'Activo'" variante="secundario" icono="ti-basket" @click="$emit('registrar-cosecha', cultivo)">Registrar cosecha</BaseButton>
      <BaseButton v-if="puedeGestionar" icono="ti-pencil" @click="$emit('editar', cultivo)">Editar</BaseButton>
    </template>
  </DetailDrawer>
</template>

<script setup>
import { computed } from 'vue';
import DetailDrawer from '@/components/ui/DetailDrawer.vue';
import DetailBlock from '@/components/ui/DetailBlock.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import CultivoCiclo from '@/components/cultivos/CultivoCiclo.vue';
import { etapaDe } from '@/utils/cultivo';
import { fecha, hectareas, numero, toneladas } from '@/utils/formato';
import { nombreCortoProductor } from '@/utils/opcionesSelect';

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  cultivo: { type: Object, default: null },
  etapas: { type: Array, default: () => [] },
  cargando: { type: Boolean, default: false },
  puedeGestionar: { type: Boolean, default: false },
  puedeCosechar: { type: Boolean, default: false },
});

defineEmits(['update:modelValue', 'editar', 'cambiar-estado', 'registrar-cosecha']);

const etapa = computed(() => {
  const e = etapaDe(props.cultivo);

  // La etapa del detalle no trae `orden`: se toma del catálogo.
  return e ? props.etapas.find((x) => x.id === e.id) || e : null;
});

const posicionEtapa = computed(() => props.etapas.findIndex((e) => e.id === etapa.value?.id) + 1);

const subtitulo = computed(() => {
  const c = props.cultivo;

  if (!c) return '';

  return [c.parcela?.nombre_visible || c.parcela?.codigo_parcela, nombreCortoProductor(c.parcela?.productor), c.parcela?.productor?.comunidad?.nombre_comunidad]
    .filter(Boolean)
    .join(' · ');
});

const cosechas = computed(() => props.cultivo?.cosechas || []);
const visitas = computed(() => props.cultivo?.inspecciones || []);
</script>

<style scoped>
.cd-seccion {
  display: grid;
  gap: 10px;
  padding: 16px;
  background: var(--f-f8fafc);
  border-radius: 16px;
}

.cd-seccion h3 {
  margin: 0;
  font-size: 12px;
  font-weight: 800;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  color: var(--t-4a6070);
}

.cd-seccion h3 span {
  text-transform: none;
  letter-spacing: 0;
}

.cd-texto {
  margin: 0;
  font-size: 13px;
  color: var(--t-4a6070);
}

.cd-etapas {
  display: flex;
  gap: 3px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.cd-etapas li {
  flex: 1;
  min-width: 0;
}

.cd-etapas li span {
  display: block;
  height: 6px;
  border-radius: 999px;
  background: var(--f-dce6ed);
}

.cd-etapas li.is-pasada span {
  background: var(--f-a8e6c6);
}

.cd-etapas li.is-actual span {
  background: var(--f-1a5c3e);
}

.cd-sr {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
}

.cd-lista {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.cd-lista li {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 10px 12px;
  background: var(--f-fff);
  border-radius: 12px;
}

.cd-lista li > span:first-child {
  display: grid;
  gap: 2px;
}

.cd-lista small,
.cd-lista__der {
  font-size: 12px;
  color: var(--t-4a6070);
}
</style>
