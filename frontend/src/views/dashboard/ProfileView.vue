<template>
  <div class="pagina pf">
    <PageHeader titulo="Mi perfil" :migas="[{ texto: 'Mi perfil' }]" resumen="Tus datos, tu contraseña y el inicio de sesión con rostro." />

    <p v-if="error" class="pf__error" role="alert">
      <i class="ti ti-alert-circle" aria-hidden="true"></i>{{ error }}
      <BaseButton variante="fantasma" icono="ti-refresh" @click="cargar">Reintentar</BaseButton>
    </p>

    <div v-if="cargando" class="pf__esq" aria-busy="true"><span class="pf__sr">Cargando perfil…</span></div>

    <div v-else-if="user" class="pf__grid">
      <!-- TARJETA -->
      <section class="pf__tarjeta pf__cab">
        <span class="pf__avatar" aria-hidden="true">{{ iniciales }}</span>
        <div class="pf__quien">
          <h2>{{ nombre }}</h2>
          <p>{{ user.email }}</p>
          <span class="pf__chips">
            <StatusBadge :texto="user.rol?.nombre || 'Sin rol'" tono="gris" />
            <StatusBadge :texto="user.activo ? 'Cuenta activa' : 'Cuenta inactiva'" :tono="user.activo ? 'verde' : 'rojo'" />
          </span>
        </div>
      </section>

      <div class="pf__col">
      <!-- TEMA -->
      <section class="pf__tarjeta" aria-labelledby="pf-tema">
        <h2 id="pf-tema">Apariencia</h2>
        <p class="pf__nota">Claro, oscuro o el que use tu equipo. Se guarda en este navegador.</p>
        <SelectorTema />
      </section>

      <!-- DATOS -->
      <section class="pf__tarjeta" aria-labelledby="pf-datos">
        <h2 id="pf-datos">Datos personales</h2>
        <dl class="pf__datos">
          <div><dt>Nombre completo</dt><dd>{{ nombre }}</dd></div>
          <div><dt>Carnet de identidad</dt><dd>{{ [user.ci, user.ci_extension].filter(Boolean).join(' ') || 'Sin dato' }}</dd></div>
          <div><dt>Celular</dt><dd>{{ user.celular || 'Sin dato' }}</dd></div>
          <div><dt>Cargo</dt><dd>{{ user.cargo || 'Sin dato' }}</dd></div>
          <div><dt>Área o unidad</dt><dd>{{ user.area || 'Sin dato' }}</dd></div>
          <div><dt>Oficina regional</dt><dd>{{ user.oficina_regional || 'Sin dato' }}</dd></div>
        </dl>
        <p class="pf__nota"><i class="ti ti-info-circle" aria-hidden="true"></i>Para corregir estos datos o tu rol, pídeselo a un administrador.</p>
      </section>

      <!-- ROSTRO -->
      <section class="pf__tarjeta" aria-labelledby="pf-rostro">
        <h2 id="pf-rostro">Inicio con rostro</h2>
        <div class="pf__rostro">
          <img v-if="user.face_photo" :src="user.face_photo" alt="Tu foto de rostro registrada" class="pf__foto" />
          <span v-else class="pf__foto pf__foto--vacia" aria-hidden="true"><i class="ti ti-face-id"></i></span>
          <div>
            <StatusBadge :texto="user.tiene_rostro ? 'Registrado' : 'Sin registrar'" :tono="user.tiene_rostro ? 'verde' : 'ambar'" />
            <p class="pf__texto">
              {{ user.tiene_rostro
                ? 'Después de tu correo y contraseña puedes verificar con tu rostro en lugar del código OTP.'
                : 'Regístralo para entrar sin esperar el código OTP. El código seguirá disponible como alternativa.' }}
            </p>
          </div>
        </div>
        <p class="pf__nota"><i class="ti ti-shield-lock" aria-hidden="true"></i>Se guarda una descripción numérica del rostro, no se comparte y nunca se muestra la distancia de comparación.</p>
        <div class="pf__acciones">
          <BaseButton :variante="user.tiene_rostro ? 'secundario' : 'primario'" icono="ti-camera" :cargando="guardandoRostro" :disabled="guardandoRostro" @click="camara = true">
            {{ user.tiene_rostro ? 'Actualizar rostro' : 'Registrar rostro' }}
          </BaseButton>
        </div>
      </section>
      </div>

      <!-- CONTRASEÑA -->
      <section class="pf__tarjeta" aria-labelledby="pf-clave">
        <h2 id="pf-clave">Cambiar contraseña</h2>
        <form class="pf__form" novalidate @submit.prevent="cambiarContrasena">
          <BaseInput v-model="clave.actual" etiqueta="Contraseña actual" obligatorio type="password" autocomplete="current-password" :maxlength="72" :error="errClave('password_actual')" :mostrar-errores="intentoClave" />
          <BaseInput v-model="clave.nueva" etiqueta="Contraseña nueva" obligatorio type="password" autocomplete="new-password" :maxlength="72" :error="errClave('password')" :mostrar-errores="intentoClave" />
          <RequisitosContrasena :valor="clave.nueva" />
          <BaseInput v-model="clave.confirmacion" etiqueta="Repite la contraseña nueva" obligatorio type="password" autocomplete="new-password" :maxlength="72" :error="errClave('password_confirmation')" :mostrar-errores="intentoClave" />
          <p class="pf__nota">Al cambiarla se cierran tus sesiones en otros equipos.</p>
          <div class="pf__acciones">
            <BaseButton type="submit" icono="ti-lock" :cargando="guardandoClave" :disabled="guardandoClave">Cambiar contraseña</BaseButton>
          </div>
        </form>
      </section>

    </div>

    <FaceCaptureModal v-if="camara" @captured="guardarRostro" @close="camara = false" />
  </div>
</template>

<script setup>
import SelectorTema from '@/components/ui/SelectorTema.vue';
import { computed, defineAsyncComponent, onMounted, reactive, ref, watch } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import RequisitosContrasena from '@/components/usuarios/RequisitosContrasena.vue';
import usuarioService from '@/services/modules/usuarioService';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { contrasenaCumple } from '@/utils/contrasena';

// La cámara y los modelos de reconocimiento solo se cargan al abrirla.
const FaceCaptureModal = defineAsyncComponent(() => import('@/components/FaceCaptureModal.vue'));

const toast = useToast();
const user = ref(null);
const cargando = ref(true);
const error = ref('');

const clave = reactive({ actual: '', nueva: '', confirmacion: '' });
const intentoClave = ref(false);
const guardandoClave = ref(false);
const servidorClave = reactive({});

const camara = ref(false);
const guardandoRostro = ref(false);

const nombre = computed(() => [user.value?.name, user.value?.paterno, user.value?.materno].filter(Boolean).join(' '));
const iniciales = computed(() => ((user.value?.name?.[0] || '') + (user.value?.paterno?.[0] || '')).toUpperCase() || '?');

// Mismas reglas que PerfilController@contrasena.
const erroresClave = computed(() => ({
  password_actual: clave.actual ? '' : 'Escribe tu contraseña actual.',
  password: !clave.nueva ? 'Escribe la contraseña nueva.' : !contrasenaCumple(clave.nueva) ? 'La contraseña nueva no cumple todos los requisitos.' : clave.nueva === clave.actual ? 'La contraseña nueva debe ser distinta de la actual.' : '',
  password_confirmation: !clave.confirmacion ? 'Repite la contraseña nueva.' : clave.confirmacion !== clave.nueva ? 'No coincide con la contraseña nueva.' : '',
}));
const errClave = (c) => servidorClave[c] || erroresClave.value[c];

watch(clave, () => {
  for (const k of Object.keys(servidorClave)) delete servidorClave[k];
});

async function cargar() {
  cargando.value = true;
  error.value = '';

  try {
    const { data } = await usuarioService.perfil();

    user.value = data;
  } catch (e) {
    error.value = obtenerMensajeError(e, 'No se pudo cargar tu perfil.');
  } finally {
    cargando.value = false;
  }
}

async function cambiarContrasena() {
  if (guardandoClave.value) return;

  intentoClave.value = true;

  if (Object.values(erroresClave.value).some(Boolean)) return;

  guardandoClave.value = true;

  try {
    const { data } = await usuarioService.cambiarContrasena({ password_actual: clave.actual, password: clave.nueva, password_confirmation: clave.confirmacion });

    toast.exito(data?.message || 'Contraseña actualizada.');
    Object.assign(clave, { actual: '', nueva: '', confirmacion: '' });
    intentoClave.value = false;
  } catch (e) {
    const lista = e?.response?.data?.errors || {};

    for (const [c, m] of Object.entries(lista)) servidorClave[c] = Array.isArray(m) ? m[0] : String(m);

    if (!Object.keys(lista).length) toast.error(obtenerMensajeError(e, 'No se pudo cambiar la contraseña.'));
  } finally {
    guardandoClave.value = false;
  }
}

async function guardarRostro({ photoBase64, descriptor }) {
  camara.value = false;
  guardandoRostro.value = true;

  try {
    const { data } = await usuarioService.registrarRostro({ descriptor, foto: photoBase64 });

    user.value = { ...user.value, tiene_rostro: true, face_photo: data?.face_photo ?? photoBase64 };
    toast.exito(data?.message || 'Rostro registrado.');
  } catch (e) {
    toast.error(obtenerMensajeError(e, 'No se pudo guardar el rostro. Intenta de nuevo.'));
  } finally {
    guardandoRostro.value = false;
  }
}

onMounted(cargar);
</script>

<style scoped>
.pf { display: grid; gap: 16px; }
.pf__grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; align-items: start; }
.pf__col { display: grid; gap: 16px; min-width: 0; }
.pf__tarjeta { background: var(--f-fff); border-radius: 20px; padding: 18px 20px; box-shadow: var(--s-44); display: grid; gap: 14px; min-width: 0; }
.pf__tarjeta h2 { margin: 0; font-size: 16px; font-weight: 800; color: var(--t-111827); }
.pf__cab { grid-column: 1 / -1; display: flex; align-items: center; gap: 18px; background: linear-gradient(120deg, var(--f-0d3d2b), var(--f-1a5c3e)); color: var(--t-fff); }
.pf__avatar { flex: 0 0 72px; width: 72px; height: 72px; border-radius: 50%; display: grid; place-items: center; background: var(--f-a8e6c6); color: var(--t-fijo-0d3d2b); font-size: 26px; font-weight: 800; }
.pf__quien { display: grid; gap: 4px; min-width: 0; }
.pf__quien h2 { color: var(--t-fff); font-size: 22px; overflow-wrap: anywhere; }
.pf__quien p { margin: 0; color: var(--t-d1fae5); overflow-wrap: anywhere; }
.pf__chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 4px; }
.pf__datos { margin: 0; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
.pf__datos dt { font-size: 12px; color: var(--t-4a6070); }
.pf__datos dd { margin: 2px 0 0; font-weight: 700; color: var(--t-111827); overflow-wrap: anywhere; }
.pf__form { display: grid; gap: 12px; }
.pf__acciones { display: flex; justify-content: flex-end; }
.pf__nota { margin: 0; display: flex; gap: 6px; align-items: flex-start; font-size: 13px; color: var(--t-4a6070); }
.pf__rostro { display: flex; gap: 14px; align-items: center; }
.pf__foto { flex: 0 0 84px; width: 84px; height: 84px; border-radius: 18px; object-fit: cover; }
.pf__foto--vacia { display: grid; place-items: center; background: var(--f-edfaf4); color: var(--t-1a5c3e); font-size: 36px; }
.pf__texto { margin: 6px 0 0; font-size: 14px; color: var(--t-111827); }
.pf__error { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0; padding: 10px 14px; border-radius: 14px; background: var(--f-fef2f2); color: var(--t-b91c1c); }
.pf__esq { height: 320px; border-radius: 20px; background: linear-gradient(90deg, var(--f-f1f5f3), var(--f-e7eeea), var(--f-f1f5f3)); background-size: 200% 100%; animation: pf-brillo 1.2s infinite; }
@keyframes pf-brillo { to { background-position: -200% 0; } }
.pf__sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
@media (max-width: 900px) {
  .pf__grid { grid-template-columns: minmax(0, 1fr); }
  .pf__datos { grid-template-columns: minmax(0, 1fr); }
}
</style>
