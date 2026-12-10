<template>
  <section class="dpv" aria-labelledby="dpv-titulo">
    <header class="dpv__cabeza">
      <h2 id="dpv-titulo">Diagnósticos por validar <span v-if="total">{{ total }}</span></h2>
      <RouterLink v-if="puedeValidar && total" :to="{ name: 'validacion-diagnosticos' }" class="dpv__enlace">Validar en serie →</RouterLink>
    </header>

    <div v-if="cargando" class="dpv__rejilla" aria-hidden="true"><div v-for="n in 4" :key="n" class="dpv__esqueleto"></div></div>
    <EmptyState v-else-if="!diagnosticos.length" icono="ti-checks" titulo="Todo validado" texto="No hay diagnósticos esperando la revisión del agrónomo." />
    <div v-else class="dpv__rejilla">
      <component
        :is="puedeValidar ? 'RouterLink' : 'article'"
        v-for="d in diagnosticos"
        :key="d.id"
        :to="puedeValidar ? { name: 'validacion-diagnosticos', params: { id: d.id } } : undefined"
        class="dpv__tarjeta"
        :class="{ 'con-duda': duda(d) }"
      >
        <span class="dpv__foto">
          <img v-if="d.ruta_fotografia && !rotas.has(d.id)" :src="urlArchivo(d.ruta_fotografia)" alt="" loading="lazy" @error="rotas.add(d.id)" />
          <i v-else class="ti ti-photo-off" aria-hidden="true"></i>
        </span>
        <span class="dpv__cuerpo">
          <strong :style="{ color: colorEnfermedad(d.enfermedad) }">{{ d.enfermedad?.nombre_comun || 'Sin resultado' }} · {{ porcentaje(d.porcentaje_confianza, 0) }}</strong>
          <small>{{ d.inspeccion?.parcela?.nombre_visible || d.inspeccion?.parcela?.codigo_parcela || 'Parcela' }} · {{ tiempoTranscurrido(d.created_at) }}</small>
          <small v-if="duda(d)" class="dpv__duda">Duda: {{ textoDuda(d) }}</small>
        </span>
      </component>
    </div>
  </section>
</template>

<script setup>
import { reactive } from 'vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import { urlArchivo } from '@/services/api';
import { porcentaje, tiempoTranscurrido } from '@/utils/formato';
import { DUDA_MARGEN, colorEnfermedad, margenDe, top3De } from '@/utils/diagnostico';

defineProps({
  diagnosticos: { type: Array, default: () => [] },
  total: { type: Number, default: 0 },
  cargando: { type: Boolean, default: false },
  puedeValidar: { type: Boolean, default: false },
});

const rotas = reactive(new Set());

// Borde punteado naranja cuando la 1.ª y la 2.ª clase están a menos de 15 puntos.
const duda = (d) => {
  const m = margenDe(d);

  return m !== null && m < DUDA_MARGEN;
};

const corto = (n) => String(n).replace(/^Tizón /i, '').toLowerCase();

function textoDuda(d) {
  const [a, b] = top3De(d);

  return a && b ? `${corto(a.nombre)} ${porcentaje(a.confianza, 0)} · ${corto(b.nombre)} ${porcentaje(b.confianza, 0)}` : '';
}
</script>

<style scoped>
.dpv {
  display: grid;
  gap: 14px;
}

.dpv__cabeza {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 10px;
}

.dpv__cabeza h2 {
  margin: 0;
  font-size: 17px;
  font-weight: 700;
}

.dpv__cabeza h2 span {
  margin-left: 6px;
  padding: 2px 10px;
  border-radius: 999px;
  background: var(--f-fff3e8);
  color: var(--t-9a3412);
  font-size: 13px;
}

.dpv__enlace {
  white-space: nowrap;
  color: var(--t-1a5c3e);
  font-size: 14px;
  font-weight: 700;
  text-decoration: none;
}

.dpv__rejilla {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 14px;
}

.dpv__esqueleto {
  height: 190px;
  border-radius: 18px;
  background: var(--f-eef2f6);
}

.dpv__tarjeta {
  display: grid;
  grid-template-rows: 110px auto;
  align-content: start;
  overflow: hidden;
  background: var(--f-fff);
  border: 2px solid transparent;
  border-radius: 18px;
  color: inherit;
  text-decoration: none;
  box-shadow: var(--s-5);
}

a.dpv__tarjeta:hover {
  border-color: var(--b-a8e6c6);
}

.dpv__tarjeta.con-duda {
  border: 2px dashed var(--b-f07a2a);
}

.dpv__foto {
  display: grid;
  place-items: center;
  height: 110px;
  overflow: hidden;
  background: var(--f-eef2f6);
  color: var(--t-8ba3b5);
  font-size: 24px;
}

.dpv__foto img {
  display: block;
  width: 100%;
  height: 110px;
  object-fit: cover;
}

.dpv__cuerpo {
  display: grid;
  gap: 3px;
  padding: 10px 12px 12px;
}

.dpv__cuerpo strong {
  font-size: 14px;
}

.dpv__cuerpo small {
  font-size: 12px;
  color: var(--t-4a6070);
}

.dpv__duda {
  color: var(--t-9a3412) !important;
  font-weight: 700;
}

@media (max-width: 1023px) {
  .dpv__rejilla {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
</style>
