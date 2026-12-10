<template>
  <section v-if="reporte" class="ef" aria-labelledby="ef-titulo">
    <header class="ef__cab">
      <h2 id="ef-titulo">Eficacia de los tratamientos</h2>
      <RouterLink :to="{ path: '/dashboard/reportes', query: { reporte: 'eficacia' } }">Ver reporte y exportar</RouterLink>
    </header>

    <dl class="ef__globales">
      <div v-for="(v, clave) in reporte.resumen" :key="clave"><dt>{{ etiquetaResumen(clave) }}</dt><dd>{{ v }}</dd></div>
    </dl>

    <p v-if="!reporte.filas.length" class="ef__nota">Todavía no hay aplicaciones registradas para comparar productos.</p>
    <div v-else class="ef__tabla">
      <table>
        <thead><tr><th v-for="c in reporte.columnas" :key="c" scope="col">{{ c }}</th></tr></thead>
        <tbody>
          <tr v-for="(fila, i) in reporte.filas" :key="i"><td v-for="(v, j) in fila" :key="j">{{ v }}</td></tr>
        </tbody>
      </table>
    </div>
    <p class="ef__nota">«n» es la cantidad de casos usada en cada cálculo; con pocos casos, tómalo como orientación.</p>
  </section>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import reporteFitosanitarioService from '@/services/modules/reporteFitosanitarioService';
import { etiquetaResumen } from '@/utils/reportes';

const reporte = ref(null);

onMounted(async () => {
  try {
    reporte.value = (await reporteFitosanitarioService.preview({ tipo_reporte: 'eficacia' })).data;
  } catch {
    // Complementaria: el resto de la pantalla no depende de esta tarjeta.
  }
});
</script>

<style scoped>
.ef { display: grid; gap: 14px; margin-top: 18px; padding: 18px; background: var(--f-fff); border-radius: 20px; }
.ef__cab { display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap; gap: 8px; }
.ef__cab h2 { margin: 0; font-size: 17px; font-weight: 700; }
.ef__cab a { color: var(--t-1a5c3e); font-size: 13px; font-weight: 700; }
.ef__globales { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; margin: 0; }
.ef__globales div { padding: 12px 14px; border: 1px solid var(--b-e3ebe6); border-radius: 14px; }
.ef__globales dt { font-size: 12px; color: var(--t-4a6070); }
.ef__globales dd { margin: 4px 0 0; font-size: 18px; font-weight: 800; color: var(--t-111827); }
.ef__tabla { overflow-x: auto; }
.ef table { width: 100%; border-collapse: collapse; font-size: 13px; }
.ef th, .ef td { padding: 8px 10px; border-bottom: 1px solid var(--b-e3ebe6); text-align: left; }
.ef__nota { margin: 0; font-size: 12px; color: var(--t-4a6070); }
</style>
