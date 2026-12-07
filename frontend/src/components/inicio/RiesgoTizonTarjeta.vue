<template>
  <section class="rt" aria-labelledby="rt-titulo">
    <header class="rt__cabeza">
      <h2 id="rt-titulo">Riesgo de tizón tardío</h2>
      <span class="rt__ref" title="Umbrales del criterio de Hutton pendientes de calibrar con PROINPA para el altiplano">Referencial</span>
    </header>

    <div v-if="cargando && !resumen" class="rt__esqueleto" aria-hidden="true"></div>

    <p v-else-if="!resumen?.disponible" class="rt__nodisp">
      <i class="ti ti-cloud-off" aria-hidden="true"></i>
      {{ resumen?.motivo || 'El pronóstico no está disponible en este momento.' }}
    </p>

    <template v-else>
      <div class="rt__resumen">
        <strong>{{ resumenRiesgo(dias) }}</strong>
        <span v-if="hayRiesgo" class="rt__prevenir">Prevenir</span>
      </div>

      <BaseSelect
        v-model="comunidad"
        class="rt__selector"
        variante="filtro"
        aria-label="Comunidad"
        vacio="Todas las comunidades (peor caso por día)"
        :opciones="resumen.comunidades.map((c) => ({ valor: c.id, etiqueta: c.nombre, detalle: [c.municipio, `${c.cultivos_activos} cultivos activos`].filter(Boolean).join(' · ') }))"
      />

      <ol class="rt__dias" aria-label="Riesgo por día">
        <li v-for="d in dias" :key="d.fecha" :title="tituloDia(d)">
          <span class="rt__dia">{{ diaCorto(d.dia) }}</span>
          <span class="rt__barra" :style="{ background: COLOR_RIESGO[d.nivel] || 'rgba(255,255,255,0.08)' }" :aria-label="`${d.dia}: riesgo ${d.nivel ? d.nivel.toLowerCase() : 'sin datos'}`" role="img"></span>
          <span class="rt__horas">{{ d.horas_humedad ?? d.horas_humedad_max ?? '—' }} h</span>
        </li>
      </ol>
      <p class="rt__leyenda">Horas con humedad ≥ {{ u.humedad }} % · <i class="rt__punto" :style="{ background: COLOR_RIESGO.Medio }"></i>medio <i class="rt__punto" :style="{ background: COLOR_RIESGO.Alto }"></i>alto</p>

      <p class="rt__texto">{{ recomendacion(dias, comunidadesConsideradas) }}</p>

      <footer class="rt__pie">
        <RouterLink :to="{ path: '/dashboard/parcelas', query: { capa: 'riesgo' } }" class="rt__enlace">Ver parcelas expuestas →</RouterLink>
        <small>Hutton: mínima ≥ {{ u.temperatura_minima }} °C y ≥ {{ u.horas_humedad }} h húmedas, 2 días seguidos</small>
      </footer>
    </template>
  </section>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import { useRiesgoTizon } from '@/composables/useRiesgoTizon';
import { COLOR_RIESGO, diaCorto, recomendacion, resumenRiesgo } from '@/utils/riesgoTizon';

// Tarjeta oscura del Inicio (B6). Datos de GET /clima/riesgo-tizon/resumen.
const { resumen, cargando, cargar } = useRiesgoTizon();
const comunidad = ref(null);

onMounted(cargar);

const u = computed(() => resumen.value?.umbrales || {});
const elegida = computed(() => resumen.value?.comunidades?.find((c) => c.id === comunidad.value) || null);
const dias = computed(() => (elegida.value ? elegida.value.dias : resumen.value?.dias || []));
const comunidadesConsideradas = computed(() => (elegida.value ? [elegida.value] : resumen.value?.comunidades || []));
const hayRiesgo = computed(() => dias.value.some((d) => d.nivel === 'Alto' || d.nivel === 'Medio'));

function tituloDia(d) {
  const tmin = d.temperatura_minima ?? d.temperatura_minima_max;
  const partes = [`${d.dia}: riesgo ${d.nivel ? d.nivel.toLowerCase() : 'sin datos'}`];

  if (tmin !== null && tmin !== undefined) partes.push(`mínima ${String(tmin).replace('.', ',')} °C`);
  if (!elegida.value && d.nivel !== 'Bajo') partes.push(`${d.comunidades_alto} comunidades en alto, ${d.comunidades_medio} en medio`);

  return partes.join(' · ');
}
</script>

<style scoped>
.rt {
  display: grid;
  gap: 12px;
  padding: 18px;
  background: #0d3d2b;
  color: #fff;
  border-radius: 20px;
}

.rt__cabeza {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.rt__cabeza h2 {
  margin: 0;
  font-size: 12px;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: #a8e6c6;
}

.rt__ref {
  padding: 2px 8px;
  border: 1px solid rgba(255, 255, 255, 0.35);
  border-radius: 999px;
  font-size: 11px;
  font-weight: 700;
}

.rt__resumen {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.rt__resumen strong {
  font-size: 20px;
  font-weight: 800;
  line-height: 1.2;
}

.rt__prevenir {
  flex: none;
  padding: 4px 12px;
  border-radius: 999px;
  background: #f07a2a;
  color: #111827;
  font-size: 12px;
  font-weight: 800;
}

.rt__dias {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.rt__dias li {
  display: grid;
  justify-items: center;
  gap: 4px;
}

.rt__dia {
  font-size: 12px;
  font-weight: 700;
}

.rt__barra {
  width: 100%;
  height: 40px;
  border-radius: 8px;
}

.rt__horas {
  font-size: 11px;
  color: #cbd5e1;
  font-variant-numeric: tabular-nums;
}

.rt__leyenda,
.rt__pie small {
  margin: 0;
  font-size: 11px;
  color: #cbd5e1;
}

.rt__punto {
  display: inline-block;
  width: 8px;
  height: 8px;
  margin: 0 3px 0 6px;
  border-radius: 2px;
}

.rt__texto {
  margin: 0;
  font-size: 13px;
  line-height: 1.45;
  color: #e2f5ec;
}

.rt__pie {
  display: grid;
  gap: 4px;
}

.rt__enlace {
  color: #a8e6c6;
  font-size: 13px;
  font-weight: 800;
  text-decoration: none;
}

.rt__nodisp {
  display: flex;
  gap: 8px;
  margin: 0;
  font-size: 13px;
  color: #e2f5ec;
}

.rt__esqueleto {
  height: 160px;
  border-radius: 14px;
  background: rgba(255, 255, 255, 0.08);
}
</style>
