<template>
  <section class="dv">
    <div class="dv__cabeza">
      <div v-if="vistas.length > 1" class="dv__seg" role="tablist" aria-label="Qué imagen ver">
        <button
          v-for="v in vistas"
          :key="v.valor"
          type="button"
          role="tab"
          :aria-selected="vista === v.valor"
          :class="{ 'is-activa': vista === v.valor }"
          @click="vista = v.valor"
        >
          {{ v.etiqueta }}
        </button>
      </div>
      <p v-else class="dv__sin-mapa">
        <i class="ti ti-info-circle" aria-hidden="true"></i>
        {{ urlMapa ? 'Foto original' : 'Sin mapa de calor: este diagnóstico se registró antes de esa función o la IA no pudo generarlo.' }}
      </p>
    </div>

    <figure class="dv__marco">
      <img v-if="urlVista && !fallo[vista]" :src="urlVista" :alt="vista === 'mapa' ? 'Mapa de calor de la decisión de la IA' : 'Foto de la hoja'" @error="fallo[vista] = true" />
      <div v-else class="dv__vacia"><i class="ti ti-photo-off" aria-hidden="true"></i>No se pudo cargar la imagen.</div>

      <div v-if="calidad.length" class="dv__calidad">
        <StatusBadge v-for="c in calidad" :key="c.clave" :tono="c.tono" :texto="c.texto" :title="c.ayuda" />
      </div>

      <figcaption>
        <template v-if="vista === 'mapa'">
          <span class="dv__escala" aria-hidden="true"></span>
          Rojo = zonas que más pesaron en la decisión de «{{ claseExplicada }}»; azul = zonas que casi no influyeron.
        </template>
        <template v-else>Foto tal como la tomó el técnico.</template>
      </figcaption>
    </figure>

    <section v-if="!sinReferencias" class="dv__refs" aria-label="Compara con fotos de referencia">
      <h3>Compara con fotos de referencia</h3>
      <div class="dv__refs-lista">
        <article v-for="r in referencias" :key="r.codigo" class="dv__ref" :class="{ 'is-sugerida': r.codigo === codigoSugerido }">
          <img :src="r.foto" :alt="`Ejemplo de ${r.nombre}`" loading="lazy" />
          <div>
            <strong :style="{ color: r.color }">{{ r.nombre }}</strong>
            <p>{{ r.sintomas }}</p>
          </div>
        </article>
      </div>
      <small class="dv__atribucion">{{ ATRIBUCION_REFERENCIAS }}</small>
    </section>
  </section>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { urlArchivo } from '@/services/api';
import { ATRIBUCION_REFERENCIAS, CODIGOS_CNN, REFERENCIAS } from '@/config/referenciasEnfermedades';
import { calidadDe } from '@/utils/diagnostico';

// Columna izquierda de la validación: foto original / mapa de calor (Grad-CAM), calidad de la foto
// y fotos de referencia de las 3 clases. «Lesiones marcadas» no se muestra: el servicio no la devuelve.
const props = defineProps({
  diagnostico: { type: Object, required: true },
  enfermedades: { type: Array, default: () => [] },
  sinReferencias: { type: Boolean, default: false },
});

const vista = ref('original');
const fallo = reactive({ original: false, mapa: false });

const urlOriginal = computed(() => (props.diagnostico.ruta_fotografia ? urlArchivo(props.diagnostico.ruta_fotografia) : ''));
const urlMapa = computed(() => (props.diagnostico.ruta_mapa_calor ? urlArchivo(props.diagnostico.ruta_mapa_calor) : ''));
const urlVista = computed(() => (vista.value === 'mapa' ? urlMapa.value : urlOriginal.value));

const vistas = computed(() => [
  { valor: 'original', etiqueta: 'Foto original' },
  ...(urlMapa.value ? [{ valor: 'mapa', etiqueta: 'Mapa de calor (Grad-CAM)' }] : []),
]);

watch(
  () => props.diagnostico.id,
  () => {
    vista.value = 'original';
    fallo.original = false;
    fallo.mapa = false;
  }
);

const calidad = computed(() => calidadDe(props.diagnostico));
const claseExplicada = computed(() => props.diagnostico.detalle_inferencia?.mapa_calor?.clase_explicada || props.diagnostico.enfermedad?.nombre_comun || 'la clase sugerida');
const codigoSugerido = computed(() => props.diagnostico.enfermedad?.codigo_enfermedad || null);

const referencias = computed(() =>
  CODIGOS_CNN.map((codigo) => ({
    codigo,
    ...REFERENCIAS[codigo],
    nombre: props.enfermedades.find((e) => e.codigo_enfermedad === codigo)?.nombre_comun || { 'CNN-TT': 'Tizón tardío', 'CNN-TTP': 'Tizón temprano', 'CNN-SANA': 'Sana' }[codigo],
  }))
);
</script>

<style scoped>
.dv {
  display: grid;
  gap: 14px;
  align-content: start;
}

.dv__cabeza {
  min-height: 44px;
  display: flex;
  align-items: center;
}

.dv__seg {
  display: inline-flex;
  padding: 4px;
  background: var(--f-eef3f0);
  border-radius: 12px;
}

.dv__seg button {
  min-height: 36px;
  padding: 0 14px;
  border: 0;
  border-radius: 9px;
  background: transparent;
  color: var(--t-4a6070);
  font-family: inherit;
  font-size: 13px;
  font-weight: 700;
  cursor: pointer;
}

.dv__seg button.is-activa {
  background: var(--f-activo-0d3d2b);
  color: var(--t-activo-fff);
}

.dv__sin-mapa {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: 13px;
  color: var(--t-4a6070);
}

.dv__marco {
  position: relative;
  margin: 0;
  background: var(--f-0f172a);
  border-radius: 18px;
  overflow: hidden;
}

.dv__marco img {
  display: block;
  width: 100%;
  height: 520px;
  object-fit: contain;
}

.dv__vacia {
  display: grid;
  place-items: center;
  gap: 8px;
  height: 320px;
  color: var(--t-cbd5e1);
  font-size: 14px;
}

.dv__vacia i {
  font-size: 32px;
}

.dv__calidad {
  position: absolute;
  top: 12px;
  right: 12px;
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 6px;
}

.dv__marco figcaption {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 14px;
  background: var(--f-fff);
  color: var(--t-4a6070);
  font-size: 13px;
}

.dv__escala {
  flex: none;
  width: 72px;
  height: 8px;
  border-radius: 999px;
  background: linear-gradient(90deg, var(--f-1d4ed8), var(--f-22c55e), var(--f-facc15), var(--f-dc2626));
}

.dv__refs {
  display: grid;
  gap: 10px;
  padding: 16px;
  background: var(--f-fff);
  border-radius: 18px;
}

.dv__refs h3 {
  margin: 0;
  font-size: 15px;
  font-weight: 700;
}

.dv__refs-lista {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px;
}

.dv__ref {
  display: flex;
  gap: 10px;
  padding: 10px;
  border: 2px solid var(--b-eef2f6);
  border-radius: 14px;
}

.dv__ref.is-sugerida {
  border-color: var(--b-f07a2a);
  background: var(--f-fff3e8);
}

.dv__ref img {
  flex: none;
  width: 56px;
  height: 56px;
  object-fit: cover;
  border-radius: 10px;
}

.dv__ref strong {
  font-size: 13px;
}

.dv__ref p {
  margin: 2px 0 0;
  font-size: 12px;
  line-height: 1.35;
  color: var(--t-4a6070);
}

.dv__atribucion {
  font-size: 11px;
  color: var(--t-4a6070);
}

@media (max-width: 1023px) {
  .dv__refs-lista {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (max-width: 639px) {
  .dv__marco img {
    height: 340px;
  }
}
</style>
