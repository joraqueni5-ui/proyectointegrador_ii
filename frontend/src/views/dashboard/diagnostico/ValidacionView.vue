<template>
  <div class="pagina vv">
    <header class="vv__cabeza">
      <div class="vv__identidad">
        <RouterLink class="vv__volver" :to="{ path: '/dashboard/diagnosticos', query: { estado: 'Pendiente' } }">
          <i class="ti ti-arrow-left" aria-hidden="true"></i> Diagnósticos por validar
        </RouterLink>
        <h1>{{ titulo }}</h1>
        <p v-if="actual" class="vv__sub">{{ subtitulo }}</p>
      </div>

      <div v-if="cola.length" class="vv__progreso">
        <span class="vv__conteo">{{ posicion + 1 }} de {{ cola.length }}</span>
        <span class="vv__barra" role="progressbar" :aria-valuenow="posicion + 1" aria-valuemin="1" :aria-valuemax="cola.length" aria-label="Avance en la cola de validación">
          <i :style="{ width: ((posicion + 1) / cola.length) * 100 + '%' }"></i>
        </span>
        <div class="vv__nav">
          <BaseButton variante="secundario" icono="ti-chevron-left" :disabled="posicion <= 0 || guardando" aria-label="Diagnóstico anterior" @click="ir(posicion - 1)">Anterior</BaseButton>
          <BaseButton variante="secundario" :disabled="posicion >= cola.length - 1 || guardando" aria-label="Diagnóstico siguiente" @click="ir(posicion + 1)">Siguiente <i class="ti ti-chevron-right" aria-hidden="true"></i></BaseButton>
        </div>
      </div>
    </header>

    <p v-if="errorPagina" class="aviso-error" role="alert">{{ errorPagina }}</p>

    <div v-if="cargando" class="vv__rejilla" aria-hidden="true">
      <div class="vv__esqueleto vv__esqueleto--alto"></div>
      <div class="vv__esqueleto"></div>
    </div>

    <EmptyState v-else-if="!cola.length" icono="ti-checks" titulo="No quedan diagnósticos por validar" texto="Cuando un técnico analice una foto, aparecerá aquí para que la revises.">
      <BaseButton variante="secundario" icono="ti-list" @click="router.push('/dashboard/diagnosticos')">Ver todos los diagnósticos</BaseButton>
    </EmptyState>

    <div v-else-if="actual" class="vv__rejilla">
      <DiagnosticoVisor :diagnostico="actual" :enfermedades="enfermedades" />
      <div class="vv__derecha">
        <DiagnosticoSugerencia :diagnostico="actual" />
        <DiagnosticoValidacionForm
          :diagnostico="actual"
          :enfermedades="enfermedades"
          :guardando="guardando"
          :errores-servidor="erroresServidor"
          :error-general="errorGeneral"
          @validar="guardar"
        />
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import BaseButton from '@/components/ui/BaseButton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import DiagnosticoVisor from '@/components/diagnosticos/DiagnosticoVisor.vue';
import DiagnosticoSugerencia from '@/components/diagnosticos/DiagnosticoSugerencia.vue';
import DiagnosticoValidacionForm from '@/components/diagnosticos/DiagnosticoValidacionForm.vue';
import diagnosticoService from '@/services/modules/diagnosticoService';
import enfermedadService from '@/services/modules/enfermedadService';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { normalizeList } from '@/utils/datos';
import { momentoLocal, subtituloDiagnostico, tituloDiagnostico } from '@/utils/diagnosticoTextos';

const route = useRoute();
const router = useRouter();
const toast = useToast();

const cola = ref([]); // pendientes, del más antiguo al más reciente
const posicion = ref(0);
const actual = ref(null);
const enfermedades = ref([]);
const cargando = ref(true);
const errorPagina = ref('');
const guardando = ref(false);
const erroresServidor = ref({});
const errorGeneral = ref('');

const titulo = computed(() => (actual.value ? tituloDiagnostico(actual.value) : 'Validación de diagnósticos'));
const subtitulo = computed(() => (actual.value ? subtituloDiagnostico(actual.value, momentoLocal) : ''));

async function cargarDetalle(id) {
  erroresServidor.value = {};
  errorGeneral.value = '';

  try {
    const { data } = await diagnosticoService.obtener(id);

    actual.value = data;
  } catch (e) {
    errorPagina.value = obtenerMensajeError(e, 'No se pudo abrir el diagnóstico. Intenta de nuevo.');
  }
}

async function ir(i) {
  if (i < 0 || i >= cola.value.length) return;

  posicion.value = i;
  router.replace({ params: { id: cola.value[i].id } });
  await cargarDetalle(cola.value[i].id);
}

onMounted(async () => {
  try {
    const [p, e] = await Promise.all([
      diagnosticoService.listar({ estado_validacion: 'Pendiente', per_page: 100 }),
      enfermedadService.listar({ activo: true }).catch(() => ({ data: [] })),
    ]);

    cola.value = normalizeList(p.data).sort((a, b) => String(a.created_at).localeCompare(String(b.created_at)));
    enfermedades.value = normalizeList(e.data);

    if (cola.value.length) {
      const pedido = cola.value.findIndex((d) => String(d.id) === String(route.params.id));

      if (route.params.id && pedido < 0) toast.info('Ese diagnóstico ya no está pendiente; se abrió el siguiente por validar.');

      await ir(Math.max(0, pedido));
    }
  } catch (err) {
    errorPagina.value = obtenerMensajeError(err, 'No se pudieron cargar los diagnósticos por validar.');
  } finally {
    cargando.value = false;
  }
});

// Después de validar se quita de la cola y se abre el siguiente pendiente (o el anterior si era el último).
async function quitarActualYSeguir() {
  cola.value.splice(posicion.value, 1);

  if (!cola.value.length) {
    actual.value = null;
    router.replace({ params: { id: undefined } });
    return;
  }

  await ir(Math.min(posicion.value, cola.value.length - 1));
}

async function guardar(payload) {
  if (guardando.value || !actual.value) return;

  guardando.value = true;
  erroresServidor.value = {};
  errorGeneral.value = '';

  const d = actual.value;

  try {
    const { data } = await diagnosticoService.validar(d.id, payload);
    const alerta = Array.isArray(data?.alertas) && data.alertas.length;
    const textos = { Confirmado: 'confirmado', Corregido: 'corregido', Rechazado: 'rechazado' };

    toast.exito(`Diagnóstico ${textos[payload.estado_validacion]}${alerta ? ' y alerta creada' : ''}`);
    await quitarActualYSeguir();
  } catch (e) {
    const errores = e?.response?.data?.errors;

    if (errores?.estado_validacion?.some((m) => /ya fue validado/i.test(m))) {
      toast.info('Otra persona ya validó este diagnóstico; pasamos al siguiente.');
      await quitarActualYSeguir();
    } else if (errores) {
      erroresServidor.value = Object.fromEntries(Object.entries(errores).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v]));
      errorGeneral.value = 'Revisa los campos marcados en rojo.';
    } else {
      errorGeneral.value = obtenerMensajeError(e, 'No se pudo guardar la validación. Intenta de nuevo.');
    }
  } finally {
    guardando.value = false;
  }
}
</script>

<style scoped>
.vv__cabeza {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: space-between;
  gap: 16px 24px;
  margin-bottom: 20px;
}

.vv__identidad {
  min-width: 0;
}

.vv__volver {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  color: var(--t-1a5c3e);
  font-size: 14px;
  font-weight: 700;
  text-decoration: none;
}

.vv__identidad h1 {
  margin: 6px 0 4px;
  font-size: 26px;
  font-weight: 800;
  letter-spacing: -0.02em;
}

.vv__sub {
  margin: 0;
  font-size: 14px;
  color: var(--t-4a6070);
}

.vv__progreso {
  display: grid;
  grid-template-columns: auto 160px;
  align-items: center;
  gap: 8px 12px;
}

.vv__conteo {
  font-size: 14px;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
}

.vv__barra {
  height: 8px;
  border-radius: 999px;
  background: var(--f-dce6ed);
  overflow: hidden;
}

.vv__barra i {
  display: block;
  height: 100%;
  background: var(--f-1a5c3e);
}

.vv__nav {
  grid-column: 1 / -1;
  display: flex;
  gap: 8px;
  justify-content: flex-end;
}

.vv__rejilla {
  display: grid;
  grid-template-columns: minmax(0, 3fr) minmax(0, 2fr);
  gap: 20px;
  align-items: start;
}

.vv__derecha {
  display: grid;
  gap: 16px;
}

.vv__esqueleto {
  height: 420px;
  border-radius: 20px;
  background: linear-gradient(90deg, var(--f-eef2f6) 25%, var(--f-f8fafc) 50%, var(--f-eef2f6) 75%);
  background-size: 200% 100%;
  animation: vv-brillo 1.2s infinite linear;
}

.vv__esqueleto--alto {
  height: 620px;
}

@keyframes vv-brillo {
  to {
    background-position: -200% 0;
  }
}

@media (max-width: 1023px) {
  .vv__rejilla {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (max-width: 639px) {
  .vv__identidad h1 {
    font-size: 21px;
  }

  .vv__progreso {
    width: 100%;
    grid-template-columns: auto minmax(0, 1fr);
  }
}
</style>
