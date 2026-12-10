<template>
  <section class="ph" aria-labelledby="ph-titulo">
    <header class="ph__cabeza">
      <h2 id="ph-titulo">Para hoy</h2>
      <span v-if="items.length" class="ph__conteo">{{ resumen }}</span>
    </header>

    <div v-if="cargando" class="ph__esqueletos" aria-hidden="true"><div v-for="n in 4" :key="n"></div></div>

    <EmptyState v-else-if="!items.length" icono="ti-checks" titulo="Nada pendiente" texto="No hay alertas, validaciones ni pedidos esperando." />

    <ul v-else class="ph__lista">
      <li v-for="it in visibles" :key="it.clave" :class="{ 'is-hecha': it.hecha }">
        <RouterLink :to="it.ruta" class="ph__item">
          <span class="ph__icono" :class="`ph__icono--${it.tipo}`" :aria-label="it.hecha ? 'Hecho' : 'Pendiente'" role="img">
            <i :class="['ti', it.hecha ? 'ti-check' : ICONOS[it.tipo] || 'ti-circle']" aria-hidden="true"></i>
          </span>
          <span class="ph__texto">
            <strong>{{ it.texto }}</strong>
            <small v-if="it.detalle">{{ it.detalle }}</small>
          </span>
          <PriorityBadge v-if="it.puntaje !== undefined && it.puntaje !== null && !it.hecha" :puntaje="it.puntaje" />
          <i class="ti ti-chevron-right ph__flecha" aria-hidden="true"></i>
        </RouterLink>
      </li>
    </ul>
    <div v-if="items.length > MAXIMO || alertasResto" class="ph__pie">
    <button v-if="items.length > MAXIMO" type="button" class="ph__enlace" :aria-expanded="todas" @click="todas = !todas">{{ todas ? 'Ver menos' : `Ver todas (${items.length})` }}</button>
    <RouterLink v-if="alertasResto" to="/dashboard/alertas" class="ph__enlace">{{ alertasResto }}</RouterLink>
    </div>
  </section>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PriorityBadge from '@/components/ui/PriorityBadge.vue';
import { hoyIso } from '@/utils/fechas';
import { fechaRelativa } from '@/utils/formato';

// Lista «Para hoy» generada con datos reales (GET /dashboard/inicio → para_hoy). El sistema no guarda
// tareas: lo que estaba pendiente al abrir el Inicio hoy se recuerda en este navegador, y si ya no
// está pendiente aparece marcado. Es solo una comodidad: el dato real sigue en cada módulo.
const props = defineProps({
  datos: { type: Object, default: null }, // para_hoy
  cargando: { type: Boolean, default: false },
  idUsuario: { type: [Number, String], default: '' },
});

const MAXIMO = 6;
const ICONOS = { alerta: 'ti-alert-triangle', validar: 'ti-microscope', cotizaciones: 'ti-file-invoice', stock: 'ti-package' };

const todas = ref(false);
const vistosHoy = ref({});
const clave = computed(() => `para_hoy:${props.idUsuario}:${hoyIso()}`);

function leer() {
  try {
    return JSON.parse(localStorage.getItem(clave.value) || '{}');
  } catch {
    return {};
  }
}

function guardar(v) {
  try {
    localStorage.setItem(clave.value, JSON.stringify(v));
  } catch {
    /* sin almacenamiento: solo se ven las tareas pendientes */
  }
}

const plural = (n, uno, varios) => `${n} ${n === 1 ? uno : varios}`;

// Tareas pendientes ahora mismo.
const actuales = computed(() => {
  const d = props.datos || {};
  const lista = [];

  for (const a of d.alertas?.items || []) {
    lista.push({
      clave: `alerta-${a.id}`,
      tipo: 'alerta',
      // El título ya trae un símbolo de aviso: el ícono de la fila lo reemplaza.
      texto: String(a.titulo).replace(/^[^\p{L}\p{N}]+/u, ''),
      detalle: [a.dias_atraso > 0 ? `atrasada ${plural(a.dias_atraso, 'día', 'días')}` : '', a.parcela, `emitida ${fechaRelativa(a.fecha)}`].filter(Boolean).join(' · '),
      puntaje: a.puntaje,
      ruta: { path: '/dashboard/alertas', query: { alerta: a.id } },
    });
  }

  if (d.alertas?.atrasadas > 0) lista.unshift({ clave: 'atrasadas', tipo: 'alerta', texto: `${plural(d.alertas.atrasadas, 'alerta con la revisión atrasada', 'alertas con la revisión atrasada')}`, ruta: { path: '/dashboard/alertas' } });

  if (d.validar > 0) lista.push({ clave: 'validar', tipo: 'validar', texto: `Validar ${plural(d.validar, 'diagnóstico pendiente', 'diagnósticos pendientes')}`, detalle: 'La IA espera la decisión del agrónomo', ruta: { name: 'validacion-diagnosticos' } });
  if (d.cotizaciones > 0) lista.push({ clave: 'cotizaciones', tipo: 'cotizaciones', texto: `Revisar ${plural(d.cotizaciones, 'cotización por aprobar', 'cotizaciones por aprobar')}`, ruta: { path: '/dashboard/cotizaciones' } });
  if (d.stock_bajo > 0) lista.push({ clave: 'stock', tipo: 'stock', texto: `Reponer ${plural(d.stock_bajo, 'producto bajo el stock mínimo', 'productos bajo el stock mínimo')}`, ruta: { path: '/dashboard/inventario/alertas-stock' } });

  return lista;
});

// Al llegar datos nuevos: se recuerdan las tareas vistas hoy (con su texto, para mostrarlas hechas).
watch(
  () => [props.datos, clave.value],
  () => {
    if (!props.datos) return;

    const vistos = leer();

    for (const it of actuales.value) vistos[it.clave] = { tipo: it.tipo, texto: it.texto, ruta: it.ruta };

    vistosHoy.value = vistos;
    guardar(vistos);
  },
  { immediate: true }
);

const items = computed(() => {
  const ahora = new Set(actuales.value.map((i) => i.clave));
  const hechas = Object.entries(vistosHoy.value)
    .filter(([k]) => !ahora.has(k) && k !== 'alertas-resto')
    .map(([k, v]) => ({ clave: k, tipo: v.tipo, texto: v.texto, ruta: v.ruta, hecha: true }));

  return [...actuales.value, ...hechas];
});

const pendientes = computed(() => items.value.filter((i) => !i.hecha).length);
const hechas = computed(() => items.value.filter((i) => i.hecha).length);
const visibles = computed(() => (todas.value ? items.value : items.value.slice(0, MAXIMO)));

const resumen = computed(() => {
  const pend = plural(pendientes.value, 'pendiente', 'pendientes');

  if (!hechas.value) return plural(pendientes.value, 'tarea pendiente', 'tareas pendientes');

  return `${plural(hechas.value, 'hecha', 'hechas')} · ${pend}`;
});

const alertasResto = computed(() => {
  const a = props.datos?.alertas;
  const resto = (a?.total || 0) - (a?.items?.length || 0);

  return resto > 0 ? `Ver ${plural(resto, 'alerta activa más', 'alertas activas más')}` : '';
});
</script>

<style scoped>
.ph {
  display: grid;
  gap: 12px;
  align-content: start;
  padding: 18px;
  background: var(--f-fff);
  border-radius: 20px;
}

.ph__cabeza {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 8px;
}

.ph__cabeza h2 {
  margin: 0;
  font-size: 17px;
  font-weight: 700;
}

.ph__conteo {
  margin: 0;
  font-size: 12px;
  color: var(--t-4a6070);
}

.ph__lista {
  display: grid;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ph__item {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 4px 8px;
  border-radius: 12px;
  color: inherit;
  text-decoration: none;
}

.ph__item:hover,
.ph__item:focus-visible {
  background: var(--f-f4f7f5);
}

.ph__icono {
  flex: none;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border-radius: 10px;
  background: var(--f-edfaf4);
  color: var(--t-1a5c3e);
  font-size: 17px;
}

.ph__icono--alerta {
  background: var(--f-fff3e8);
  color: var(--t-9a3412);
}

.is-hecha .ph__icono {
  background: var(--f-2e7d5a);
  color: var(--t-fff);
}

.ph__pie {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 4px 10px;
}

.ph__enlace {
  padding: 4px 8px;
  border: 0;
  background: transparent;
  color: var(--t-1a5c3e);
  font-family: inherit;
  font-size: 13px;
  font-weight: 700;
  text-decoration: none;
  cursor: pointer;
}

.ph__enlace:hover {
  text-decoration: underline;
}

.ph__texto {
  display: grid;
  gap: 2px;
  flex: 1;
  min-width: 0;
}

.ph__texto strong {
  font-size: 14px;
  font-weight: 600;
}

.is-hecha .ph__texto strong {
  color: var(--t-4a6070);
  text-decoration: line-through;
}

.ph__texto small {
  font-size: 12px;
  color: var(--t-4a6070);
}

.ph__flecha {
  color: var(--t-8ba3b5);
}

.ph__esqueletos {
  display: grid;
  gap: 8px;
}

.ph__esqueletos div {
  height: 44px;
  border-radius: 12px;
  background: var(--f-eef2f6);
}
</style>
