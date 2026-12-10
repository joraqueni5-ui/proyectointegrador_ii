<template>
  <div ref="raiz" class="ui-sel" :class="[`ui-sel--${variante}`, { 'tiene-error': mostrarError, 'is-abierto': abierto, 'is-deshabilitado': inactivo }]">
    <label v-if="etiqueta" class="ui-sel__etiqueta" :for="idCampo">
      {{ etiqueta }}<span v-if="obligatorio" class="ui-sel__req" aria-hidden="true"> *</span>
    </label>

    <!-- Cargando: esqueleto -->
    <div v-if="enCarga" class="ui-sel__esqueleto" role="status" aria-label="Cargando opciones"></div>

    <div v-else class="ui-sel__caja" @mousedown="alPulsarCaja">
      <input
        :id="idCampo"
        ref="entrada"
        class="ui-sel__control"
        type="text"
        role="combobox"
        autocomplete="off"
        aria-autocomplete="list"
        :aria-expanded="abierto"
        :aria-controls="`${idCampo}-lista`"
        :aria-activedescendant="abierto && filtradas[indice] ? `${idCampo}-op-${indice}` : undefined"
        :aria-label="etiqueta ? undefined : ariaLabel || undefined"
        :aria-invalid="mostrarError ? 'true' : undefined"
        :aria-describedby="descripcionId"
        :placeholder="seleccionada ? '' : placeholderVisible"
        :readonly="!buscarActivo"
        :disabled="inactivo"
        :value="abierto && buscarActivo ? consulta : seleccionada?.etiqueta || ''"
        @input="alEscribir"
        @keydown.down.prevent="mover(1)"
        @keydown.up.prevent="mover(-1)"
        @keydown.home.prevent="irA(0)"
        @keydown.end.prevent="irA(filtradas.length - 1)"
        @keydown.enter.prevent="elegirActual"
        @keydown.space="abrirConEspacio"
        @keydown.esc="cerrarConEsc"
        @keydown.tab="cerrar"
        @blur="alSalir"
      />
      <span v-if="seleccionada?.chip && !abierto" class="ui-sel__chip-valor">{{ seleccionada.chip }}</span>
      <button v-if="limpiable && seleccionada && !inactivo" type="button" class="ui-sel__limpiar" aria-label="Quitar selección" @mousedown.prevent.stop="elegir(null)">
        <i class="ti ti-x" aria-hidden="true"></i>
      </button>
      <i class="ti ti-chevron-down ui-sel__flecha" aria-hidden="true"></i>
    </div>

    <!-- Lista: va en <body> para no quedar cortada por un modal o panel con scroll -->
    <Teleport to="body">
      <div v-if="abierto && !enCarga" ref="lista" class="ui-sel__panel" :style="estiloPanel" @mousedown.prevent>
        <div v-if="buscarActivo" class="ui-sel__buscador">
          <i class="ti ti-search" aria-hidden="true"></i>
          <span>{{ consulta ? `Buscando «${consulta}»` : textoBuscar }}</span>
        </div>

        <ul :id="`${idCampo}-lista`" class="ui-sel__lista" role="listbox" :aria-label="etiqueta || 'Opciones'">
          <li v-if="!filtradas.length" class="ui-sel__vacio" role="presentation">
            {{ consulta ? `Sin resultados para «${consulta}»` : textoVacio }}
          </li>

          <template v-for="(op, i) in filtradas" :key="`${op.valor}`">
            <li v-if="op.grupo && (i === 0 || filtradas[i - 1].grupo !== op.grupo)" class="ui-sel__grupo" role="presentation">{{ op.grupo }}</li>
            <li
              :id="`${idCampo}-op-${i}`"
              role="option"
              class="ui-sel__op"
              :class="{ 'is-activa': i === indice, 'is-elegida': op.valor === modelValue, 'is-deshabilitada': op.deshabilitada }"
              :aria-selected="op.valor === modelValue"
              :aria-disabled="op.deshabilitada ? 'true' : undefined"
              @mousedown.prevent="!op.deshabilitada && elegir(op)"
              @mousemove="indice = i"
            >
              <span class="ui-sel__texto">
                <strong>{{ op.etiqueta }}</strong>
                <small v-if="op.detalle" :class="[`tono-${op.detalleTono || 'normal'}`, { 'es-cursiva': op.cursiva }]">{{ op.detalle }}</small>
              </span>
              <span v-if="op.chip" class="ui-sel__chip">{{ op.chip }}</span>
              <i v-if="op.valor === modelValue" class="ti ti-check ui-sel__check" aria-hidden="true"></i>
            </li>
          </template>
        </ul>

        <footer class="ui-sel__pie">
          <span>{{ filtradas.length }} de {{ opcionesVisibles.length }}<template v-if="consulta"> · filtro: «{{ consulta }}»</template></span>
          <span v-if="pie" class="ui-sel__pie-ayuda">{{ pie }}</span>
        </footer>
      </div>
    </Teleport>

    <p v-if="mostrarError" :id="`${idCampo}-error`" class="ui-sel__error" role="alert">{{ error }}</p>
    <p v-else-if="inactivo && motivoDeshabilitado" :id="`${idCampo}-motivo`" class="ui-sel__motivo">{{ motivoDeshabilitado }}</p>
    <p v-else-if="nota" :id="`${idCampo}-nota`" class="ui-sel__nota"><i class="ti ti-sparkles" aria-hidden="true"></i> {{ nota }}</p>
    <p v-else-if="ayuda" :id="`${idCampo}-ayuda`" class="ui-sel__ayuda">{{ ayuda }}</p>
  </div>
</template>

<script setup>
import { computed, inject, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import { CATALOGOS_CARGANDO } from '@/utils/catalogos';

// Lista desplegable con buscador (reemplaza al <select> nativo en todo el sistema).
//  opciones: [{ valor, etiqueta, detalle?, detalleTono?: 'normal'|'ambar', cursiva?, chip?, grupo?, deshabilitada? }]
//  - título (15 px / 600), subtítulo (13 px gris), chip con el código en monoespaciada y ✓ si está elegida;
//  - buscador solo si hay 7 opciones o más (buscable="auto"), filtra por todos los textos de la opción;
//  - estados: deshabilitado (con `motivoDeshabilitado`), cargando (esqueleto) y error;
//  - pie: "N de M · filtro" y un texto fijo opcional (`pie`) en lugar de una ayuda larga bajo el campo;
//  - variante "filtro": compacta, para barras de filtros. `valorVacio` es lo que se emite al quitar la
//    selección o elegir la opción «Todos» (por defecto null; los filtros actuales usan '').
const props = defineProps({
  modelValue: { type: [String, Number, Boolean, null], default: null },
  opciones: { type: Array, default: () => [] },
  etiqueta: { type: String, default: '' },
  id: { type: String, default: '' },
  ariaLabel: { type: String, default: '' }, // nombre accesible cuando no hay etiqueta visible
  obligatorio: { type: Boolean, default: false },
  placeholder: { type: String, default: 'Seleccionar…' },
  ayuda: { type: String, default: '' },
  nota: { type: String, default: '' }, // aviso informativo (p. ej. «Se completó solo porque…»)
  pie: { type: String, default: '' },
  error: { type: String, default: '' },
  mostrarErrores: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  motivoDeshabilitado: { type: String, default: '' },
  cargando: { type: Boolean, default: false },
  limpiable: { type: Boolean, default: false },
  buscable: { type: [Boolean, String], default: 'auto' },
  textoVacio: { type: String, default: 'No hay opciones disponibles.' },
  textoBuscar: { type: String, default: 'Escribe para buscar' },
  variante: { type: String, default: 'formulario' }, // formulario | filtro
  valorVacio: { type: [String, Number, null], default: null },
  vacio: { type: String, default: '' }, // si se indica, agrega al inicio la opción «vacia» (p. ej. «Todos»)
});

const emit = defineEmits(['update:modelValue', 'cambio']);

const uid = useId();
const idCampo = props.id || `sel-${uid}`;
const raiz = ref(null);
const entrada = ref(null);
const lista = ref(null);
const abierto = ref(false);
const consulta = ref('');
const indice = ref(0);
const tocado = ref(false);
const estiloPanel = ref({});

const inactivo = computed(() => props.disabled);
const catalogosCargando = inject(CATALOGOS_CARGANDO, null);
const enCarga = computed(() => props.cargando || (!props.opciones.length && Boolean(catalogosCargando?.value)));

const opcionesVisibles = computed(() =>
  props.vacio ? [{ valor: props.valorVacio, etiqueta: props.vacio, esVacio: true }, ...props.opciones] : props.opciones
);

const buscarActivo = computed(() => (props.buscable === 'auto' ? props.opciones.length >= 7 : Boolean(props.buscable)));
const seleccionada = computed(() => {
  const op = opcionesVisibles.value.find((o) => o.valor === props.modelValue);

  // La opción «Todos» no se muestra como valor elegido: el campo queda con su texto de ayuda.
  return op && !op.esVacio ? op : null;
});
const placeholderVisible = computed(() => (props.vacio && !seleccionada.value ? props.vacio : props.placeholder));
const mostrarError = computed(() => Boolean(props.error) && (tocado.value || props.mostrarErrores));
const descripcionId = computed(() =>
  mostrarError.value ? `${idCampo}-error` : inactivo.value && props.motivoDeshabilitado ? `${idCampo}-motivo` : props.ayuda ? `${idCampo}-ayuda` : undefined
);

function normalizar(t) {
  return String(t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
}

const filtradas = computed(() => {
  const q = normalizar(consulta.value).trim();

  if (!q) return opcionesVisibles.value;

  const palabras = q.split(/\s+/);

  return opcionesVisibles.value.filter((o) => {
    const texto = normalizar(`${o.etiqueta} ${o.detalle || ''} ${o.chip || ''} ${o.grupo || ''}`);

    return palabras.every((p) => texto.includes(p));
  });
});

watch(filtradas, () => (indice.value = 0));

// ---------- posición de la lista (fija respecto de la ventana; sube si abajo no cabe)
function posicionar() {
  const caja = raiz.value?.querySelector('.ui-sel__caja');

  if (!caja) return;

  const r = caja.getBoundingClientRect();
  const alto = Math.min(380, window.innerHeight - 24);
  const abajo = window.innerHeight - r.bottom - 8;
  const arriba = r.top - 8;
  const subir = abajo < Math.min(alto, 260) && arriba > abajo;
  // En celular la lista usa casi todo el ancho para que el subtítulo (stock, productor…) se lea entero.
  const angosta = window.innerWidth < 640;
  const ancho = Math.min(angosta ? window.innerWidth - 24 : Math.max(r.width, props.variante === 'filtro' ? 280 : 0), window.innerWidth - 16);

  estiloPanel.value = {
    left: `${Math.max(8, Math.min(r.left, window.innerWidth - ancho - 8))}px`,
    width: `${ancho}px`,
    maxHeight: `${Math.max(180, subir ? arriba : abajo)}px`,
    ...(subir ? { bottom: `${window.innerHeight - r.top + 4}px` } : { top: `${r.bottom + 4}px` }),
  };
}

function escuchar(activar) {
  const f = activar ? 'addEventListener' : 'removeEventListener';

  window[f]('resize', posicionar);
  window[f]('scroll', posicionar, true);
  document[f]('mousedown', clicFuera, true);
}

function clicFuera(e) {
  if (raiz.value?.contains(e.target) || lista.value?.contains(e.target)) return;

  cerrar();
}

function abrir() {
  if (inactivo.value || abierto.value || enCarga.value) return;

  abierto.value = true;
  consulta.value = '';
  indice.value = Math.max(0, filtradas.value.findIndex((o) => o.valor === props.modelValue));
  posicionar();
  escuchar(true);
  nextTick(() => {
    posicionar();
    lista.value?.querySelector('.is-activa')?.scrollIntoView({ block: 'nearest' });
  });
}

function cerrar() {
  if (!abierto.value) return;

  abierto.value = false;
  consulta.value = '';
  escuchar(false);
}

function cerrarConEsc(e) {
  if (abierto.value) {
    e.stopPropagation(); // Esc cierra la lista, no el modal que la contiene
    cerrar();
  }
}

function alPulsarCaja(evento) {
  if (inactivo.value) return;

  // Clic fuera del texto (flecha, borde): no se pierde el foco y se enfoca el campo.
  if (evento.target !== entrada.value) {
    evento.preventDefault();
    entrada.value?.focus({ preventScroll: true });
  }

  if (abierto.value && !buscarActivo.value) cerrar();
  else if (!abierto.value) abrir();
}

function alSalir() {
  tocado.value = true;
  cerrar(); // las opciones usan mousedown.prevent, así que elegir una no quita el foco
}

function abrirConEspacio(evento) {
  if (buscarActivo.value && abierto.value) return; // con buscador abierto, el espacio se escribe

  if (!buscarActivo.value) {
    evento.preventDefault();
    abrir();
  }
}

function alEscribir(evento) {
  if (!buscarActivo.value) return;

  consulta.value = evento.target.value;
  if (!abierto.value) abrir();
}

function mover(paso) {
  if (!abierto.value) return abrir();
  if (!filtradas.value.length) return;

  indice.value = (indice.value + paso + filtradas.value.length) % filtradas.value.length;
  nextTick(() => lista.value?.querySelector('.is-activa')?.scrollIntoView({ block: 'nearest' }));
}

function irA(i) {
  if (!abierto.value || !filtradas.value.length) return;

  indice.value = Math.max(0, Math.min(i, filtradas.value.length - 1));
  nextTick(() => lista.value?.querySelector('.is-activa')?.scrollIntoView({ block: 'nearest' }));
}

function elegirActual() {
  if (!abierto.value) return abrir();

  const op = filtradas.value[indice.value];

  if (op && !op.deshabilitada) elegir(op);
}

function elegir(opcion) {
  const valor = opcion ? (opcion.esVacio ? props.valorVacio : opcion.valor) : props.valorVacio;

  emit('update:modelValue', valor);
  emit('cambio', opcion && !opcion.esVacio ? opcion : null);
  tocado.value = true;
  cerrar();
  nextTick(() => entrada.value?.focus({ preventScroll: true }));
}

onBeforeUnmount(() => escuchar(false));
</script>

<style scoped>
.ui-sel {
  position: relative;
  display: grid;
  align-content: start;
  gap: 6px;
  min-width: 0;
}

.ui-sel__etiqueta {
  font-size: 14px;
  font-weight: 700;
  color: var(--t-111827);
}

.ui-sel__req {
  color: var(--t-b91c1c);
}

.ui-sel__caja {
  position: relative;
  display: flex;
  align-items: center;
  gap: 4px;
  background: var(--f-fff);
  border: 2px solid var(--b-cbd5e1);
  border-radius: 12px;
  min-height: 48px;
  cursor: pointer;
}

.ui-sel__caja:focus-within,
.is-abierto .ui-sel__caja {
  border-color: var(--b-3da87a);
  box-shadow: 0 0 0 4px rgba(61, 168, 122, 0.14);
}

.tiene-error .ui-sel__caja {
  border-color: var(--b-dc2626);
}

.is-deshabilitado .ui-sel__caja {
  background: var(--f-f4f7f9);
  border-color: var(--b-dce6ed);
  cursor: not-allowed;
}

/* El buscador no tiene borde propio: el único borde es el de la caja (pisa los estilos globales de "input") */
.ui-sel .ui-sel__caja .ui-sel__control {
  flex: 1;
  width: auto;
  min-width: 0;
  height: 44px;
  min-height: 0;
  margin: 0;
  padding: 0 8px 0 14px;
  border: 0;
  border-radius: 12px;
  outline: 0;
  background: transparent;
  box-shadow: none;
  font-family: inherit;
  font-size: 15px;
  color: var(--t-111827);
  text-overflow: ellipsis;
  cursor: inherit;
}

.ui-sel__control:disabled {
  color: var(--t-4a6070);
}

.ui-sel__control::placeholder {
  color: var(--t-64748b);
}

.ui-sel__chip-valor,
.ui-sel__chip {
  flex: none;
  padding: 2px 8px;
  border-radius: 6px;
  background: var(--f-f4f7f9);
  color: var(--t-111827);
  font-family: 'JetBrains Mono', monospace;
  font-size: 12px;
}

.ui-sel__limpiar {
  flex: none;
  width: 32px;
  height: 32px;
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: var(--t-4a6070);
  cursor: pointer;
}

.ui-sel__flecha {
  flex: none;
  padding: 0 12px 0 2px;
  color: var(--t-4a6070);
  pointer-events: none;
}

.is-abierto .ui-sel__flecha {
  transform: rotate(180deg);
}

.ui-sel__esqueleto {
  height: 48px;
  border-radius: 12px;
  background: linear-gradient(90deg, var(--f-eef2f6) 25%, var(--f-f8fafc) 50%, var(--f-eef2f6) 75%);
  background-size: 200% 100%;
  animation: ui-sel-brillo 1.2s linear infinite;
}

@keyframes ui-sel-brillo {
  to {
    background-position: -200% 0;
  }
}

/* Variante compacta para filtros */
.ui-sel--filtro .ui-sel__caja {
  min-height: 42px;
  border-width: 1px;
  border-radius: 10px;
}

.ui-sel.ui-sel--filtro .ui-sel__caja .ui-sel__control {
  height: 38px;
  font-size: 14px;
}

.ui-sel--filtro .ui-sel__etiqueta {
  font-size: 12px;
  color: var(--t-4a6070);
}

.ui-sel__error {
  margin: 0;
  font-size: 13px;
  font-weight: 600;
  color: var(--t-b91c1c);
}

.ui-sel__motivo,
.ui-sel__ayuda {
  margin: 0;
  font-size: 12px;
  color: var(--t-4a6070);
}

.ui-sel__motivo {
  display: flex;
  align-items: center;
  gap: 6px;
}

.ui-sel__nota {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: 12px;
  font-weight: 600;
  color: var(--t-166534);
}

/* Panel (está en <body>, por eso los estilos no dependen del contenedor) */
.ui-sel__panel {
  position: fixed;
  z-index: var(--z-popover, 2300);
  display: flex;
  flex-direction: column;
  background: var(--f-fff);
  border-radius: 14px;
  box-shadow: var(--s-3);
  overflow: hidden;
}

.ui-sel__buscador {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 14px;
  border-bottom: 1px solid var(--b-eef2f6);
  background: var(--f-f8fafc);
  font-size: 13px;
  color: var(--t-4a6070);
}

.ui-sel__lista {
  flex: 1;
  min-height: 0;
  margin: 0;
  padding: 6px;
  list-style: none;
  overflow-y: auto;
}

.ui-sel__grupo {
  padding: 10px 10px 4px;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.04em;
  color: var(--t-4a6070);
  text-transform: uppercase;
}

.ui-sel__vacio {
  padding: 16px 12px;
  color: var(--t-4a6070);
  font-size: 14px;
}

.ui-sel__op {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: 48px;
  padding: 8px 12px;
  border-radius: 10px;
  cursor: pointer;
}

.ui-sel__texto {
  display: grid;
  gap: 1px;
  min-width: 0;
  flex: 1;
}

.ui-sel__texto strong {
  font-size: 15px;
  font-weight: 600;
  color: var(--t-111827);
}

.ui-sel__texto small {
  font-size: 13px;
  color: var(--t-4a6070);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ui-sel__texto small.tono-ambar {
  color: var(--t-92400e);
  font-weight: 600;
}

.ui-sel__texto small.es-cursiva {
  font-style: italic;
}

.ui-sel__op.is-activa {
  background: var(--f-edfaf4);
}

.ui-sel__op.is-elegida strong {
  color: var(--t-1a5c3e);
}

.ui-sel__check {
  flex: none;
  color: var(--t-1a5c3e);
  font-size: 18px;
}

.ui-sel__op.is-deshabilitada {
  opacity: 0.5;
  cursor: not-allowed;
}

.ui-sel__pie {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 4px 12px;
  padding: 8px 14px;
  border-top: 1px solid var(--b-eef2f6);
  background: var(--f-f8fafc);
  font-size: 12px;
  color: var(--t-4a6070);
}

.ui-sel__pie-ayuda {
  font-style: italic;
}

@media (max-width: 639px) {
  .ui-sel__texto small {
    white-space: normal;
  }
}
</style>
