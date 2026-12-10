<template>
  <div class="cg">
    <header class="cg__cabeza">
      <button type="button" class="cg__volver" @click="volver"><i class="ti ti-arrow-left" aria-hidden="true"></i> Volver</button>
      <div class="cg__titulo">
        <strong>{{ nombreParcela || 'Cámara' }}</strong>
        <small v-if="inspeccion">{{ textoFoto }}</small>
      </div>
    </header>

    <p v-if="error" class="cg__aviso" role="alert">
      {{ error }}
      <button type="button" class="cg__enlace" @click="volver">Volver</button>
    </p>

    <!-- Vista previa de la foto tomada o elegida -->
    <section v-else-if="foto" class="cg__previa" aria-label="Foto tomada">
      <img :src="foto.url" alt="Foto de la hoja" />
      <ul class="cg__pildoras cg__pildoras--previa" aria-label="Calidad de la foto">
        <li v-for="p in foto.pildoras" :key="p.clave" :class="{ 'is-ok': p.ok }">
          <i :class="['ti', p.ok ? 'ti-check' : 'ti-alert-triangle']" aria-hidden="true"></i>{{ p.texto }}
        </li>
      </ul>
      <p v-if="foto.problema" class="cg__nota cg__nota--error" role="alert">{{ foto.problema }}</p>
      <p v-else-if="!foto.lista" class="cg__nota">La IA podría rechazarla. Si puedes, repítela siguiendo lo que dice en ámbar.</p>
      <div class="cg__acciones">
        <button type="button" class="cg__boton cg__boton--claro" @click="repetir"><i class="ti ti-refresh" aria-hidden="true"></i> Repetir</button>
        <button type="button" class="cg__boton" :disabled="Boolean(foto.problema)" @click="usar"><i class="ti ti-sparkles" aria-hidden="true"></i> Usar esta foto</button>
      </div>
    </section>

    <!-- Cámara en vivo -->
    <section v-else class="cg__visor" aria-label="Cámara">
      <video ref="video" class="cg__video" playsinline muted autoplay></video>

      <div v-if="!camaraLista" class="cg__sin-camara">
        <i class="ti ti-camera-off" aria-hidden="true"></i>
        <p v-if="sinCamara">{{ sinCamara }}</p>
        <p v-else>Abriendo la cámara…</p>
      </div>

      <div v-if="!sinCamara" class="cg__capa" aria-hidden="true">
        <ul v-if="camaraLista" class="cg__pildoras">
          <li v-for="p in pildoras" :key="p.clave" :class="{ 'is-ok': p.ok }">
            <i :class="['ti', p.ok ? 'ti-check' : 'ti-alert-triangle']"></i>{{ p.texto }}
          </li>
        </ul>
        <div ref="marco" class="cg__marco" :class="{ 'is-listo': camaraLista && calidadLista(pildoras) }"></div>
        <p class="cg__guia">Encaja una sola hoja dentro del marco</p>
      </div>
    </section>

    <footer v-if="!foto && !error" class="cg__pie">
      <label class="cg__galeria">
        <input type="file" accept="image/jpeg,image/png,image/webp" @change="alElegir" />
        <i class="ti ti-photo" aria-hidden="true"></i>
        <span>Galería</span>
      </label>
      <button type="button" class="cg__disparo" :disabled="!camaraLista || procesando" aria-label="Tomar foto" @click="capturar"><span></span></button>
      <label class="cg__galeria">
        <input type="file" accept="image/jpeg,image/png,image/webp" capture="environment" @change="alElegir" />
        <i class="ti ti-device-mobile" aria-hidden="true"></i>
        <span>Cámara del teléfono</span>
      </label>
    </footer>
  </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import inspeccionService from '@/services/modules/inspeccionService';
import diagnosticoService from '@/services/modules/diagnosticoService';
import { obtenerMensajeError } from '@/services/errorService';
import { calidadLista, medirCalidad, pildorasCalidad } from '@/utils/calidadFoto';
import { revisarFoto } from '@/utils/fotoDiagnostico';
import { guardarFotoPendiente } from '@/utils/fotoPendiente';

// Cámara guiada del técnico (B12). Mide nitidez, luz y tamaño de la hoja dentro del marco varias
// veces por segundo; la foto se recorta al marco y se entrega a «Nuevo diagnóstico» para analizarla.
// Si el navegador no permite la cámara en vivo (por ejemplo, sin https), quedan la galería y la
// cámara del teléfono, y la calidad se mide igual sobre la foto elegida.
const route = useRoute();
const router = useRouter();
const id = route.params.inspeccion;

const video = ref(null);
const marco = ref(null);
const inspeccion = ref(null);
const fotosPrevias = ref(0);
const error = ref('');
const sinCamara = ref('');
const camaraLista = ref(false);
const procesando = ref(false);
const pildoras = ref(pildorasCalidad({ brillo: 0, nitidez: 0, hoja: 0 }));
const foto = ref(null);

let flujo = null;
let temporizador = null;
const lienzo = document.createElement('canvas');
const ANCHO_MEDIDA = 240;

const nombreParcela = computed(() => inspeccion.value?.parcela?.nombre_visible || inspeccion.value?.parcela?.codigo_parcela || '');
const textoFoto = computed(() => {
  const n = fotosPrevias.value + 1;

  return n <= 3 ? `Foto ${n} de 3 sugeridas` : `Foto ${n}`;
});

onMounted(async () => {
  try {
    const { data } = await inspeccionService.obtener(id);

    inspeccion.value = data?.data || data;

    // Mismas condiciones que el backend para aceptar un diagnóstico (diagnostico_elegible).
    const v = inspeccion.value;

    if (!['En_proceso', 'Completada'].includes(v?.estado)) {
      error.value = 'Esta visita no está en curso. Empieza la visita desde «Hoy» para tomar la foto.';
      return;
    }

    if (v.tipo_inspeccion !== 'Cultivo' || !v.id_cultivo || (v.cultivo && v.cultivo.estado !== 'Activo')) {
      error.value = 'Esta visita no tiene un cultivo activo: no se puede diagnosticar con foto.';
      return;
    }

    const [todas, pendientes] = await Promise.all([
      diagnosticoService.listar({ id_inspeccion: id, per_page: 1 }).catch(() => null),
      diagnosticoService.listar({ id_inspeccion: id, estado_validacion: 'Pendiente', per_page: 1 }).catch(() => null),
    ]);
    const total = (r) => Number(r?.data?.total ?? r?.data?.meta?.total ?? 0);

    fotosPrevias.value = total(todas);

    if (total(pendientes) > 0) {
      error.value = 'Esta visita ya tiene una foto esperando validación del agrónomo. Cuando la validen podrás tomar otra.';
      return;
    }
  } catch (e) {
    error.value = obtenerMensajeError(e, 'No se pudo abrir la visita. Revisa tu conexión e intenta de nuevo.');
    return;
  }

  await abrirCamara();
});

async function abrirCamara() {
  if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
    sinCamara.value = 'Este navegador no permite la cámara en vivo aquí (necesita https). Usa «Cámara del teléfono» o «Galería»: la calidad se revisa igual.';
    return;
  }

  try {
    flujo = await navigator.mediaDevices.getUserMedia({
      audio: false,
      video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } },
    });
    await nextTick();
    video.value.srcObject = flujo;
    await video.value.play().catch(() => {});
    camaraLista.value = true;
    temporizador = setInterval(medir, 400);
  } catch {
    sinCamara.value = 'No se pudo abrir la cámara (permiso negado o en uso). Usa «Cámara del teléfono» o «Galería».';
  }
}

function cerrarCamara() {
  clearInterval(temporizador);
  temporizador = null;
  flujo?.getTracks().forEach((t) => t.stop());
  flujo = null;
  camaraLista.value = false;
}

onBeforeUnmount(() => {
  cerrarCamara();

  if (foto.value?.url) URL.revokeObjectURL(foto.value.url);
});

// Rectángulo del marco en píxeles del video (el video se muestra con object-fit: cover).
function regionDelMarco() {
  const v = video.value;
  const m = marco.value;

  if (!v || !m || !v.videoWidth) return null;

  const cv = v.getBoundingClientRect();
  const cm = m.getBoundingClientRect();
  const escala = Math.max(cv.width / v.videoWidth, cv.height / v.videoHeight);
  const dx = (cv.width - v.videoWidth * escala) / 2;
  const dy = (cv.height - v.videoHeight * escala) / 2;
  const x = Math.max(0, (cm.left - cv.left - dx) / escala);
  const y = Math.max(0, (cm.top - cv.top - dy) / escala);

  return {
    x,
    y,
    ancho: Math.min(v.videoWidth - x, cm.width / escala),
    alto: Math.min(v.videoHeight - y, cm.height / escala),
  };
}

function medirFuente(fuente, sx, sy, sw, sh) {
  const ancho = ANCHO_MEDIDA;
  const alto = Math.max(1, Math.round((sh / sw) * ancho));
  const ctx = lienzo.getContext('2d', { willReadFrequently: true });

  lienzo.width = ancho;
  lienzo.height = alto;
  ctx.drawImage(fuente, sx, sy, sw, sh, 0, 0, ancho, alto);

  return medirCalidad(ctx.getImageData(0, 0, ancho, alto).data, ancho, alto);
}

function medir() {
  const r = regionDelMarco();

  if (!r || r.ancho < 10 || r.alto < 10) return;

  pildoras.value = pildorasCalidad(medirFuente(video.value, r.x, r.y, r.ancho, r.alto));
}

async function prepararFoto(archivo, medida) {
  const pild = pildorasCalidad(medida);
  const problema = await revisarFoto(archivo);

  if (foto.value?.url) URL.revokeObjectURL(foto.value.url);
  foto.value = { archivo, url: URL.createObjectURL(archivo), pildoras: pild, lista: calidadLista(pild), problema };
}

async function capturar() {
  const r = regionDelMarco();

  if (!r || procesando.value) return;

  procesando.value = true;

  try {
    const medida = medirFuente(video.value, r.x, r.y, r.ancho, r.alto);
    // Recorte del marco a resolución completa (lado mayor hasta 1600 px).
    const escala = Math.min(1, 1600 / Math.max(r.ancho, r.alto));
    const c = document.createElement('canvas');

    c.width = Math.round(r.ancho * escala);
    c.height = Math.round(r.alto * escala);
    c.getContext('2d').drawImage(video.value, r.x, r.y, r.ancho, r.alto, 0, 0, c.width, c.height);

    const blob = await new Promise((ok) => c.toBlob(ok, 'image/jpeg', 0.92));

    if (!blob) throw new Error('sin imagen');

    cerrarCamara();
    await prepararFoto(new File([blob], `hoja-${id}.jpg`, { type: 'image/jpeg' }), medida);
  } catch {
    sinCamara.value = 'No se pudo tomar la foto. Intenta de nuevo o usa «Cámara del teléfono».';
  } finally {
    procesando.value = false;
  }
}

async function alElegir(evento) {
  const archivo = evento.target.files?.[0];

  evento.target.value = '';

  if (!archivo) return;

  procesando.value = true;

  try {
    const url = URL.createObjectURL(archivo);
    const img = new Image();

    await new Promise((ok, mal) => {
      img.onload = ok;
      img.onerror = mal;
      img.src = url;
    }).finally(() => URL.revokeObjectURL(url));

    const medida = medirFuente(img, 0, 0, img.naturalWidth, img.naturalHeight);

    cerrarCamara();
    await prepararFoto(archivo, medida);
  } catch {
    if (foto.value?.url) URL.revokeObjectURL(foto.value.url);
    foto.value = {
      archivo,
      url: '',
      pildoras: [],
      lista: false,
      problema: 'No se pudo leer la imagen: el archivo puede estar dañado. Elige otra fotografía.',
    };
  } finally {
    procesando.value = false;
  }
}

async function repetir() {
  if (foto.value?.url) URL.revokeObjectURL(foto.value.url);
  foto.value = null;
  sinCamara.value = '';
  pildoras.value = pildorasCalidad({ brillo: 0, nitidez: 0, hoja: 0 });
  await nextTick();
  await abrirCamara();
}

function usar() {
  if (!foto.value?.archivo || foto.value.problema) return;

  guardarFotoPendiente(id, foto.value.archivo);
  router.push({ name: 'nuevo-diagnostico', query: { inspeccion: id, foto: 'camara' } });
}

function volver() {
  if (window.history.state?.back) router.back();
  else router.push('/dashboard');
}
</script>

<style scoped>
.cg {
  position: fixed;
  inset: 0;
  display: grid;
  grid-template-rows: auto 1fr auto;
  background: var(--f-07130d);
  color: var(--t-fff);
  font-family: inherit;
}

.cg__cabeza {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 14px;
  background: var(--f-rgb-13-61-43-0_9);
  z-index: 2;
}

.cg__volver {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 44px;
  padding: 0 12px;
  border: 0;
  border-radius: 12px;
  background: var(--f-rgb-255-255-255-0_12);
  color: var(--t-fff);
  font: inherit;
  font-weight: 700;
  cursor: pointer;
}

.cg__titulo {
  display: grid;
  min-width: 0;
}

.cg__titulo strong {
  overflow: hidden;
  font-size: 16px;
  white-space: nowrap;
  text-overflow: ellipsis;
}

.cg__titulo small {
  color: var(--t-a8e6c6);
  font-size: 13px;
}

.cg__visor,
.cg__previa {
  position: relative;
  min-height: 0;
  overflow: hidden;
}

.cg__video {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.cg__sin-camara {
  position: absolute;
  inset: 0;
  display: grid;
  place-content: center;
  justify-items: center;
  gap: 10px;
  padding: 24px;
  text-align: center;
  color: var(--t-d1e7dc);
}

.cg__sin-camara i {
  font-size: 40px;
}

.cg__sin-camara p {
  max-width: 320px;
  margin: 0;
  font-size: 14px;
}

.cg__capa {
  position: absolute;
  inset: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 14px;
  pointer-events: none;
}

.cg__marco {
  width: min(270px, 76vw);
  height: min(330px, 46vh);
  border: 3px solid var(--b-rgb-255-255-255-0_9);
  border-radius: 22px;
  box-shadow: 0 0 0 200vmax rgba(0, 0, 0, 0.55);
  transition: border-color 0.2s;
}

.cg__marco.is-listo {
  border-color: var(--b-a8e6c6);
}

.cg__guia {
  position: relative;
  margin: 0;
  font-size: 15px;
  font-weight: 700;
  text-shadow: 0 1px 3px rgba(0, 0, 0, 0.6);
}

.cg__pildoras {
  position: relative;
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 6px;
  margin: 0;
  padding: 0 12px;
  list-style: none;
}

.cg__pildoras li {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 6px 11px;
  border-radius: 999px;
  background: var(--f-d97706);
  color: var(--t-fff);
  font-size: 13px;
  font-weight: 700;
}

.cg__pildoras li.is-ok {
  background: var(--f-1a5c3e);
}

.cg__pie {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
  align-items: center;
  gap: 8px;
  padding: 14px 16px calc(18px + env(safe-area-inset-bottom));
  background: var(--f-07130d);
}

.cg__galeria {
  position: relative;
  display: grid;
  justify-items: center;
  gap: 4px;
  min-height: 54px;
  padding: 6px;
  border-radius: 14px;
  color: var(--t-d1e7dc);
  font-size: 12px;
  font-weight: 600;
  text-align: center;
  cursor: pointer;
}

.cg__galeria i {
  font-size: 24px;
}

.cg__galeria input {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
}

.cg__galeria:focus-within {
  outline: 2px solid var(--b-a8e6c6);
}

.cg__disparo {
  display: grid;
  place-items: center;
  width: 80px;
  height: 80px;
  padding: 0;
  border: 4px solid var(--b-fff);
  border-radius: 50%;
  background: transparent;
  cursor: pointer;
}

.cg__disparo span {
  width: 62px;
  height: 62px;
  border-radius: 50%;
  background: var(--f-fff);
}

.cg__disparo:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

.cg__previa {
  display: grid;
  grid-template-rows: 1fr auto auto auto;
  gap: 12px;
  padding: 14px 16px calc(18px + env(safe-area-inset-bottom));
}

.cg__previa img {
  width: 100%;
  height: 100%;
  min-height: 0;
  border-radius: 18px;
  object-fit: contain;
  background: var(--f-000);
}

.cg__pildoras--previa {
  padding: 0;
}

.cg__nota {
  margin: 0;
  color: var(--t-fde68a);
  font-size: 14px;
  text-align: center;
}

.cg__nota--error {
  color: var(--t-fecaca);
}

.cg__acciones {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  gap: 10px;
}

.cg__boton {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  min-height: 54px;
  border: 0;
  border-radius: 14px;
  background: var(--f-1a5c3e);
  color: var(--t-fff);
  font: inherit;
  font-size: 16px;
  font-weight: 700;
  cursor: pointer;
}

.cg__boton--claro {
  background: var(--f-rgb-255-255-255-0_14);
}

.cg__boton:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.cg__aviso {
  display: grid;
  gap: 14px;
  justify-items: center;
  align-self: center;
  margin: 24px;
  padding: 20px;
  border-radius: 18px;
  background: var(--f-rgb-255-255-255-0_08);
  text-align: center;
}

.cg__enlace {
  min-height: 44px;
  padding: 0 18px;
  border: 0;
  border-radius: 12px;
  background: var(--f-1a5c3e);
  color: var(--t-fff);
  font: inherit;
  font-weight: 700;
}

@media (min-width: 768px) {
  .cg__previa img {
    max-height: 60vh;
  }
}
</style>
