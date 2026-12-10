<template>
  <div class="pagina nd">
    <PageHeader
      titulo="Nuevo diagnóstico"
      :resumen="estadoCnn.texto"
      :migas="[{ texto: 'Inicio', to: '/dashboard' }, { texto: 'Diagnóstico' }, { texto: 'Diagnósticos', to: '/dashboard/diagnosticos' }, { texto: 'Nuevo' }]"
    />

    <StepIndicator :pasos="['Inspección', 'Foto', 'Resultado']" :actual="paso" class="nd__pasos" />

    <p v-if="!estadoCnn.cargando && !estadoCnn.disponible" class="nd__cnn" role="alert">
      <i class="ti ti-plug-connected-x" aria-hidden="true"></i>
      El servicio de IA no está disponible en este momento. Puedes elegir la inspección y la foto, pero no analizarla hasta que vuelva.
    </p>
    <p v-if="errorPagina" class="aviso-error" role="alert">{{ errorPagina }}</p>

    <!-- 1. INSPECCIÓN -->
    <section v-if="paso === 1" aria-labelledby="nd-p1">
      <h2 id="nd-p1" class="nd__titulo">¿De qué visita es la foto?</h2>
      <p class="nd__texto">Solo aparecen visitas en curso o completadas, con un cultivo activo y sin otro diagnóstico esperando validación.</p>

      <div v-if="cargando" class="nd__tarjetas" aria-hidden="true"><div v-for="n in 3" :key="n" class="nd__esqueleto"></div></div>
      <EmptyState
        v-else-if="!visibles.length"
        icono="ti-calendar-off"
        titulo="No tienes visitas listas para diagnosticar"
        texto="Inicia una visita en Inspecciones o espera a que se valide el diagnóstico pendiente de la visita."
      >
        <BaseButton variante="secundario" icono="ti-calendar-event" @click="router.push('/dashboard/inspecciones')">Ir a Inspecciones</BaseButton>
      </EmptyState>
      <template v-else>
        <div class="nd__tarjetas" role="radiogroup" aria-label="Inspección">
          <button
            v-for="i in visibles"
            :key="i.id"
            type="button"
            role="radio"
            class="nd__insp"
            :class="{ 'is-elegida': elegida?.id === i.id }"
            :aria-checked="elegida?.id === i.id"
            @click="elegida = i"
          >
            <span class="nd__insp-cabeza">
              <strong>{{ i.parcela?.nombre_visible || i.parcela?.codigo_parcela }}</strong>
              <StatusBadge :estado="i.estado" />
            </span>
            <span class="nd__insp-sec">{{ [nombreCortoProductor(i.parcela?.productor), i.parcela?.productor?.comunidad?.nombre_comunidad].filter(Boolean).join(' · ') }}</span>
            <span class="nd__insp-sec"><i class="ti ti-clock" aria-hidden="true"></i> {{ fechaRelativa(i.fecha_visita) }}{{ i.hora_visita ? `, ${String(i.hora_visita).slice(0, 5)}` : '' }}</span>
            <span class="nd__insp-sec"><i class="ti ti-plant-2" aria-hidden="true"></i> {{ i.cultivo?.variedad_papa || 'Cultivo' }}{{ i.etapa_fenologica?.nombre ? ` · ${i.etapa_fenologica.nombre}` : '' }}</span>
            <span v-if="todas && i.usuario" class="nd__insp-tec">Visita de {{ nombreTecnico(i.usuario) }}</span>
          </button>
        </div>
        <label v-if="hayDeOtros" class="nd__todas"><input v-model="todas" type="checkbox" /> Ver también las visitas de otros técnicos</label>
      </template>

      <div class="nd__pie">
        <BaseButton :disabled="!elegida" icono="ti-arrow-right" @click="paso = 2">Continuar</BaseButton>
      </div>
    </section>

    <!-- 2. FOTO -->
    <section v-else-if="paso === 2" aria-labelledby="nd-p2">
      <h2 id="nd-p2" class="nd__titulo">Foto de la hoja</h2>
      <p class="nd__texto">{{ elegida?.parcela?.nombre_visible }} · {{ elegida?.cultivo?.variedad_papa }}</p>

      <div class="nd__foto">
        <label class="nd__zona" :class="{ 'is-arrastrando': arrastrando, 'tiene-foto': vistaPrevia }" @dragover.prevent="arrastrando = true" @dragleave.prevent="arrastrando = false" @drop.prevent="alSoltar">
          <input ref="entrada" class="nd__archivo" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" @change="alElegir" />
          <img v-if="vistaPrevia" :src="vistaPrevia" alt="Vista previa de la foto" />
          <span v-else class="nd__zona-texto">
            <i class="ti ti-camera" aria-hidden="true"></i>
            <strong>Toma o suelta la foto aquí</strong>
            <small>En el celular abre la cámara. JPG, PNG o WEBP, hasta 5 MB.</small>
          </span>
        </label>

        <aside class="nd__consejos" aria-label="Para un buen diagnóstico">
          <h3>Para un buen diagnóstico</h3>
          <ul>
            <li class="is-si"><i class="ti ti-check" aria-hidden="true"></i>Una sola hoja que ocupe casi toda la foto.</li>
            <li class="is-si"><i class="ti ti-check" aria-hidden="true"></i>Luz de día, sin sol directo ni sombras fuertes.</li>
            <li class="is-si"><i class="ti ti-check" aria-hidden="true"></i>Enfocada: toca la pantalla sobre la mancha antes de disparar.</li>
            <li class="is-no"><i class="ti ti-x" aria-hidden="true"></i>No fotos de lejos, de la planta entera ni con la mano tapando la hoja.</li>
          </ul>
        </aside>
      </div>

      <p v-if="errorFoto" class="nd__error" role="alert">{{ errorFoto }}</p>

      <div class="nd__pie">
        <BaseButton variante="secundario" icono="ti-arrow-left" :disabled="analizando" @click="paso = 1">Volver</BaseButton>
        <BaseButton v-if="vistaPrevia" variante="secundario" icono="ti-refresh" :disabled="analizando" @click="quitarFoto">Cambiar foto</BaseButton>
        <BaseButton icono="ti-sparkles" :disabled="!archivo || !estadoCnn.disponible" :cargando="analizando" texto-cargando="Analizando con IA…" @click="analizar">Analizar con IA</BaseButton>
      </div>
    </section>

    <!-- 3. RESULTADO -->
    <section v-else aria-labelledby="nd-p3">
      <template v-if="rechazo">
        <div class="nd__rechazo" role="alert">
          <i :class="['ti', motivoRechazo(rechazo.codigo).icono]" aria-hidden="true"></i>
          <h2 id="nd-p3">{{ motivoRechazo(rechazo.codigo).titulo }}</h2>
          <p>{{ rechazo.mensaje }}</p>
          <p v-if="rechazo.consejo" class="nd__consejo"><i class="ti ti-bulb" aria-hidden="true"></i><span><b>Qué hacer:</b> {{ rechazo.consejo }}</span></p>
          <p class="nd__nota">No se guardó nada: la visita sigue lista para otra foto.</p>
          <BaseButton icono="ti-camera" @click="otraFoto">Tomar otra foto</BaseButton>
        </div>
      </template>

      <template v-else-if="resultado">
        <h2 id="nd-p3" class="nd__titulo">{{ tituloDiagnostico(resultado) }}</h2>
        <p class="nd__texto">{{ subtituloDiagnostico(resultado) }}</p>
        <div class="nd__resultado">
          <DiagnosticoVisor :diagnostico="resultado" :enfermedades="[]" />
          <div class="nd__derecha">
            <DiagnosticoSugerencia :diagnostico="resultado" />
            <section class="nd__envio">
              <h3>Pendiente de validación</h3>
              <p>El diagnóstico ya quedó guardado y el agrónomo lo verá en su cola de validación. La decisión final es suya: la IA solo sugiere.</p>
              <BaseButton icono="ti-send" bloque @click="enviar">Enviar a validación del agrónomo</BaseButton>
              <BaseButton v-if="puedeValidar" variante="secundario" icono="ti-checks" bloque @click="router.push({ name: 'validacion-diagnosticos', params: { id: resultado.id } })">Validarlo ahora</BaseButton>
              <BaseButton variante="fantasma" icono="ti-plus" bloque @click="reiniciar">Diagnosticar otra visita</BaseButton>
              <small>Para otra foto de esta misma visita, primero debe validarse este diagnóstico (una visita tiene un solo diagnóstico pendiente a la vez).</small>
            </section>
          </div>
        </div>
      </template>
    </section>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import StepIndicator from '@/components/ui/StepIndicator.vue';
import DiagnosticoVisor from '@/components/diagnosticos/DiagnosticoVisor.vue';
import DiagnosticoSugerencia from '@/components/diagnosticos/DiagnosticoSugerencia.vue';
import diagnosticoService from '@/services/modules/diagnosticoService';
import inspeccionService from '@/services/modules/inspeccionService';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { normalizeList } from '@/utils/datos';
import { fechaRelativa } from '@/utils/formato';
import { nombreTecnico } from '@/utils/diagnostico';
import { subtituloDiagnostico, tituloDiagnostico } from '@/utils/diagnosticoTextos';
import { motivoRechazo, revisarFoto } from '@/utils/fotoDiagnostico';
import { tomarFotoPendiente } from '@/utils/fotoPendiente';
import { nombreCortoProductor } from '@/utils/opcionesSelect';
import { tienePermiso, usuarioGuardado } from '@/utils/permisos';

const route = useRoute();
const router = useRouter();
const toast = useToast();

const usuario = usuarioGuardado();
const puedeValidar = tienePermiso(usuario, 'validar_diagnosticos');

const paso = ref(1);
const inspecciones = ref([]);
const cargando = ref(true);
const errorPagina = ref('');
const elegida = ref(null);
const todas = ref(false);
const estadoCnn = ref({ cargando: true, disponible: false, texto: '' });

const archivo = ref(null);
const vistaPrevia = ref('');
const errorFoto = ref('');
const arrastrando = ref(false);
const entrada = ref(null);
const analizando = ref(false);
const rechazo = ref(null);
const resultado = ref(null);

// Primero las visitas del usuario; las de otros técnicos solo si lo pide (o si no tiene propias).
const propias = computed(() => inspecciones.value.filter((i) => Number(i.id_usuario) === Number(usuario.id)));
const hayDeOtros = computed(() => inspecciones.value.length > propias.value.length);
const visibles = computed(() => (todas.value || !propias.value.length ? inspecciones.value : propias.value));

async function cargar() {
  cargando.value = true;

  try {
    const [ins, cnn] = await Promise.all([
      inspeccionService.listar({ diagnostico_elegible: 1, per_page: 100 }),
      diagnosticoService.estadoCnn().catch(() => ({ data: null })),
    ]);

    inspecciones.value = normalizeList(ins.data);
    todas.value = !propias.value.length && inspecciones.value.length > 0;

    const pedida = inspecciones.value.find((i) => String(i.id) === String(route.query.inspeccion));

    if (pedida) elegida.value = pedida;

    // Foto que viene de la cámara guiada (B12): se salta al paso 2 con la foto ya puesta.
    const deCamara = route.query.foto === 'camara' ? tomarFotoPendiente(route.query.inspeccion) : null;

    if (pedida && deCamara) {
      paso.value = 2;
      await usarArchivo(deCamara);
    } else if (deCamara) {
      errorPagina.value = 'La visita de la foto ya no está lista para diagnosticar (puede tener otra foto esperando validación). Elige otra visita.';
    }

    const datos = cnn.data;
    const disponible = datos?.status === 'ready' && datos?.model_loaded === true;

    estadoCnn.value = { cargando: false, disponible, texto: disponible ? `IA lista${datos.model_version ? ` · ${datos.model_version}` : ''}` : 'IA no disponible' };
  } catch (e) {
    errorPagina.value = obtenerMensajeError(e, 'No se pudieron cargar tus visitas. Revisa tu conexión e intenta de nuevo.');
    estadoCnn.value = { cargando: false, disponible: false, texto: '' };
  } finally {
    cargando.value = false;
  }
}

onMounted(cargar);

async function usarArchivo(f) {
  errorFoto.value = '';

  const problema = await revisarFoto(f);

  if (problema) {
    quitarFoto();
    errorFoto.value = problema;
    return;
  }

  if (vistaPrevia.value) URL.revokeObjectURL(vistaPrevia.value);
  archivo.value = f;
  vistaPrevia.value = URL.createObjectURL(f);
}

function alElegir(e) {
  const f = e.target.files?.[0];

  if (f) usarArchivo(f);
}

function alSoltar(e) {
  arrastrando.value = false;

  const f = e.dataTransfer?.files?.[0];

  if (f) usarArchivo(f);
}

function quitarFoto() {
  archivo.value = null;

  if (vistaPrevia.value) URL.revokeObjectURL(vistaPrevia.value);
  vistaPrevia.value = '';

  if (entrada.value) entrada.value.value = '';
}

onBeforeUnmount(() => {
  if (vistaPrevia.value) URL.revokeObjectURL(vistaPrevia.value);
});

async function analizar() {
  if (analizando.value || !archivo.value || !elegida.value) return;

  analizando.value = true;
  rechazo.value = null;
  errorFoto.value = '';

  const fd = new FormData();

  fd.append('id_inspeccion', elegida.value.id);
  fd.append('fotografia', archivo.value);

  try {
    const { data } = await diagnosticoService.crear(fd);

    try {
      resultado.value = (await diagnosticoService.obtener(data.id)).data;
    } catch {
      resultado.value = data;
    }

    paso.value = 3;
  } catch (e) {
    const motivo = e?.response?.data?.motivo;

    if (motivo?.codigo) {
      rechazo.value = { codigo: motivo.codigo, consejo: motivo.consejo, mensaje: e.response.data.message };
      paso.value = 3;
    } else {
      const errores = e?.response?.data?.errors;

      errorFoto.value = errores ? Object.values(errores).flat()[0] : obtenerMensajeError(e, 'No se pudo analizar la foto. Intenta de nuevo.');
    }
  } finally {
    analizando.value = false;
  }
}

function otraFoto() {
  rechazo.value = null;
  quitarFoto();
  paso.value = 2;
}

function enviar() {
  toast.exito('Diagnóstico enviado a validación', puedeValidar ? { texto: 'Ver cola', to: '/dashboard/diagnosticos/validar' } : null);
  router.push({ path: '/dashboard/diagnosticos', query: { estado: 'Pendiente' } });
}

async function reiniciar() {
  rechazo.value = null;
  resultado.value = null;
  elegida.value = null;
  quitarFoto();
  paso.value = 1;
  await cargar();
}
</script>

<style scoped>
.nd__pasos {
  margin-bottom: 18px;
}

.nd__cnn {
  display: flex;
  align-items: center;
  gap: 10px;
  margin: 0 0 16px;
  padding: 12px 14px;
  border-radius: 14px;
  background: var(--f-fef2f2);
  color: var(--t-b91c1c);
  font-weight: 600;
}

.nd__titulo {
  margin: 0 0 4px;
  font-size: 20px;
  font-weight: 800;
}

.nd__texto {
  margin: 0 0 16px;
  color: var(--t-4a6070);
  font-size: 14px;
}

.nd__tarjetas {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(280px, 100%), 1fr));
  gap: 14px;
}

.nd__esqueleto {
  height: 150px;
  border-radius: 18px;
  background: var(--f-eef2f6);
}

.nd__insp {
  display: grid;
  gap: 6px;
  padding: 16px;
  border: 2px solid transparent;
  border-radius: 18px;
  background: var(--f-fff);
  box-shadow: var(--s-5);
  font-family: inherit;
  text-align: left;
  cursor: pointer;
}

.nd__insp:hover {
  border-color: var(--b-a8e6c6);
}

.nd__insp.is-elegida {
  border-color: var(--b-1a5c3e);
  background: var(--f-edfaf4);
}

.nd__insp-cabeza {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 8px;
}

.nd__insp-cabeza strong {
  font-size: 16px;
}

.nd__insp-sec {
  font-size: 13px;
  color: var(--t-4a6070);
}

.nd__insp-tec {
  font-size: 12px;
  font-weight: 700;
  color: var(--t-1d4ed8);
}

.nd__todas {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin-top: 14px;
  font-size: 14px;
}

.nd__pie {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 20px;
}

.nd__foto {
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
  gap: 16px;
}

.nd__zona {
  position: relative;
  display: grid;
  place-items: center;
  height: 300px;
  border: 2px dashed var(--b-3da87a);
  border-radius: 20px;
  background: var(--f-edfaf4);
  overflow: hidden;
  cursor: pointer;
}

.nd__zona.is-arrastrando {
  border-style: solid;
  background: var(--f-d1fae5);
}

.nd__zona:focus-within {
  outline: 3px solid var(--b-2563eb);
  outline-offset: 2px;
}

.nd__zona img {
  width: 100%;
  height: 100%;
  object-fit: contain;
  background: var(--f-0f172a);
}

.nd__archivo {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
}

.nd__zona-texto {
  display: grid;
  justify-items: center;
  gap: 6px;
  padding: 16px;
  text-align: center;
  color: var(--t-0d3d2b);
}

.nd__zona-texto i {
  font-size: 40px;
}

.nd__zona-texto small {
  color: var(--t-4a6070);
}

.nd__consejos {
  padding: 18px;
  background: var(--f-fff);
  border-radius: 20px;
}

.nd__consejos h3 {
  margin: 0 0 12px;
  font-size: 16px;
}

.nd__consejos ul {
  display: grid;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
  font-size: 14px;
}

.nd__consejos li {
  display: flex;
  gap: 8px;
}

.nd__consejos .is-si i {
  color: var(--t-2e7d5a);
}

.nd__consejos .is-no i {
  color: var(--t-b91c1c);
}

.nd__error {
  margin: 14px 0 0;
  padding: 12px 14px;
  border-radius: 12px;
  background: var(--f-fef2f2);
  color: var(--t-b91c1c);
  font-weight: 600;
}

.nd__rechazo {
  display: grid;
  justify-items: center;
  gap: 10px;
  max-width: 640px;
  margin: 0 auto;
  padding: 32px 24px;
  background: var(--f-fff);
  border-radius: 22px;
  text-align: center;
}

.nd__rechazo > i {
  display: grid;
  place-items: center;
  width: 72px;
  height: 72px;
  border-radius: 999px;
  background: var(--f-fffbeb);
  color: var(--t-d97706);
  font-size: 36px;
}

.nd__rechazo h2 {
  margin: 0;
  font-size: 24px;
  font-weight: 800;
}

.nd__rechazo p {
  margin: 0;
  font-size: 15px;
  color: var(--t-4a6070);
}

.nd__consejo {
  display: flex;
  gap: 8px;
  padding: 12px 14px;
  border-radius: 14px;
  background: var(--f-edfaf4);
  color: var(--t-0d3d2b) !important;
  text-align: left;
}

.nd__nota {
  font-size: 13px !important;
}

.nd__resultado {
  display: grid;
  grid-template-columns: minmax(0, 3fr) minmax(0, 2fr);
  gap: 20px;
  align-items: start;
}

.nd__derecha {
  display: grid;
  gap: 16px;
}

.nd__envio {
  display: grid;
  gap: 10px;
  padding: 18px;
  background: var(--f-fff);
  border-radius: 20px;
}

.nd__envio h3 {
  margin: 0;
  font-size: 17px;
}

.nd__envio p,
.nd__envio small {
  margin: 0;
  font-size: 13px;
  color: var(--t-4a6070);
}

@media (max-width: 1023px) {
  .nd__foto,
  .nd__resultado {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
