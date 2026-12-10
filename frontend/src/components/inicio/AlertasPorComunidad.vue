<template>
  <section class="apc" aria-labelledby="apc-titulo">
    <header class="apc__cabeza">
      <h2 id="apc-titulo">Alertas por comunidad</h2>
      <RouterLink to="/dashboard/alertas" class="apc__enlace">Ver alertas →</RouterLink>
    </header>

    <div v-if="cargando" class="apc__esqueleto" aria-hidden="true"></div>
    <EmptyState v-else-if="!filas.length" icono="ti-bell-off" titulo="Sin alertas activas" texto="Ninguna comunidad tiene alertas activas." />
    <ul v-else class="apc__lista">
      <li v-for="f in visibles" :key="f.nombre">
        <span class="apc__nombre" :title="f.nombre">{{ f.nombre }}</span>
        <span class="apc__pista" aria-hidden="true"><i :style="{ width: `${(f.total / filas[0].total) * 100}%` }"></i></span>
        <strong>{{ f.total }}</strong>
      </li>
    </ul>
    <p v-if="filas.length > visibles.length" class="apc__nota">Y {{ filas.length - visibles.length }} {{ filas.length - visibles.length === 1 ? 'comunidad más' : 'comunidades más' }}.</p>
  </section>
</template>

<script setup>
import { computed } from 'vue';
import EmptyState from '@/components/ui/EmptyState.vue';

// Barras horizontales: solo alertas en estado «Activa», agrupadas por la comunidad de la parcela.
const props = defineProps({
  alertas: { type: Array, default: () => [] },
  cargando: { type: Boolean, default: false },
});

const filas = computed(() => {
  const total = new Map();

  for (const a of props.alertas) {
    if (a.estado !== 'Activa') continue;

    const nombre = a.diagnostico?.inspeccion?.parcela?.productor?.comunidad?.nombre_comunidad || 'Sin comunidad';

    total.set(nombre, (total.get(nombre) || 0) + 1);
  }

  return [...total].map(([nombre, n]) => ({ nombre, total: n })).sort((a, b) => b.total - a.total || a.nombre.localeCompare(b.nombre, 'es'));
});

const visibles = computed(() => filas.value.slice(0, 8));
</script>

<style scoped>
.apc { display: grid; gap: 12px; align-content: start; padding: 18px; background: var(--f-fff); border-radius: 20px; min-width: 0; }
.apc__cabeza { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; }
.apc__cabeza h2 { margin: 0; font-size: 17px; font-weight: 700; }
.apc__enlace { font-size: 13px; font-weight: 700; color: var(--t-1a5c3e); text-decoration: none; }
.apc__lista { display: grid; gap: 10px; margin: 0; padding: 0; list-style: none; }
.apc__lista li { display: grid; grid-template-columns: minmax(0, 130px) minmax(0, 1fr) 28px; align-items: center; gap: 10px; font-size: 13px; }
.apc__nombre { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.apc__pista { height: 14px; border-radius: 999px; background: var(--f-eef3f0); overflow: hidden; }
.apc__pista i { display: block; height: 100%; min-width: 6px; border-radius: 999px; background: var(--f-f07a2a); }
.apc__lista strong { text-align: right; font-variant-numeric: tabular-nums; }
.apc__nota { margin: 0; font-size: 12px; color: var(--t-4a6070); }
.apc__esqueleto { height: 180px; border-radius: 12px; background: var(--f-eef2f6); }
</style>
