<template>
  <ul class="rq" aria-label="Requisitos de la contraseña">
    <li v-for="r in requisitos" :key="r.id" :class="{ 'rq--ok': r.cumple }">
      <i :class="['ti', r.cumple ? 'ti-circle-check-filled' : 'ti-circle']" aria-hidden="true"></i>
      <span>{{ r.texto }}<span class="rq__sr">{{ r.cumple ? ' (cumple)' : ' (falta)' }}</span></span>
    </li>
  </ul>
</template>

<script setup>
import { computed } from 'vue';
import { requisitosDe } from '@/utils/contrasena';

// Lista de requisitos con ✓ a medida que se cumplen (B11).
const props = defineProps({ valor: { type: String, default: '' } });
const requisitos = computed(() => requisitosDe(props.valor));
</script>

<style scoped>
.rq { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(min(200px, 100%), 1fr)); gap: 4px 12px; }
.rq li { display: flex; align-items: center; gap: 6px; font-size: 13px; color: var(--t-4a6070); }
.rq i { font-size: 16px; color: var(--t-94a3b8); }
.rq--ok { color: var(--t-1a5c3e) !important; font-weight: 600; }
.rq--ok i { color: var(--t-1a5c3e); }
.rq__sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
</style>
