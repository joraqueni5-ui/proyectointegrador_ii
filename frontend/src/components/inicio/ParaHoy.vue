<template>
  <section class="ph" aria-labelledby="ph-titulo">
    <header class="ph__cabeza">
      <h2 id="ph-titulo">Para hoy</h2>
      <span v-if="items.length" class="ph__conteo">{{ pendientes }} de {{ items.length }} pendientes</span>
    </header>

    <div v-if="cargando" class="ph__esqueletos" aria-hidden="true"><div v-for="n in 4" :key="n"></div></div>

    <EmptyState v-else-if="!items.length" icono="ti-checks" titulo="Nada pendiente" texto="No hay alertas, validaciones ni pedidos esperando." />

    <ul v-else class="ph__lista">
      <li v-for="it in items" :key="it.clave" :class="{ 'is-hecha': it.hecha }">
        <RouterLink :to="it.ruta" class="ph__item">
          <span class="ph__casilla" :aria-label="it.hecha ? 'Hecho' : 'Pendiente'" role="img">
            <i v-if="it.hecha" class="ti ti-check" aria-hidden="true"></i>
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
    <p v-if="hechas" class="ph__nota">{{ hechas }} {{ hechas === 1 ? 'tarea resuelta' : 'tareas resueltas' }} hoy.</p>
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
      texto: a.titulo,
      detalle: [a.parcela, `emitida ${fechaRelativa(a.fecha)}`].filter(Boolean).join(' · '),
      puntaje: a.puntaje,
      ruta: { path: '/dashboard/alertas' },
    });
  }

  if (d.alertas?.total > (d.alertas?.items || []).length) {
    lista.push({ clave: 'alertas-resto', texto: `Ver ${plural(d.alertas.total - d.alertas.items.length, 'alerta activa más', 'alertas activas más')}`, ruta: { path: '/dashboard/alertas' } });
  }

  if (d.validar > 0) lista.push({ clave: 'validar', texto: `Validar ${plural(d.validar, 'diagnóstico pendiente', 'diagnósticos pendientes')}`, detalle: 'La IA espera la decisión del agrónomo', ruta: { name: 'validacion-diagnosticos' } });
  if (d.cotizaciones > 0) lista.push({ clave: 'cotizaciones', texto: `Revisar ${plural(d.cotizaciones, 'cotización por aprobar', 'cotizaciones por aprobar')}`, ruta: { path: '/dashboard/cotizaciones' } });
  if (d.stock_bajo > 0) lista.push({ clave: 'stock', texto: `Reponer ${plural(d.stock_bajo, 'producto bajo el stock mínimo', 'productos bajo el stock mínimo')}`, ruta: { path: '/dashboard/inventario/alertas-stock' } });

  return lista;
});

// Al llegar datos nuevos: se recuerdan las tareas vistas hoy (con su texto, para mostrarlas hechas).
watch(
  () => [props.datos, clave.value],
  () => {
    if (!props.datos) return;

    const vistos = leer();

    for (const it of actuales.value) vistos[it.clave] = { texto: it.texto, ruta: it.ruta };

    vistosHoy.value = vistos;
    guardar(vistos);
  },
  { immediate: true }
);

const items = computed(() => {
  const ahora = new Set(actuales.value.map((i) => i.clave));
  const hechas = Object.entries(vistosHoy.value)
    .filter(([k]) => !ahora.has(k) && k !== 'alertas-resto')
    .map(([k, v]) => ({ clave: k, texto: v.texto, ruta: v.ruta, hecha: true }));

  return [...actuales.value, ...hechas];
});

const pendientes = computed(() => items.value.filter((i) => !i.hecha).length);
const hechas = computed(() => items.value.filter((i) => i.hecha).length);
</script>

<style scoped>
.ph {
  display: grid;
  gap: 12px;
  align-content: start;
  padding: 18px;
  background: #fff;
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

.ph__conteo,
.ph__nota {
  margin: 0;
  font-size: 12px;
  color: #4a6070;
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
  padding: 10px 8px;
  border-radius: 12px;
  color: inherit;
  text-decoration: none;
}

.ph__item:hover,
.ph__item:focus-visible {
  background: #f4f7f5;
}

.ph__casilla {
  flex: none;
  display: grid;
  place-items: center;
  width: 20px;
  height: 20px;
  border: 2px solid #cbd5e1;
  border-radius: 6px;
}

.is-hecha .ph__casilla {
  border-color: #2e7d5a;
  background: #2e7d5a;
  color: #fff;
  font-size: 13px;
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
  color: #4a6070;
  text-decoration: line-through;
}

.ph__texto small {
  font-size: 12px;
  color: #4a6070;
}

.ph__flecha {
  color: #8ba3b5;
}

.ph__esqueletos {
  display: grid;
  gap: 8px;
}

.ph__esqueletos div {
  height: 44px;
  border-radius: 12px;
  background: #eef2f6;
}
</style>
