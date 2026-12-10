<template>
  <DetailDrawer
    :model-value="modelValue"
    :titulo="diagnostico?.enfermedad?.nombre_comun || 'Diagnóstico'"
    :codigo="diagnostico ? `#${diagnostico.id}` : ''"
    :subtitulo="diagnostico ? tituloDiagnostico(diagnostico) : ''"
    :ancho="640"
    @update:model-value="(v) => $emit('update:modelValue', v)"
  >
    <template #estado>
      <StatusBadge v-if="diagnostico" :estado="diagnostico.estado_validacion" />
      <StatusBadge v-if="diagnostico && tieneDuda(diagnostico)" tono="ambar" texto="Con duda" />
    </template>

    <p v-if="cargando" class="ddd__texto">Cargando el detalle…</p>

    <template v-else-if="diagnostico">
      <figure class="ddd__foto">
        <img v-if="diagnostico.ruta_fotografia && !falloFoto" :src="urlArchivo(vista === 'mapa' ? diagnostico.ruta_mapa_calor : diagnostico.ruta_fotografia)" alt="Foto del diagnóstico" @error="falloFoto = true" />
        <div v-else class="ddd__sin-foto"><i class="ti ti-photo-off" aria-hidden="true"></i>Sin foto disponible</div>
        <figcaption>
          <span>{{ subtituloDiagnostico(diagnostico) }}</span>
          <button v-if="diagnostico.ruta_mapa_calor" type="button" class="ddd__enlace" @click="vista = vista === 'mapa' ? 'original' : 'mapa'">
            {{ vista === 'mapa' ? 'Ver foto original' : 'Ver mapa de calor' }}
          </button>
        </figcaption>
      </figure>

      <DiagnosticoSugerencia :diagnostico="diagnostico" />

      <DetailBlock
        titulo="Validación"
        :datos="[
          { etiqueta: 'Estado', valor: diagnostico.estado_validacion },
          { etiqueta: 'Validado por', valor: nombreTecnico(diagnostico.validado_por) || (diagnostico.estado_validacion === 'Pendiente' ? 'Todavía nadie' : '') },
          { etiqueta: 'Fecha', valor: diagnostico.fecha_validacion ? momentoLocal(diagnostico.fecha_validacion) : '' },
          { etiqueta: 'Severidad', valor: textoSeveridad(diagnostico.nivel_severidad) },
          { etiqueta: 'Plantas afectadas', valor: diagnostico.inspeccion?.pct_plantas_afectadas !== null && diagnostico.inspeccion?.pct_plantas_afectadas !== undefined ? porcentaje(diagnostico.inspeccion.pct_plantas_afectadas, 1) : '' },
          { etiqueta: diagnostico.estado_validacion === 'Rechazado' ? 'Motivo del rechazo' : 'Observaciones', valor: diagnostico.observaciones_validacion, completo: true },
        ]"
      />

      <section v-if="alertas.length" class="ddd__seccion">
        <h3>Alerta generada</h3>
        <RouterLink v-for="a in alertas" :key="a.id" :to="{ path: '/dashboard/alertas', query: { buscar: a.titulo } }" class="ddd__fila" @click="$emit('update:modelValue', false)">
          <span><strong>{{ a.titulo }}</strong><small>Prioridad {{ a.puntaje_prioridad ?? '—' }} · emitida {{ fecha(a.fecha_emision) }}</small></span>
          <StatusBadge :estado="a.estado" />
        </RouterLink>
      </section>

      <section v-if="productos.length" class="ddd__seccion">
        <h3>Productos recomendados para {{ diagnostico.enfermedad?.nombre_comun }}</h3>
        <ul class="ddd__lista">
          <li v-for="p in productos" :key="p.id">
            <span>{{ p.nombre }}</span>
            <StatusBadge :tono="p.stock > 0 ? 'verde' : 'rojo'" :texto="p.stock > 0 ? `${numero(p.stock)} ${p.unidad || ''}`.trim() : 'Sin stock'" />
          </li>
        </ul>
      </section>
    </template>

    <template #acciones>
      <BaseButton variante="secundario" @click="$emit('update:modelValue', false)">Cerrar</BaseButton>
      <BaseButton v-if="puedeValidar && diagnostico?.estado_validacion === 'Pendiente'" icono="ti-checks" @click="$emit('validar', diagnostico)">Validar</BaseButton>
    </template>
  </DetailDrawer>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import DetailDrawer from '@/components/ui/DetailDrawer.vue';
import DetailBlock from '@/components/ui/DetailBlock.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import DiagnosticoSugerencia from '@/components/diagnosticos/DiagnosticoSugerencia.vue';
import { urlArchivo } from '@/services/api';
import { fecha, numero, porcentaje } from '@/utils/formato';
import { nombreTecnico, textoSeveridad, tieneDuda } from '@/utils/diagnostico';
import { momentoLocal, subtituloDiagnostico, tituloDiagnostico } from '@/utils/diagnosticoTextos';

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  diagnostico: { type: Object, default: null },
  cargando: { type: Boolean, default: false },
  puedeValidar: { type: Boolean, default: false },
});

defineEmits(['update:modelValue', 'validar']);

const vista = ref('original');
const falloFoto = ref(false);

watch(
  () => props.diagnostico?.id,
  () => {
    vista.value = 'original';
    falloFoto.value = false;
  }
);

const alertas = computed(() => props.diagnostico?.alertas || []);
const productos = computed(() =>
  (props.diagnostico?.enfermedad?.productos_recomendados || []).map((p) => ({
    id: p.id,
    nombre: p.nombre_producto,
    unidad: p.unidad_medida,
    stock: (p.inventarios || []).reduce((s, i) => s + Number(i.stock_actual || 0), 0),
  }))
);
</script>

<style scoped>
.ddd__texto {
  margin: 0;
  color: var(--t-4a6070);
}

.ddd__foto {
  margin: 0;
  background: var(--f-0f172a);
  border-radius: 16px;
  overflow: hidden;
}

.ddd__foto img {
  display: block;
  width: 100%;
  height: 300px;
  object-fit: contain;
}

.ddd__sin-foto {
  display: grid;
  place-items: center;
  gap: 6px;
  height: 160px;
  color: var(--t-cbd5e1);
}

.ddd__foto figcaption {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 6px 12px;
  padding: 10px 14px;
  background: var(--f-fff);
  font-size: 12px;
  color: var(--t-4a6070);
}

.ddd__enlace {
  padding: 0;
  border: 0;
  background: none;
  color: var(--t-1a5c3e);
  font-family: inherit;
  font-size: 12px;
  font-weight: 700;
  text-decoration: underline;
  cursor: pointer;
}

.ddd__seccion {
  display: grid;
  gap: 10px;
  padding: 16px;
  background: var(--f-f8fafc);
  border-radius: 16px;
}

.ddd__seccion h3 {
  margin: 0;
  font-size: 12px;
  font-weight: 800;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  color: var(--t-4a6070);
}

.ddd__fila {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 10px 12px;
  background: var(--f-fff);
  border-radius: 12px;
  color: inherit;
  text-decoration: none;
}

.ddd__fila span:first-child {
  display: grid;
  gap: 2px;
}

.ddd__fila small {
  font-size: 12px;
  color: var(--t-4a6070);
}

.ddd__lista {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ddd__lista li {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 8px 12px;
  background: var(--f-fff);
  border-radius: 12px;
  font-size: 14px;
}
</style>
