<template>
  <section class="dvf" aria-label="Tu validación">
    <div class="dvf__cabeza">
      <h3>Tu validación</h3>
      <div class="dvf__modos" role="tablist" aria-label="Qué vas a hacer">
        <button v-for="m in MODOS" :key="m.valor" type="button" role="tab" :aria-selected="modo === m.valor" :class="[`is-${m.valor}`, { 'is-activo': modo === m.valor }]" @click="cambiarModo(m.valor)">
          {{ m.etiqueta }} <kbd>{{ m.tecla }}</kbd>
        </button>
      </div>
    </div>

    <p v-if="errorGeneral" class="dvf__error" role="alert">{{ errorGeneral }}</p>

    <template v-if="modo === 'rechazar'">
      <BaseInput
        ref="campoMotivo"
        v-model="motivo"
        etiqueta="Motivo del rechazo"
        obligatorio
        multilinea
        :filas="3"
        maxlength="1000"
        placeholder="Ej.: foto desenfocada, no es una hoja de papa, hoja tapada por la mano…"
        ayuda="Mínimo 10 caracteres. Una foto rechazada no genera alerta ni entra al dataset."
        :error="mensaje('observaciones_validacion')"
        :mostrar-errores="intento"
      />
    </template>

    <template v-else>
      <div v-if="modo === 'corregir'" ref="campoEnfermedad">
        <BaseSelect
          v-model="idEnfermedad"
          etiqueta="Enfermedad correcta"
          obligatorio
          placeholder="Busca la enfermedad que realmente tiene"
          :opciones="opcionesEnfermedad"
          :error="mensaje('id_enfermedad')"
          :mostrar-errores="intento"
        />
      </div>

      <BaseInput
        v-model="pct"
        etiqueta="Plantas afectadas"
        obligatorio
        unidad="%"
        inputmode="decimal"
        placeholder="Ej.: 15"
        ayuda="Estimación en la parcela, de 0 a 100."
        :error="mensaje('pct_plantas_afectadas')"
        :mostrar-errores="intento"
        @update:model-value="alCambiarPct"
      />

      <div>
        <BaseRadioCards v-model="severidad" etiqueta="Severidad observada" obligatorio :opciones="opcionesSeveridad" :columnas="3" :error="mensaje('nivel_severidad')" :mostrar-errores="intento" @update:model-value="severidadElegida = true" />
        <button v-if="!otras" type="button" class="dvf__enlace" @click="otras = true">Otra severidad (sin afección o muy severa)</button>
      </div>

      <div class="dvf__aviso" :class="previa?.genera_alerta || previa?.reabre ? 'is-alerta' : 'is-neutro'" aria-live="polite">
        <i :class="['ti', previa?.genera_alerta || previa?.reabre ? 'ti-bell-ringing' : 'ti-info-circle']" aria-hidden="true"></i>
        <p>{{ textoPrevia }}</p>
      </div>
    </template>

    <BaseInput v-if="modo !== 'rechazar'" v-model="observaciones" etiqueta="Observaciones" multilinea :filas="2" maxlength="1000" placeholder="Opcional: lo que viste en campo." />

    <div class="dvf__acciones">
      <BaseButton v-if="modo === 'confirmar'" icono="ti-circle-check" :cargando="guardando" texto-cargando="Guardando…" @click="enviar">
        Confirmar {{ diagnostico.enfermedad?.nombre_comun || 'diagnóstico' }} <kbd>1</kbd>
      </BaseButton>
      <BaseButton v-else-if="modo === 'corregir'" icono="ti-edit" :cargando="guardando" texto-cargando="Guardando…" @click="enviar">
        {{ enfermedadElegida ? `Corregir a ${enfermedadElegida.nombre_comun}` : 'Guardar corrección' }}
      </BaseButton>
      <BaseButton v-else variante="peligro" icono="ti-circle-x" :cargando="guardando" texto-cargando="Guardando…" @click="enviar">Rechazar foto</BaseButton>
    </div>
    <p class="dvf__atajos">Atajos: <kbd>1</kbd> confirmar · <kbd>2</kbd> corregir · <kbd>3</kbd> rechazar (no funcionan mientras escribes en un campo).</p>
  </section>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import BaseRadioCards from '@/components/ui/BaseRadioCards.vue';
import api from '@/services/api';
import { fecha, numero } from '@/utils/formato';
import { opcionEnfermedad } from '@/utils/opcionesSelect';
import { SEVERIDADES_OTRAS, SEVERIDADES_PRINCIPALES, severidadPorPorcentaje } from '@/utils/diagnostico';

// Validación del agrónomo. Mismas reglas que ValidarDiagnosticoRequest; el aviso de la alerta sale
// de GET /diagnosticos/{id}/vista-previa-alerta (no guarda nada).
const props = defineProps({
  diagnostico: { type: Object, required: true },
  enfermedades: { type: Array, default: () => [] },
  guardando: { type: Boolean, default: false },
  erroresServidor: { type: Object, default: () => ({}) },
  errorGeneral: { type: String, default: '' },
});

const emit = defineEmits(['validar']);

const MODOS = [
  { valor: 'confirmar', etiqueta: 'Confirmar', tecla: '1' },
  { valor: 'corregir', etiqueta: 'Corregir', tecla: '2' },
  { valor: 'rechazar', etiqueta: 'Rechazar', tecla: '3' },
];
const ESTADO = { confirmar: 'Confirmado', corregir: 'Corregido', rechazar: 'Rechazado' };

const modo = ref('confirmar');
const severidad = ref(null);
const severidadElegida = ref(false);
const otras = ref(false);
const pct = ref('');
const idEnfermedad = ref(null);
const motivo = ref('');
const observaciones = ref('');
const intento = ref(false);
const errores = ref({});
const previa = ref(null);
const campoMotivo = ref(null);
const campoEnfermedad = ref(null);

const opcionesSeveridad = computed(() => (otras.value ? [...SEVERIDADES_PRINCIPALES, ...SEVERIDADES_OTRAS] : SEVERIDADES_PRINCIPALES));
const opcionesEnfermedad = computed(() => props.enfermedades.filter((e) => e.activo !== false && e.id !== props.diagnostico.id_enfermedad).map(opcionEnfermedad));
const enfermedadElegida = computed(() => props.enfermedades.find((e) => e.id === idEnfermedad.value) || null);

const mensaje = (campo) => errores.value[campo] || props.erroresServidor?.[campo] || '';

function reiniciar() {
  const d = props.diagnostico;
  const inicial = d.inspeccion?.pct_plantas_afectadas;

  modo.value = 'confirmar';
  pct.value = inicial !== null && inicial !== undefined ? String(Number(inicial)) : '';
  severidad.value = d.nivel_severidad || severidadPorPorcentaje(pct.value);
  severidadElegida.value = Boolean(d.nivel_severidad);
  otras.value = ['Sin_afeccion', 'Muy_severa'].includes(severidad.value);
  idEnfermedad.value = null;
  motivo.value = '';
  observaciones.value = '';
  intento.value = false;
  errores.value = {};
  previa.value = null;
}

watch(() => props.diagnostico.id, reiniciar, { immediate: true });

function alCambiarPct(v) {
  if (!severidadElegida.value) severidad.value = severidadPorPorcentaje(String(v).replace(',', '.')) ?? severidad.value;
}

async function cambiarModo(m) {
  modo.value = m;
  errores.value = {};
  intento.value = false;
  await nextTick();

  if (m === 'rechazar') campoMotivo.value?.$el?.querySelector('textarea')?.focus();
  if (m === 'corregir') campoEnfermedad.value?.querySelector('.ui-sel__caja input, .ui-sel__caja button, .ui-sel__caja [tabindex]')?.focus();
}

const aNumero = (v) => {
  const t = String(v ?? '').trim().replace(',', '.');

  return t === '' ? null : Number(t);
};

function validar() {
  const e = {};

  if (modo.value === 'rechazar') {
    const t = motivo.value.trim();

    if (!t) e.observaciones_validacion = 'Escribe el motivo del rechazo (por ejemplo «foto desenfocada» o «no es una hoja de papa»).';
    else if (t.length < 10) e.observaciones_validacion = 'Explica el motivo del rechazo con al menos 10 caracteres.';
  } else {
    const n = aNumero(pct.value);

    if (n === null) e.pct_plantas_afectadas = 'Escribe el porcentaje estimado de plantas afectadas.';
    else if (!Number.isFinite(n) || n < 0 || n > 100) e.pct_plantas_afectadas = 'El porcentaje de plantas afectadas debe estar entre 0 y 100.';

    if (!severidad.value) e.nivel_severidad = 'Elige la severidad observada.';
    if (modo.value === 'corregir' && !idEnfermedad.value) e.id_enfermedad = 'Elige la enfermedad correcta.';
  }

  errores.value = e;

  return !Object.keys(e).length;
}

function enviar() {
  if (props.guardando) return;

  intento.value = true;

  if (!validar()) return;

  emit('validar', modo.value === 'rechazar'
    ? { estado_validacion: 'Rechazado', observaciones_validacion: motivo.value.trim() }
    : {
        estado_validacion: ESTADO[modo.value],
        ...(modo.value === 'corregir' ? { id_enfermedad: idEnfermedad.value } : {}),
        nivel_severidad: severidad.value,
        pct_plantas_afectadas: aNumero(pct.value),
        observaciones_validacion: observaciones.value.trim() || null,
      });
}

watch([motivo, pct, severidad, idEnfermedad], () => {
  if (intento.value) validar();
});

// ---------- vista previa de la alerta (con espera para no consultar en cada tecla)
let espera = null;
let pedido = 0;

watch(
  () => [props.diagnostico.id, modo.value, severidad.value, pct.value, idEnfermedad.value],
  () => {
    clearTimeout(espera);

    if (modo.value === 'rechazar' || (modo.value === 'corregir' && !idEnfermedad.value)) {
      previa.value = null;
      return;
    }

    espera = setTimeout(cargarPrevia, 350);
  },
  { immediate: true }
);

async function cargarPrevia() {
  const n = ++pedido;
  const p = aNumero(pct.value);

  try {
    const { data } = await api.get(`/diagnosticos/${props.diagnostico.id}/vista-previa-alerta`, {
      params: {
        estado_validacion: ESTADO[modo.value],
        id_enfermedad: modo.value === 'corregir' ? idEnfermedad.value : undefined,
        nivel_severidad: severidad.value || undefined,
        pct_plantas_afectadas: p !== null && Number.isFinite(p) && p >= 0 && p <= 100 ? p : undefined,
      },
    });

    if (n === pedido) previa.value = data;
  } catch {
    if (n === pedido) previa.value = { error: true };
  }
}

const textoPrevia = computed(() => {
  const p = previa.value;
  const verbo = modo.value === 'corregir' ? 'Al corregir' : 'Al confirmar';

  if (modo.value === 'corregir' && !idEnfermedad.value) return 'Elige la enfermedad correcta para ver si se creará una alerta.';
  if (!p) return 'Calculando si se creará una alerta…';
  if (p.error) return 'No se pudo calcular la vista previa de la alerta; la validación se puede guardar igual.';
  if (p.reabre) return `${verbo} se reabrirá como reincidente la alerta resuelta${p.reabre.resuelta ? ` el ${fecha(p.reabre.resuelta)}` : ''}, en lugar de crear otra.`;
  if (!p.genera_alerta) return `${verbo} no se creará alerta: ${String(p.motivo || '').replace(/\.$/, '').toLowerCase()}.`;

  const prod = p.producto_sugerido;
  const producto = prod ? ` y se sugerirá ${prod.nombre} (stock ${numero(prod.stock)} ${prod.unidad || ''})`.trimEnd() : ' (la enfermedad no tiene productos recomendados)';

  return `${verbo} se creará una alerta con prioridad ≈ ${p.puntaje} (${String(p.nivel).replace('Critico', 'Crítico')})${producto}.`;
});

// ---------- atajos de teclado (solo si el foco no está en un campo)
function enCampo(el) {
  return Boolean(el?.closest?.('input, textarea, select, [contenteditable="true"], .ui-sel.is-abierto, [role="listbox"]'));
}

function alTeclado(e) {
  if (e.ctrlKey || e.metaKey || e.altKey || enCampo(e.target) || document.querySelector('.ui-conf__fondo, .ui-dd__fondo')) return;

  if (e.key === '1') {
    e.preventDefault();
    if (modo.value === 'confirmar') enviar();
    else cambiarModo('confirmar');
  } else if (e.key === '2') {
    e.preventDefault();
    cambiarModo('corregir');
  } else if (e.key === '3') {
    e.preventDefault();
    cambiarModo('rechazar');
  }
}

onMounted(() => window.addEventListener('keydown', alTeclado));
onBeforeUnmount(() => {
  window.removeEventListener('keydown', alTeclado);
  clearTimeout(espera);
});
</script>

<style scoped>
.dvf {
  display: grid;
  gap: 16px;
  padding: 18px;
  background: var(--f-fff);
  border-radius: 20px;
}

.dvf__cabeza {
  display: grid;
  gap: 10px;
}

.dvf__cabeza h3 {
  margin: 0;
  font-size: 17px;
  font-weight: 700;
}

.dvf__modos {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 4px;
  padding: 4px;
  background: var(--f-eef3f0);
  border-radius: 12px;
}

.dvf__modos button {
  min-height: 38px;
  border: 0;
  border-radius: 9px;
  background: transparent;
  color: var(--t-4a6070);
  font-family: inherit;
  font-size: 13px;
  font-weight: 700;
  cursor: pointer;
}

.dvf__modos button.is-activo {
  background: var(--f-activo-0d3d2b);
  color: var(--t-activo-fff);
}

.dvf__modos button.is-rechazar.is-activo {
  background: var(--f-b91c1c);
}

kbd {
  display: inline-block;
  min-width: 18px;
  margin-left: 4px;
  padding: 0 5px;
  border: 1px solid currentColor;
  border-radius: 5px;
  font-family: 'JetBrains Mono', monospace;
  font-size: 11px;
  line-height: 16px;
  opacity: 0.75;
}

.dvf__enlace {
  margin-top: 8px;
  padding: 0;
  border: 0;
  background: none;
  color: var(--t-1a5c3e);
  font-family: inherit;
  font-size: 13px;
  font-weight: 700;
  text-decoration: underline;
  cursor: pointer;
}

.dvf__aviso {
  display: flex;
  gap: 10px;
  padding: 12px 14px;
  border-radius: 14px;
  font-size: 13px;
  font-weight: 600;
}

.dvf__aviso p {
  margin: 0;
}

.dvf__aviso i {
  font-size: 18px;
}

.dvf__aviso.is-alerta {
  background: var(--f-fff3e8);
  color: var(--t-9a3412);
}

.dvf__aviso.is-neutro {
  background: var(--f-f1f5f9);
  color: var(--t-475569);
}

.dvf__error {
  margin: 0;
  padding: 12px 14px;
  background: var(--f-fef2f2);
  color: var(--t-b91c1c);
  border-radius: 12px;
  font-size: 13px;
  font-weight: 600;
}

.dvf__acciones {
  display: grid;
}

.dvf__acciones :deep(.ui-btn) {
  width: 100%;
  min-height: 48px;
}

.dvf__atajos {
  margin: 0;
  font-size: 12px;
  color: var(--t-4a6070);
}
</style>
