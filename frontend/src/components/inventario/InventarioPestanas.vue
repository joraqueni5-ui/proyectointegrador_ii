<template>
  <nav class="ip" aria-label="Secciones del inventario">
    <RouterLink v-for="t in visibles" :key="t.nombre" :to="{ name: t.nombre }" class="ip__tab" :class="{ 'is-activa': route.name === t.nombre }" :aria-current="route.name === t.nombre ? 'page' : undefined">
      <i :class="['ti', t.icono]" aria-hidden="true"></i>{{ t.texto }}
      <span v-if="t.nombre === 'inventario-alertas-stock' && conteo.valor" class="ip__conteo" :aria-label="`${conteo.valor} alertas`">{{ conteo.valor }}</span>
    </RouterLink>
  </nav>
</template>

<script>
import { reactive } from 'vue';

// Conteo compartido entre pestañas (se pide una vez por minuto como máximo).
const conteo = reactive({ valor: 0, pedido: 0 });

export function invalidarConteoAlertasStock() {
  conteo.pedido = 0;
}
</script>

<script setup>
import { computed, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import inventarioService from '@/services/modules/inventarioService';
import { tienePermiso, usuarioGuardado } from '@/utils/permisos';

// Pestañas del inventario (B8): cada una lleva a su ruta y solo aparece si el rol tiene el permiso de esa ruta.
const TABS = [
  { nombre: 'inventario', texto: 'Stock', icono: 'ti-packages', permiso: 'ver_inventario' },
  { nombre: 'inventario-productos', texto: 'Productos', icono: 'ti-box', permiso: 'gestionar_productos' },
  { nombre: 'inventario-almacenes', texto: 'Almacenes', icono: 'ti-building-warehouse', permiso: 'gestionar_almacenes' },
  { nombre: 'inventario-movimientos', texto: 'Movimientos', icono: 'ti-arrows-exchange', permiso: 'gestionar_movimientos' },
  { nombre: 'inventario-alertas-stock', texto: 'Alertas de stock', icono: 'ti-alert-triangle', permiso: 'ver_alertas_stock' },
];

const route = useRoute();
const usuario = usuarioGuardado();
const visibles = computed(() => TABS.filter((t) => tienePermiso(usuario, t.permiso)));

onMounted(async () => {
  if (!tienePermiso(usuario, 'ver_alertas_stock') || Date.now() - conteo.pedido < 60000) return;

  conteo.pedido = Date.now();

  try {
    const { data } = await inventarioService.alertas();

    conteo.valor = Array.isArray(data) ? data.length : 0;
  } catch {
    conteo.pedido = 0;
  }
});
</script>

<style scoped>
.ip { display: flex; gap: 4px; padding: 4px; background: var(--f-fff); border: 1px solid var(--b-dbe5df); border-radius: 14px; overflow-x: auto; scrollbar-width: thin; max-width: 100%; justify-self: start; }
.ip__tab { display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border-radius: 10px; font-weight: 700; font-size: 13px; color: var(--t-4a6070); text-decoration: none; white-space: nowrap; }
.ip__tab:hover { background: var(--f-f3f7f5); color: var(--t-0d3d2b); }
.ip__tab.is-activa { background: var(--f-activo-1a5c3e); color: var(--t-activo-fff); }
.ip__tab:focus-visible { outline: 3px solid var(--b-a8e6c6); }
.ip__conteo { min-width: 20px; padding: 1px 7px; border-radius: 99px; background: var(--f-f07a2a); color: var(--sobre-naranja); font-size: 11px; font-weight: 800; text-align: center; }
</style>
