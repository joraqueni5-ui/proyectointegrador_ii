<template>
  <section class="ac" aria-labelledby="ac-titulo">
    <h2 id="ac-titulo">Actividad reciente</h2>

    <div v-if="cargando" class="ac__esqueleto" aria-hidden="true"></div>
    <EmptyState v-else-if="!acciones.length" icono="ti-history" titulo="Sin actividad" texto="Todavía no hay diagnósticos, ventas ni visitas registradas." />
    <ul v-else class="ac__lista">
      <li v-for="a in acciones" :key="a.clave">
        <RouterLink :to="a.ruta" class="ac__item">
          <span class="ac__icono"><i :class="['ti', a.icono]" aria-hidden="true"></i></span>
          <span class="ac__texto">
            <strong>{{ a.texto }}</strong>
            <small>{{ [a.quien, tiempoTranscurrido(a.fecha)].filter(Boolean).join(' · ') }}</small>
          </span>
        </RouterLink>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { computed } from 'vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import { bolivianos, tiempoTranscurrido } from '@/utils/formato';

// Las 6 últimas acciones registradas: diagnósticos, validaciones, ventas y visitas realizadas.
const props = defineProps({
  diagnosticos: { type: Array, default: () => [] },
  ventas: { type: Array, default: () => [] },
  visitas: { type: Array, default: () => [] },
  cargando: { type: Boolean, default: false },
});

const persona = (u) => [u?.name, u?.paterno].filter(Boolean).join(' ');
const lugar = (p) => p?.nombre_visible || p?.nombre_referencial || p?.codigo_parcela || 'una parcela';
const VERBO = { Confirmado: 'confirmado', Corregido: 'corregido', Rechazado: 'rechazado' };

const acciones = computed(() => {
  const lista = [];

  for (const d of props.diagnosticos) {
    const enfermedad = d.enfermedad?.nombre_comun || 'sin resultado';
    const parcela = lugar(d.inspeccion?.parcela);
    const ruta = { path: '/dashboard/diagnosticos' };

    lista.push({ clave: `d${d.id}`, icono: 'ti-microscope', texto: `Diagnóstico: ${enfermedad} en ${parcela}`, quien: persona(d.inspeccion?.usuario), fecha: d.created_at, ruta });

    if (d.fecha_validacion && VERBO[d.estado_validacion]) {
      lista.push({ clave: `v${d.id}`, icono: 'ti-circle-check', texto: `Diagnóstico ${VERBO[d.estado_validacion]}: ${enfermedad} en ${parcela}`, quien: persona(d.validado_por), fecha: d.fecha_validacion, ruta });
    }
  }

  for (const v of props.ventas) {
    lista.push({ clave: `f${v.id}`, icono: 'ti-coins', texto: `${v.estado === 'Anulada' ? 'Venta anulada' : 'Venta'} ${v.nro_factura} · ${bolivianos(v.monto_total)}`, quien: persona(v.usuario), fecha: v.created_at, ruta: { path: '/dashboard/ventas' } });
  }

  for (const i of props.visitas) {
    if (!['Completada', 'Validada'].includes(i.estado)) continue;

    lista.push({ clave: `i${i.id}`, icono: 'ti-clipboard-check', texto: `Visita realizada en ${lugar(i.parcela)}`, quien: persona(i.usuario), fecha: i.fecha_finalizacion || i.updated_at, ruta: { path: '/dashboard/inspecciones' } });
  }

  return lista
    .filter((a) => a.fecha && new Date(a.fecha).getTime() <= Date.now())
    .sort((a, b) => new Date(b.fecha) - new Date(a.fecha))
    .slice(0, 6);
});
</script>

<style scoped>
.ac { display: grid; gap: 12px; align-content: start; padding: 18px; background: var(--f-fff); border-radius: 20px; min-width: 0; }
.ac h2 { margin: 0; font-size: 17px; font-weight: 700; }
.ac__lista { display: grid; gap: 2px; margin: 0; padding: 0; list-style: none; }
.ac__item { display: flex; align-items: center; gap: 10px; padding: 4px 8px; border-radius: 12px; color: inherit; text-decoration: none; }
.ac__item:hover, .ac__item:focus-visible { background: var(--f-f4f7f5); }
.ac__icono { flex: none; display: grid; place-items: center; width: 34px; height: 34px; border-radius: 10px; background: var(--f-edfaf4); color: var(--t-1a5c3e); font-size: 18px; }
.ac__texto { display: grid; gap: 2px; min-width: 0; }
.ac__texto strong { font-size: 13px; font-weight: 600; overflow-wrap: anywhere; }
.ac__texto small { font-size: 12px; color: var(--t-4a6070); }
.ac__esqueleto { height: 180px; border-radius: 12px; background: var(--f-eef2f6); }
</style>
