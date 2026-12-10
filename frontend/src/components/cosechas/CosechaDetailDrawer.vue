<template>
  <DetailDrawer
    :model-value="modelValue"
    :titulo="cosecha ? `${toneladas(cosecha.cantidad_toneladas)} de ${cosecha.cultivo?.variedad_papa || 'papa'}` : 'Cosecha'"
    :codigo="cosecha?.parcela?.codigo_parcela || ''"
    :subtitulo="subtitulo"
    @update:model-value="(v) => $emit('update:modelValue', v)"
  >
    <template #estado>
      <StatusBadge v-if="cosecha" :tono="tonoCalidad(cosecha.calidad)" :texto="cosecha.calidad || 'Sin calidad'" />
      <StatusBadge v-if="cosecha?.deleted_at" tono="gris" texto="En papelera" />
    </template>

    <template v-if="cosecha">
      <div class="kd-cifras">
        <div><span>Cantidad</span><strong>{{ toneladas(cosecha.cantidad_toneladas) }}</strong><small>{{ numero(Number(cosecha.cantidad_toneladas) * 10, { decimales: 1 }) }} quintales</small></div>
        <div><span>Rendimiento</span><strong>{{ cosecha.rendimiento_t_ha ? `${numero(cosecha.rendimiento_t_ha)} t/ha` : '—' }}</strong><small>{{ cosecha.parcela?.superficie_ha ? `en ${hectareas(cosecha.parcela.superficie_ha)}` : 'sin superficie' }}</small></div>
        <div><span>Ingreso estimado</span><strong>{{ cosecha.ingreso_estimado_bs ? bolivianos(cosecha.ingreso_estimado_bs) : '—' }}</strong><small>{{ cosecha.precio_unitario_bs ? `a ${bolivianos(cosecha.precio_unitario_bs)} por qq` : 'sin precio' }}</small></div>
      </div>

      <DetailBlock
        titulo="Cosecha"
        :datos="[
          { etiqueta: 'Fecha', valor: fecha(cosecha.fecha_cosecha) },
          { etiqueta: 'Campaña', valor: etiquetaCampana(cosecha.fecha_cosecha) },
          { etiqueta: 'Calidad', valor: cosecha.calidad },
          { etiqueta: 'Destino', valor: cosecha.destino },
          { etiqueta: 'Registrada por', valor: [cosecha.usuario?.name, cosecha.usuario?.paterno].filter(Boolean).join(' ') },
          { etiqueta: cosecha.deleted_at ? 'Enviada a la papelera' : 'Registrada el', valor: fecha(cosecha.deleted_at || cosecha.created_at) },
        ]"
      />

      <DetailBlock
        titulo="Cultivo y parcela"
        :datos="[
          { etiqueta: 'Variedad', valor: cosecha.cultivo?.variedad_papa || 'Sin cultivo asociado' },
          { etiqueta: 'Siembra', valor: cosecha.cultivo?.fecha_siembra ? `${fecha(cosecha.cultivo.fecha_siembra)}${diasCiclo ? ` (${diasCiclo} días hasta la cosecha)` : ''}` : '' },
          { etiqueta: 'Parcela', valor: cosecha.parcela?.nombre_visible || cosecha.parcela?.codigo_parcela },
          { etiqueta: 'Productor', valor: cosecha.parcela?.productor?.nombre_completo },
          { etiqueta: 'Comunidad', valor: cosecha.parcela?.productor?.comunidad?.nombre_comunidad, completo: true },
        ]"
      />

      <DetailBlock v-if="cosecha.observaciones" titulo="Observaciones" :datos="[{ etiqueta: 'Notas', valor: cosecha.observaciones, completo: true }]" />
    </template>

    <template #acciones>
      <BaseButton variante="secundario" @click="$emit('update:modelValue', false)">Cerrar</BaseButton>
      <template v-if="cosecha?.deleted_at">
        <BaseButton icono="ti-restore" @click="$emit('restaurar', cosecha)">Restaurar</BaseButton>
      </template>
      <template v-else>
        <BaseButton variante="secundario" icono="ti-trash" @click="$emit('eliminar', cosecha)">Enviar a la papelera</BaseButton>
        <BaseButton icono="ti-pencil" @click="$emit('editar', cosecha)">Editar</BaseButton>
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
import { bolivianos, fecha, hectareas, numero, toneladas } from '@/utils/formato';
import { diasEntre } from '@/utils/fechas';
import { etiquetaCampana } from '@/utils/campana';
import { nombreCortoProductor } from '@/utils/opcionesSelect';
import { tonoCalidad } from '@/utils/cosecha';

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  cosecha: { type: Object, default: null },
});

defineEmits(['update:modelValue', 'editar', 'eliminar', 'restaurar']);

const subtitulo = computed(() => {
  const k = props.cosecha;

  if (!k) return '';

  return [fecha(k.fecha_cosecha), k.parcela?.nombre_visible || k.parcela?.codigo_parcela, nombreCortoProductor(k.parcela?.productor)].filter(Boolean).join(' · ');
});

const diasCiclo = computed(() => {
  const d = diasEntre(props.cosecha?.cultivo?.fecha_siembra, props.cosecha?.fecha_cosecha);

  return d !== null && d >= 0 ? d : null;
});
</script>

<style scoped>
.kd-cifras {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px;
}

.kd-cifras > div {
  display: grid;
  gap: 2px;
  padding: 14px;
  border-radius: 16px;
  background: var(--f-edfaf4);
}

.kd-cifras span,
.kd-cifras small {
  font-size: 12px;
  color: var(--t-4a6070);
}

.kd-cifras strong {
  font-size: 18px;
  font-weight: 800;
  color: var(--t-0d3d2b);
}

@media (max-width: 480px) {
  .kd-cifras {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
