<template>
  <section v-if="tareas.length" class="ta" aria-labelledby="ta-titulo">
    <h2 id="ta-titulo">Alertas: por hacer hoy <span>{{ tareas.length }}</span></h2>
    <ul>
      <li v-for="t in tareas" :key="`${t.tipo}-${t.id}`">
        <i class="ti" :class="t.tipo === 'aplicacion' ? 'ti-spray' : 'ti-eye'" aria-hidden="true"></i>
        <RouterLink class="ta__texto" :to="{ path: '/dashboard/alertas', query: { alerta: t.id_alerta } }">
          <strong>{{ t.tipo === 'aplicacion' ? `Aplicar ${t.producto}` : 'Revisar la parcela' }}</strong>
          <small>{{ [t.parcela, t.enfermedad].filter(Boolean).join(' · ') }}</small>
          <small v-if="t.fecha < hoy" class="ta__tarde">Atrasada desde el {{ fecha(t.fecha) }}</small>
        </RouterLink>
        <BaseButton variante="secundario" @click="abrir(t)">Registrar</BaseButton>
      </li>
    </ul>

    <AplicacionForm :aplicacion="aplicacion" :subtitulo="subtitulo" @cerrar="aplicacion = null" @guardado="alGuardar" />
    <RevisionForm :id-alerta="revision" :subtitulo="subtitulo" @cerrar="revision = null" @guardado="alGuardar" />
  </section>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import AplicacionForm from '@/components/alertas/AplicacionForm.vue';
import RevisionForm from '@/components/alertas/RevisionForm.vue';
import alertaService from '@/services/modules/alertaService';
import { useToast } from '@/composables/useToast';
import { fecha } from '@/utils/formato';
import { hoyIso } from '@/utils/fechas';
import { tienePermiso, usuarioGuardado } from '@/utils/permisos';

const toast = useToast();
const puede = tienePermiso(usuarioGuardado(), 'gestionar_alertas');
const hoy = hoyIso();
const tareas = ref([]);
const aplicacion = ref(null);
const revision = ref(null);
const subtitulo = ref('');

async function cargar() {
  if (!puede) return;

  try {
    tareas.value = (await alertaService.tareas()).data?.data || [];
  } catch {
    // La lista es un atajo: el resto de la pantalla sigue funcionando.
  }
}

function abrir(t) {
  subtitulo.value = [t.enfermedad, t.parcela].filter(Boolean).join(' · ');

  if (t.tipo === 'aplicacion') aplicacion.value = { id: t.id, producto: t.producto, dosis: t.dosis, unidad: t.unidad };
  else revision.value = t.id;
}

function alGuardar(mensaje) {
  toast.exito(mensaje);
  cargar();
}

onMounted(cargar);
</script>

<style scoped>
.ta { display: grid; gap: 10px; padding: 18px; background: var(--f-fff); border-radius: 20px; }
.ta h2 { margin: 0; font-size: 17px; font-weight: 700; }
.ta h2 span { margin-left: 6px; padding: 2px 10px; border-radius: 999px; background: var(--f-edfaf4); color: var(--t-0d3d2b); font-size: 13px; }
.ta ul { display: grid; gap: 4px; margin: 0; padding: 0; list-style: none; }
.ta li { display: flex; align-items: center; gap: 10px; padding: 8px 0; border-bottom: 1px solid var(--b-eef2f6); }
.ta li:last-child { border-bottom: 0; }
.ta li > i { flex: none; font-size: 22px; color: var(--t-1a5c3e); }
.ta__texto { display: grid; flex: 1; min-width: 0; color: inherit; text-decoration: none; }
.ta__texto strong { font-size: 14px; }
.ta__texto small { font-size: 12px; color: var(--t-4a6070); }
.ta__tarde { color: var(--t-b91c1c) !important; font-weight: 700; }
</style>
