<template>
  <DetailDrawer :model-value="Boolean(idAlerta)" :titulo="a?.enfermedad || 'Alerta fitosanitaria'" :subtitulo="subtitulo" :ancho="980" @update:model-value="(v) => !v && $emit('cerrar')">
    <template #estado>
      <template v-if="a">
        <span class="fi__chip">{{ ETIQUETA_SEGUIMIENTO[a.estado_seguimiento] || a.estado_seguimiento }}</span>
        <PriorityBadge :nivel="a.nivel_riesgo" />
        <span v-if="a.dias_atraso > 0" class="fi__atraso"><i class="ti ti-clock-exclamation" aria-hidden="true"></i> Atrasada {{ plural(a.dias_atraso, 'día', 'días') }}</span>
      </template>
    </template>

    <p v-if="cargando && !ficha" class="fi__vacio">Cargando la ficha…</p>
    <p v-else-if="error" class="fa__error" role="alert">{{ error }}</p>

    <template v-else-if="ficha">
      <dl class="fi__datos">
        <div><dt>Productor</dt><dd>{{ a.productor || '—' }}</dd></div>
        <div><dt>Comunidad</dt><dd>{{ a.comunidad || '—' }}</dd></div>
        <div><dt>Responsable</dt><dd>{{ a.responsable || 'Sin asignar' }}</dd></div>
        <div><dt>Próxima revisión</dt><dd>{{ a.proxima_revision ? fecha(a.proxima_revision) : '—' }}</dd></div>
      </dl>

      <section class="fi__indicadores" aria-label="Indicadores">
        <article>
          <span>Afectación inicial → actual</span>
          <strong>{{ pct(ind.afectacion_inicial) }} → {{ pct(ind.afectacion_actual) }}</strong>
          <small>Meta: {{ ficha.meta }} % o menos</small>
        </article>
        <article>
          <span>Aplicaciones hechas</span>
          <strong>{{ ind.aplicaciones_hechas }} de {{ ind.aplicaciones_planificadas }}</strong>
          <small>{{ ind.proxima_aplicacion ? `Próxima: ${fecha(ind.proxima_aplicacion)}` : 'Sin aplicaciones pendientes' }}</small>
        </article>
        <article>
          <span>Confianza de la IA: antes → control</span>
          <strong>{{ pct(ind.confianza_antes) }} → {{ pct(ind.confianza_control) }}</strong>
          <small>{{ ind.enfermedad_control ? `En el control: ${ind.enfermedad_control}` : 'Sin foto de control' }}</small>
        </article>
      </section>

      <div v-if="acciones.length || a.estado_seguimiento === 'Nueva'" class="fi__acciones">
        <BaseButton v-if="ficha.puede.registrar && a.estado_seguimiento === 'Nueva'" icono="ti-eye-check" @click="$emit('atender', a)">Iniciar revisión</BaseButton>
        <BaseButton v-for="x in acciones" :key="x.clave" :variante="x.variante" :icono="x.icono" @click="x.al">{{ x.texto }}</BaseButton>
      </div>

      <section v-if="!cerrada" class="fi__cierre">
        <div class="fi__cierre-botones">
          <BaseButton v-if="ficha.puede.resolver" icono="ti-circle-check" :disabled="ficha.pendientes.length > 0" aria-describedby="fi-falta" @click="cierre = 'resolver'">Resolver</BaseButton>
          <BaseButton v-if="ficha.puede.resolver && ficha.pendientes.length" variante="fantasma" @click="cierre = 'forzar'">Cerrar sin evidencia completa</BaseButton>
        </div>
        <p v-if="ficha.pendientes.length" id="fi-falta">Para resolver falta: {{ ficha.pendientes.join(' ') }}</p>
        <p v-else-if="!ficha.puede.resolver" id="fi-falta">Lista para que el agrónomo o la administración la resuelvan.</p>
      </section>

      <section v-if="ficha.evolucion.length" class="fi__bloque">
        <div class="fi__titulo">
          <h3>Evolución de las plantas afectadas</h3>
          <span class="fi__leyenda">Meta: {{ ficha.meta }} %</span>
        </div>
        <svg class="fi__grafica" :viewBox="`0 0 ${G.ancho} ${G.alto}`" role="img" :aria-label="textoGrafica">
          <line v-for="v in marcas" :key="v" class="fi__rejilla" :x1="G.izq" :x2="G.ancho - G.der" :y1="y(v)" :y2="y(v)" />
          <text v-for="v in marcas" :key="`t${v}`" class="fi__eje" :x="G.izq - 6" :y="y(v) + 4" text-anchor="end">{{ v }} %</text>
          <line class="fi__meta" :x1="G.izq" :x2="G.ancho - G.der" :y1="y(ficha.meta)" :y2="y(ficha.meta)" />
          <polyline v-if="puntos.length > 1" class="fi__linea" :points="puntos.map((p) => `${p.x},${p.y}`).join(' ')" />
          <g v-for="(p, i) in puntos" :key="i">
            <circle class="fi__punto" :cx="p.x" :cy="p.y" r="4.5"><title>{{ fecha(p.fecha) }}: {{ pct(p.pct) }}</title></circle>
            <text class="fi__valor" :x="p.x" :y="p.y - 10" text-anchor="middle">{{ pct(p.pct) }}</text>
            <text v-if="i === 0 || i === puntos.length - 1 || puntos.length <= 5" class="fi__eje" :x="p.x" :y="G.alto - 6" text-anchor="middle">{{ fechaCorta(p.fecha) }}</text>
          </g>
        </svg>
      </section>

      <section v-if="ficha.fotos.antes?.foto || ficha.fotos.despues?.foto" class="fi__bloque">
        <div class="fi__titulo">
          <h3>Antes y después</h3>
          <BaseButton v-if="hayMapa" variante="fantasma" icono="ti-flame" :aria-pressed="verMapa" @click="verMapa = !verMapa">{{ verMapa ? 'Ver foto' : 'Ver Grad-CAM' }}</BaseButton>
        </div>
        <div class="fi__fotos">
          <figure v-for="f in fotos" :key="f.titulo">
            <img v-if="f.datos?.foto" :src="urlArchivo(verMapa && f.datos.mapa ? f.datos.mapa : f.datos.foto)" :alt="`Foto ${f.titulo.toLowerCase()} de la hoja`" />
            <span v-else class="fi__sinfoto">Sin foto de control</span>
            <figcaption>
              <strong>{{ f.titulo }}</strong>
              <template v-if="f.datos"> · {{ fecha(f.datos.fecha) }} · {{ f.datos.enfermedad || 'Sin enfermedad' }} ({{ pct(f.datos.confianza) }})</template>
              <template v-if="verMapa && f.datos && !f.datos.mapa"> · sin mapa de calor</template>
            </figcaption>
          </figure>
        </div>
      </section>

      <section v-if="ficha.calendario.length" class="fi__bloque">
        <h3>Calendario del plan</h3>
        <ol class="fi__calendario">
          <li v-for="(c, i) in ficha.calendario" :key="i" :class="{ 'es-hecho': c.hecho, 'es-atrasado': !c.hecho && c.fecha < hoy && !cerrada }">
            <i class="ti" :class="c.hecho ? 'ti-circle-check-filled' : c.tipo === 'aplicacion' ? 'ti-spray' : 'ti-eye'" aria-hidden="true"></i>
            <div>
              <strong>{{ c.texto }}</strong>
              <span>{{ fecha(c.fecha) }}<template v-if="c.hecho"> · hecho el {{ fecha(c.fecha_real) }}</template></span>
            </div>
            <span v-if="c.hecho" class="fi__solo-lector">Hecho</span>
            <BaseButton v-else-if="c.tipo === 'aplicacion' && ficha.puede.registrar" variante="secundario" @click="aplicacion = ficha.aplicaciones.find((x) => x.id === c.id)">Registrar</BaseButton>
          </li>
        </ol>
        <p v-if="a.plan_manejo" class="fi__nota">{{ a.plan_manejo }}</p>
      </section>

      <section class="fi__bloque">
        <h3>Bitácora</h3>
        <p v-if="!ficha.bitacora.length" class="fi__vacio">Todavía no hay registros.</p>
        <ol v-else class="fi__bitacora">
          <li v-for="b in ficha.bitacora" :key="b.id">
            <i class="ti" :class="BITACORA[b.tipo]?.icono" aria-hidden="true"></i>
            <div>
              <strong>{{ BITACORA[b.tipo]?.texto || b.tipo }}</strong>
              <span>{{ fecha(b.fecha) }}<template v-if="b.usuario"> · {{ b.usuario }}</template></span>
              <p v-if="b.pct !== null && b.pct !== undefined">Afectación {{ pct(b.pct) }} · severidad {{ textoSeveridad(b.severidad).toLowerCase() }}</p>
              <p v-if="b.texto">{{ b.texto }}</p>
            </div>
          </li>
        </ol>
      </section>

      <details class="fi__mas">
        <summary>Detalle de la alerta y su prioridad</summary>
        <p>{{ a.mensaje }}</p>
        <p v-if="a.accion_recomendada"><strong>Acción recomendada:</strong> {{ a.accion_recomendada }}</p>
        <p v-if="a.puntaje_prioridad !== null"><strong>Puntaje de prioridad:</strong> {{ a.puntaje_prioridad }} / 100</p>
        <ul v-if="a.motivos_prioridad?.length">
          <li v-for="(m, i) in a.motivos_prioridad" :key="i">{{ m.factor }}: {{ m.valor }}<template v-if="m.puntos"> (+{{ m.puntos }})</template></li>
        </ul>
      </details>
    </template>
  </DetailDrawer>

  <PlanForm v-model="planAbierto" :id-alerta="a?.id" :subtitulo="resumen" :recomendados="ficha?.recomendados || []" :id-responsable="a?.id_responsable" @guardado="alGuardar" />
  <AplicacionForm :aplicacion="aplicacion" :subtitulo="resumen" @cerrar="aplicacion = null" @guardado="alGuardar" />
  <RevisionForm :id-alerta="revision" :subtitulo="resumen" @cerrar="revision = null" @guardado="alGuardar" />
  <CierreForm :modo="cierre" :id-alerta="a?.id" :subtitulo="resumen" :pendientes="ficha?.pendientes || []" @cerrar="cierre = ''" @guardado="alGuardar" />
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import DetailDrawer from '@/components/ui/DetailDrawer.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import PriorityBadge from '@/components/ui/PriorityBadge.vue';
import PlanForm from './PlanForm.vue';
import AplicacionForm from './AplicacionForm.vue';
import RevisionForm from './RevisionForm.vue';
import CierreForm from './CierreForm.vue';
import alertaService from '@/services/modules/alertaService';
import { urlArchivo } from '@/services/api';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { ETIQUETA_SEGUIMIENTO } from '@/utils/alertaTablero';
import { textoSeveridad } from '@/utils/diagnostico';
import { fecha, porcentaje } from '@/utils/formato';
import { hoyIso, diasEntre } from '@/utils/fechas';
import '@/styles/seguimiento.css';

const props = defineProps({
  idAlerta: { type: Number, default: null },
  // Cambia cuando la vista modifica la alerta por fuera (p. ej. al iniciar la revisión).
  version: { type: Number, default: 0 },
});
const emit = defineEmits(['cerrar', 'cambio', 'atender']);

const BITACORA = {
  Revision: { texto: 'Revisión', icono: 'ti-eye' },
  Aplicacion: { texto: 'Aplicación', icono: 'ti-spray' },
  Nota: { texto: 'Nota', icono: 'ti-note' },
  Estado: { texto: 'Cambio de estado', icono: 'ti-arrows-right' },
  Anterior: { texto: 'Registro anterior', icono: 'ti-history' },
};
// En pantallas angostas el lienzo es más chico para que la letra no se encoja.
const G = { ancho: window.innerWidth < 600 ? 360 : 640, alto: 220, izq: 44, der: 22, arriba: 22, abajo: 28 };

const { exito } = useToast();
const hoy = hoyIso();
const ficha = ref(null);
const cargando = ref(false);
const error = ref('');
const verMapa = ref(false);
const planAbierto = ref(false);
const aplicacion = ref(null);
const revision = ref(null);
const cierre = ref('');

const a = computed(() => ficha.value?.alerta || null);
const ind = computed(() => ficha.value?.indicadores || {});
const cerrada = computed(() => ['Resuelta', 'Descartada'].includes(a.value?.estado_seguimiento));
const subtitulo = computed(() => a.value?.parcela || '');
const resumen = computed(() => [a.value?.enfermedad, a.value?.parcela].filter(Boolean).join(' · '));

const pct = (v) => (v === null || v === undefined ? '—' : porcentaje(v));
const plural = (n, uno, varios) => `${n} ${n === 1 ? uno : varios}`;
const fechaCorta = (f) => `${f.slice(8, 10)}/${f.slice(5, 7)}`;

const puedeReplanificar = computed(() => {
  const estado = a.value?.estado_seguimiento;

  return ['En_revision', 'Escalada', 'Reincidente'].includes(estado)
    || (['Planificada', 'En_tratamiento', 'En_seguimiento'].includes(estado) && !ind.value.aplicaciones_hechas);
});

const acciones = computed(() => {
  if (!ficha.value || cerrada.value) return [];

  const puede = ficha.value.puede;
  const estado = a.value.estado_seguimiento;
  const lista = [];

  if (puede.planificar && puedeReplanificar.value) {
    const nuevo = ['En_revision', 'Escalada', 'Reincidente'].includes(estado);

    lista.push({ clave: 'plan', texto: nuevo ? 'Planificar tratamiento' : 'Cambiar plan', icono: 'ti-clipboard-text', variante: nuevo ? 'primario' : 'secundario', al: () => (planAbierto.value = true) });
  }

  if (puede.registrar && estado !== 'Nueva') {
    lista.push({ clave: 'revision', texto: 'Registrar revisión', icono: 'ti-eye', variante: 'secundario', al: () => (revision.value = a.value.id) });
  }

  if (puede.escalar && estado !== 'Escalada') {
    lista.push({ clave: 'escalar', texto: 'Escalar', icono: 'ti-arrow-up-circle', variante: 'fantasma', al: () => (cierre.value = 'escalar') });
  }

  return lista;
});

const marcas = [0, 25, 50, 75, 100];
const y = (v) => G.arriba + (1 - Math.min(100, Math.max(0, v)) / 100) * (G.alto - G.arriba - G.abajo);

const puntos = computed(() => {
  const datos = ficha.value?.evolucion || [];

  if (!datos.length) return [];

  const util = G.ancho - G.izq - G.der - 40;
  const total = diasEntre(datos[0].fecha, datos.at(-1).fecha) || 0;

  // Con fechas repetidas se reparte por orden para que los puntos no se encimen.
  const porFecha = total > 0 && new Set(datos.map((d) => d.fecha)).size === datos.length;

  return datos.map((d, i) => {
    const t = porFecha ? diasEntre(datos[0].fecha, d.fecha) / total : datos.length > 1 ? i / (datos.length - 1) : 0.5;

    return { ...d, x: G.izq + 20 + t * util, y: y(d.pct) };
  });
});

const textoGrafica = computed(() => `Plantas afectadas: ${puntos.value.map((p) => `${fecha(p.fecha)} ${pct(p.pct)}`).join(', ')}. Meta ${ficha.value?.meta} %.`);
const fotos = computed(() => [{ titulo: 'Antes', datos: ficha.value?.fotos.antes }, { titulo: 'Después', datos: ficha.value?.fotos.despues }]);
const hayMapa = computed(() => fotos.value.some((f) => f.datos?.mapa));

async function cargar() {
  const id = props.idAlerta;

  if (!id) return;

  cargando.value = true;
  error.value = '';

  try {
    const { data } = await alertaService.ficha(id);

    if (id === props.idAlerta) ficha.value = data;
  } catch (e) {
    ficha.value = null;
    error.value = obtenerMensajeError(e, 'No se pudo cargar la ficha de la alerta.');
  } finally {
    cargando.value = false;
  }
}

function alGuardar(mensaje) {
  exito(mensaje);
  cargar();
  emit('cambio');
}

watch(
  () => props.idAlerta,
  () => {
    ficha.value = null;
    verMapa.value = false;
    planAbierto.value = false;
    aplicacion.value = null;
    revision.value = null;
    cierre.value = '';
    cargar();
  },
  { immediate: true },
);
watch(() => props.version, cargar);
</script>

<style scoped>
.fi__chip, .fi__atraso { display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; }
.fi__chip { background: var(--f-f4f7f9); color: var(--t-111827); }
.fi__atraso { background: var(--f-fef2f2); color: var(--t-b91c1c); }
.fi__datos { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin: 0; }
.fi__datos dt { font-size: 12px; color: var(--t-4a6070); }
.fi__datos dd { margin: 0; font-size: 14px; font-weight: 700; color: var(--t-111827); }
.fi__indicadores { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px; }
.fi__indicadores article { display: grid; gap: 4px; padding: 14px 16px; border: 1px solid var(--b-e3ebe6); border-radius: 18px; }
.fi__indicadores span, .fi__indicadores small { font-size: 12px; color: var(--t-4a6070); }
.fi__indicadores strong { font-size: 22px; font-weight: 800; color: var(--t-111827); }
.fi__acciones, .fi__cierre-botones { display: flex; flex-wrap: wrap; gap: 8px; }
.fi__cierre { display: grid; gap: 6px; }
.fi__cierre p, .fi__vacio, .fi__nota { margin: 0; font-size: 13px; color: var(--t-4a6070); }
.fi__bloque { display: grid; gap: 10px; min-width: 0; }
.fi__bloque h3 { margin: 0; font-size: 16px; font-weight: 800; color: var(--t-111827); }
.fi__titulo { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; }
.fi__grafica { width: 100%; height: auto; }
.fi__rejilla { stroke: var(--b-e3ebe6); }
.fi__eje { font-size: 11px; fill: var(--t-4a6070); }
.fi__leyenda { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; color: var(--t-4a6070); }
.fi__leyenda::before { content: ''; width: 22px; border-top: 2px dashed var(--graf-alerta); }
.fi__meta { stroke: var(--graf-alerta); stroke-width: 2; stroke-dasharray: 6 5; }
.fi__linea { fill: none; stroke: var(--graf-linea); stroke-width: 3; stroke-linejoin: round; }
.fi__punto { fill: var(--graf-linea); stroke: var(--f-fff); stroke-width: 2; }
.fi__valor { font-size: 12px; font-weight: 700; fill: var(--t-111827); }
.fi__fotos { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
.fi__fotos figure { display: grid; gap: 6px; margin: 0; }
.fi__fotos img, .fi__sinfoto { width: 100%; aspect-ratio: 4 / 3; border-radius: 14px; object-fit: cover; }
.fi__sinfoto { display: grid; place-items: center; border: 2px dashed var(--b-d6e2db); font-size: 13px; color: var(--t-4a6070); }
.fi__fotos figcaption { font-size: 12px; color: var(--t-4a6070); }
.fi__calendario, .fi__bitacora { display: grid; gap: 8px; margin: 0; padding: 0; list-style: none; }
.fi__calendario li { display: flex; align-items: center; gap: 12px; padding: 10px 14px; border: 1px solid var(--b-e3ebe6); border-radius: 14px; }
.fi__calendario li > i { flex: none; font-size: 20px; color: var(--t-4a6070); }
.fi__calendario li > div { flex: 1; display: grid; min-width: 0; }
.fi__calendario strong, .fi__bitacora strong { font-size: 14px; color: var(--t-111827); }
.fi__calendario span, .fi__bitacora span { font-size: 12px; color: var(--t-4a6070); }
.fi__calendario li.es-hecho > i { color: var(--t-1a5c3e); }
.fi__calendario li.es-atrasado { border-color: var(--t-b91c1c); }
.fi__calendario li.es-atrasado span { color: var(--t-b91c1c); font-weight: 700; }
.fi__solo-lector { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
.fi__bitacora li { display: flex; gap: 12px; }
.fi__bitacora li > i { flex: none; display: grid; place-items: center; width: 32px; height: 32px; border-radius: 50%; background: var(--f-f4f7f9); color: var(--t-1a5c3e); }
.fi__bitacora li > div { flex: 1; display: grid; gap: 2px; min-width: 0; padding-bottom: 10px; border-bottom: 1px solid var(--b-e3ebe6); overflow-wrap: anywhere; }
.fi__bitacora p { margin: 0; font-size: 13px; color: var(--t-111827); }
.fi__mas { font-size: 13px; color: var(--t-111827); }
.fi__mas summary { min-height: 32px; cursor: pointer; font-weight: 700; }
@media (max-width: 560px) { .fi__fotos { grid-template-columns: minmax(0, 1fr); } }
</style>
