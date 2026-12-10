<template>
  <div class="pagina">
    <PageHeader
      titulo="Desempeño del modelo"
      :resumen="resumen"
      :migas="[{ texto: 'Inicio', to: '/dashboard' }, { texto: 'Diagnóstico' }, { texto: 'Desempeño del modelo' }]"
    >
      <div class="pagina-acciones">
        <BaseButton v-if="puedeExportarDataset" variante="secundario" icono="ti-database-export" :cargando="exportandoDataset" texto-cargando="Preparando ZIP…" @click="exportarDataset">Exportar dataset validado</BaseButton>
        <BaseButton icono="ti-file-type-pdf" :disabled="!datos || cargando" :cargando="exportando" texto-cargando="Generando PDF…" @click="exportarPdf">PDF</BaseButton>
      </div>
    </PageHeader>

    <form class="dm-filtros" novalidate @submit.prevent="aplicar">
      <BaseDate v-model="filtros.fecha_desde" etiqueta="Desde" :max="filtros.fecha_hasta || ''" :error="errores.fecha_desde" :mostrar-errores="Boolean(errores.fecha_desde)" />
      <BaseDate v-model="filtros.fecha_hasta" etiqueta="Hasta" :min="filtros.fecha_desde || ''" :error="errores.fecha_hasta" :mostrar-errores="Boolean(errores.fecha_hasta)" />
      <BaseSelect v-model="filtros.modelo_version" etiqueta="Versión del modelo" vacio="Todas las versiones" :valor-vacio="''" :opciones="versiones.map((v) => ({ valor: v, etiqueta: v }))" :error="errores.modelo_version" :mostrar-errores="Boolean(errores.modelo_version)" />
      <div class="dm-filtros__botones">
        <BaseButton variante="secundario" :disabled="cargando" @click="limpiar">Limpiar</BaseButton>
        <BaseButton type="submit" icono="ti-filter" :cargando="cargando" texto-cargando="Calculando…">Aplicar</BaseButton>
      </div>
    </form>

    <p v-if="errorGeneral" class="aviso-error" role="alert">{{ errorGeneral }}</p>
    <ul v-if="datos?.advertencias?.length" class="dm-avisos">
      <li v-for="a in datos.advertencias" :key="a"><i class="ti ti-alert-triangle" aria-hidden="true"></i>{{ a }}</li>
    </ul>

    <template v-if="datos">
      <div class="dm-kpis">
        <KpiCard etiqueta="Exactitud (accuracy)" :valor="pct(g.accuracy, 100)" :contexto="`${numero(g.muestras ?? 0, { decimales: 0 })} validados con la CNN`" icono="ti-target-arrow" />
        <KpiCard etiqueta="F1 macro" :valor="pct(g.f1_macro, 100)" contexto="promedio de las clases" icono="ti-chart-bar" />
        <KpiCard etiqueta="Confirmados" :valor="numero(r.confirmados ?? 0, { decimales: 0 })" :contexto="`${pct(r.pct_confirmados)} de los diagnósticos`" icono="ti-circle-check" />
        <KpiCard etiqueta="Corregidos" :valor="numero(r.corregidos ?? 0, { decimales: 0 })" :contexto="`${pct(r.pct_corregidos)} · la IA se equivocó`" icono="ti-edit" />
        <KpiCard etiqueta="Rechazados" :valor="numero(r.rechazados ?? 0, { decimales: 0 })" :contexto="`${pct(r.pct_rechazados)} · foto no útil`" icono="ti-circle-x" />
      </div>

      <div class="dm-rejilla">
        <!-- MATRIZ DE CONFUSIÓN -->
        <section class="dm-tarjeta" aria-labelledby="dm-matriz">
          <h2 id="dm-matriz">Matriz de confusión</h2>
          <p class="dm-nota">Filas: lo que confirmó el agrónomo. Columnas: lo que dijo la IA. Verde = aciertos; rojo = errores; más intenso = más casos.</p>
          <div v-if="codigos.length" class="dm-matriz" :style="{ '--n': codigos.length }" role="table" aria-label="Matriz de confusión">
            <div class="dm-matriz__esquina" role="columnheader">Real ↓ · IA →</div>
            <div v-for="c in codigos" :key="`c-${c}`" class="dm-matriz__col" role="columnheader">{{ nombre(c) }}</div>
            <template v-for="(fila, i) in valores" :key="`f-${i}`">
              <div class="dm-matriz__fila" role="rowheader">{{ nombre(codigos[i]) }}<small>{{ casos(totalFila(i)) }}</small></div>
              <div
                v-for="(v, j) in fila"
                :key="`v-${i}-${j}`"
                class="dm-matriz__celda"
                :class="{ 'is-diagonal': i === j, 'is-cero': !v }"
                :style="estiloCelda(v, i, j)"
                role="cell"
                :title="`Real: ${nombre(codigos[i])} · IA: ${nombre(codigos[j])} · ${v} ${v === 1 ? 'caso' : 'casos'}${totalFila(i) ? ` (${pct((v / totalFila(i)) * 100)} de la fila)` : ''}`"
              >
                <strong>{{ v }}</strong>
                <small v-if="totalFila(i)">{{ pct((v / totalFila(i)) * 100) }}</small>
              </div>
            </template>
          </div>
          <EmptyState v-else icono="ti-grid-dots" titulo="Sin diagnósticos validados en el periodo" texto="La matriz aparece cuando hay diagnósticos confirmados o corregidos." />
        </section>

        <!-- MÉTRICAS POR CLASE -->
        <section class="dm-tarjeta" aria-labelledby="dm-clases">
          <h2 id="dm-clases">Precisión, recall y F1 por clase</h2>
          <ul class="dm-leyenda" aria-label="Leyenda">
            <li v-for="m in METRICAS" :key="m.clave"><span :style="{ background: m.color }"></span>{{ m.etiqueta }}</li>
          </ul>
          <div v-if="porClase.length" class="dm-clases">
            <div v-for="c in porClase" :key="c.codigo" class="dm-clase">
              <p class="dm-clase__nombre">{{ c.nombre }} <small>{{ c.soporte }} reales · {{ c.predichos }} predichos</small></p>
              <div v-for="m in METRICAS" :key="m.clave" class="dm-barra" :title="`${m.etiqueta} de ${c.nombre}: ${pct(c[m.clave], 100)}`">
                <span class="dm-barra__etq">{{ m.corta }}</span>
                <span class="dm-barra__pista"><i :style="{ width: `${Math.max(0, Math.min(100, (Number(c[m.clave]) || 0) * 100))}%`, background: m.color }"></i></span>
                <b>{{ pct(c[m.clave], 100) }}</b>
              </div>
            </div>
          </div>
          <p v-else class="dm-nota">Sin datos por clase en el periodo.</p>
          <p class="dm-nota"><b>Precisión:</b> de lo que la IA dijo, cuánto era cierto. <b>Recall:</b> de lo que había, cuánto encontró. <b>F1:</b> equilibrio de ambas.</p>
        </section>

        <!-- EVOLUCIÓN MENSUAL -->
        <section class="dm-tarjeta dm-ancho" aria-labelledby="dm-mes">
          <h2 id="dm-mes">Aciertos por mes</h2>
          <p class="dm-nota">Porcentaje de diagnósticos validados que el agrónomo confirmó sin corregir. La línea se corta en los meses sin validaciones.</p>
          <div v-if="puntos.length" ref="contenedorLinea" class="dm-linea" @mouseleave="hover = null">
            <svg :viewBox="`0 0 ${GW} ${GH}`" role="img" :aria-label="`Aciertos por mes: ${puntos.map((p) => `${etiquetaMes(p.mes)} ${pct(p.aciertos_pct)}`).join(', ')}`">
              <g class="dm-ejes">
                <template v-for="t in [0, 25, 50, 75, 100]" :key="t">
                  <line :x1="GM" :x2="GW - 12" :y1="yDe(t)" :y2="yDe(t)" />
                  <text :x="GM - 8" :y="yDe(t) + 4" text-anchor="end">{{ t }} %</text>
                </template>
              </g>
              <polyline v-for="(t, k) in tramos" :key="k" :points="t" fill="none" style="stroke: var(--graf-verde)" stroke-width="2" stroke-linejoin="round" />
              <g v-for="(p, i) in puntos" :key="p.mes">
                <rect :x="zonas[i].x" :y="0" :width="zonas[i].ancho" :height="GH - 28" fill="transparent" @mouseenter="hover = i" @focus="hover = i" tabindex="0" :aria-label="`${etiquetaMes(p.mes)}: ${pct(p.aciertos_pct)}`" />
                <line v-if="hover === i" class="dm-guia" :x1="p.x" :x2="p.x" :y1="yDe(100)" :y2="yDe(0)" />
                <circle :cx="p.x" :cy="p.y" r="5" style="fill: var(--graf-verde); stroke: var(--graf-punto-borde)" stroke-width="2" />
                <text v-if="conEtiqueta.has(i) || hover === i" class="dm-mes" :x="p.x" :y="GH - 8" text-anchor="middle">{{ etiquetaMes(p.mes) }}</text>
              </g>
            </svg>
            <div v-if="hover !== null" class="dm-tooltip" :style="{ left: `${(puntos[hover].x / GW) * 100}%`, top: `${(puntos[hover].y / GH) * 100}%` }">
              <strong>{{ etiquetaMes(puntos[hover].mes) }}</strong>
              <span>{{ pct(puntos[hover].aciertos_pct) }} de aciertos</span>
              <span>{{ puntos[hover].confirmados }} confirmados · {{ puntos[hover].corregidos }} corregidos · {{ puntos[hover].rechazados }} rechazados</span>
            </div>
          </div>
          <p v-else class="dm-nota">Todavía no hay meses con diagnósticos validados.</p>

          <details class="dm-tabla">
            <summary>Ver como tabla</summary>
            <table>
              <thead><tr><th scope="col">Mes</th><th scope="col">Confirmados</th><th scope="col">Corregidos</th><th scope="col">Rechazados</th><th scope="col">Aciertos</th></tr></thead>
              <tbody>
                <tr v-for="m in datos.evolucion_mensual || []" :key="m.mes"><td>{{ etiquetaMes(m.mes) }}</td><td>{{ m.confirmados }}</td><td>{{ m.corregidos }}</td><td>{{ m.rechazados }}</td><td>{{ pct(m.aciertos_pct) }}</td></tr>
              </tbody>
            </table>
          </details>
        </section>

        <!-- CONFIANZA -->
        <section class="dm-tarjeta dm-ancho" aria-labelledby="dm-conf">
          <h2 id="dm-conf">¿La confianza de la IA ayuda a decidir?</h2>
          <div class="dm-conf">
            <div><span>Cuando acierta</span><strong>{{ pct(datos.confianza?.promedio_aciertos) }}</strong><small>{{ casos(datos.confianza?.n_aciertos) }}</small></div>
            <div><span>Cuando se equivoca</span><strong>{{ pct(datos.confianza?.promedio_errores) }}</strong><small>{{ casos(datos.confianza?.n_errores) }}</small></div>
            <div><span>Fotos rechazadas</span><strong>{{ pct(datos.confianza?.promedio_rechazados) }}</strong><small>{{ casos(datos.confianza?.n_rechazados) }}</small></div>
          </div>
          <p class="dm-nota">{{ textoConfianza }}</p>
        </section>
      </div>
    </template>

    <div v-else-if="cargando" class="dm-esqueleto" aria-hidden="true"></div>

    <EficaciaTarjeta v-if="puedeVerEficacia" />
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDate from '@/components/ui/BaseDate.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import KpiCard from '@/components/ui/KpiCard.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import EficaciaTarjeta from '@/components/alertas/EficaciaTarjeta.vue';
import diagnosticoService from '@/services/modules/diagnosticoService';
import { descargarBlob } from '@/services/api';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { errorDeFechas } from '@/utils/fechaCampo';
import { diasEntre, hoyIso } from '@/utils/fechas';
import { numero } from '@/utils/formato';
import { obtenerRolNombre, tienePermiso, usuarioGuardado } from '@/utils/permisos';

const toast = useToast();

// Mismo límite que valida el backend (DesempenoModeloRequest).
const RANGO_MAXIMO_DIAS = 1095;
// Colores de las 3 métricas: validados con la guía de visualización (contraste, daltonismo y separación).
const METRICAS = [
  { clave: 'precision', etiqueta: 'Precisión', corta: 'P', color: 'var(--graf-verde)' },
  { clave: 'recall', etiqueta: 'Recall', corta: 'R', color: 'var(--graf-azul)' },
  { clave: 'f1', etiqueta: 'F1', corta: 'F1', color: 'var(--graf-ambar)' },
];
const MESES = ['ene.', 'feb.', 'mar.', 'abr.', 'may.', 'jun.', 'jul.', 'ago.', 'sep.', 'oct.', 'nov.', 'dic.'];

const puedeVerEficacia = tienePermiso(usuarioGuardado(), 'ver_reportes') && tienePermiso(usuarioGuardado(), 'ver_diagnosticos');
const puedeExportarDataset = ['Administrador', 'Agrónomo', 'Superadmin'].includes(obtenerRolNombre(usuarioGuardado()));

const filtros = reactive({ fecha_desde: '', fecha_hasta: '', modelo_version: '' });
const errores = reactive({ fecha_desde: '', fecha_hasta: '', modelo_version: '' });
const errorGeneral = ref('');
const datos = ref(null);
const cargando = ref(true);
const exportando = ref(false);
const exportandoDataset = ref(false);
const hover = ref(null);

const g = computed(() => datos.value?.metricas_globales || {});
const r = computed(() => datos.value?.resumen || {});
const versiones = computed(() => datos.value?.modelos_disponibles || []);
const codigos = computed(() => datos.value?.matriz?.filas_reales || []);
const valores = computed(() => datos.value?.matriz?.valores || []);
const porClase = computed(() => datos.value?.por_clase || []);
const maxCelda = computed(() => Math.max(1, ...valores.value.flat()));

const resumen = computed(() => {
  if (!datos.value) return '';

  return `${numero(r.value.total_cnn ?? 0, { decimales: 0 })} diagnósticos de la CNN · ${numero(r.value.pendientes ?? 0, { decimales: 0 })} sin validar (no cuentan en las métricas)`;
});

// Fracciones (0–1) con escala 100; porcentajes ya calculados con escala 1.
const pct = (v, escala = 1) => (v === null || v === undefined || !Number.isFinite(Number(v)) ? '—' : `${numero(Number(v) * escala, { decimales: 1 })} %`);

const casos = (n) => `${Number(n || 0)} ${Number(n) === 1 ? 'caso' : 'casos'}`;
const nombre = (codigo) => datos.value?.matriz?.nombres?.[codigo] || codigo;
const totalFila = (i) => (valores.value[i] || []).reduce((s, v) => s + v, 0);

// Una sola escala de intensidad: verde en la diagonal (aciertos) y rojo fuera de ella (errores).
function estiloCelda(v, i, j) {
  if (!v) return {};

  const a = 0.12 + 0.68 * (v / maxCelda.value);

  return { background: i === j ? `rgba(47, 138, 95, ${a})` : `rgba(185, 28, 28, ${a})`, color: i !== j && a > 0.6 ? '#fff' : 'var(--graf-texto)' };
}

const textoConfianza = computed(() => {
  const c = datos.value?.confianza;

  if (!c || c.promedio_aciertos === null || c.promedio_errores === null) return 'Para comparar se necesitan diagnósticos confirmados y corregidos.';

  return c.promedio_aciertos - c.promedio_errores >= 10
    ? 'La IA suele tener menos confianza cuando se equivoca: conviene revisar primero los diagnósticos de confianza baja (filtro «Con duda»).'
    : 'La confianza es parecida cuando acierta y cuando se equivoca: no conviene fiarse solo de ese porcentaje.';
});

// ---------- línea mensual (SVG con su eje en %). El ancho del SVG es el ancho real del contenedor,
// así el texto no se agranda, y cada punto va en su mes real (los meses sin datos dejan hueco).
const GH = 240;
const GM = 52;
const contenedorLinea = ref(null);
const anchoLinea = ref(640);
const GW = computed(() => Math.max(320, anchoLinea.value));
let observador = null;

watch(contenedorLinea, (el) => {
  observador?.disconnect();

  if (!el) return;

  observador = new ResizeObserver(([e]) => (anchoLinea.value = Math.round(e.contentRect.width)));
  observador.observe(el);
});

onBeforeUnmount(() => observador?.disconnect());

const indiceMes = (mes) => {
  const [a, m] = String(mes).split('-').map(Number);

  return a * 12 + (m - 1);
};

const puntos = computed(() => {
  const meses = (datos.value?.evolucion_mensual || []).filter((m) => m.aciertos_pct !== null);

  if (!meses.length) return [];

  const primero = indiceMes(meses[0].mes);
  const rango = Math.max(1, indiceMes(meses.at(-1).mes) - primero);
  const util = GW.value - GM - 70;

  return meses.map((m) => ({ ...m, x: meses.length > 1 ? GM + 30 + ((indiceMes(m.mes) - primero) / rango) * util : (GM + GW.value) / 2, y: yDe(m.aciertos_pct) }));
});

// La línea se corta en los meses sin diagnósticos validados (no se inventa una tendencia entre ellos).
const tramos = computed(() => {
  const lista = [];
  let actual = [];

  puntos.value.forEach((p, i) => {
    if (i && indiceMes(p.mes) - indiceMes(puntos.value[i - 1].mes) > 1) {
      lista.push(actual);
      actual = [];
    }

    actual.push(`${p.x},${p.y}`);
  });
  lista.push(actual);

  return lista.filter((t) => t.length > 1).map((t) => t.join(' '));
});

// Etiquetas de mes sin encimarse: se muestra una si está a 70 px o más de la anterior mostrada.
const conEtiqueta = computed(() => {
  const visibles = new Set();
  let ultima = -Infinity;

  puntos.value.forEach((p, i) => {
    if (p.x - ultima >= 70) {
      visibles.add(i);
      ultima = p.x;
    }
  });

  return visibles;
});

// Zona de puntero de cada punto: hasta la mitad de la distancia a sus vecinos.
const zonas = computed(() =>
  puntos.value.map((p, i, l) => {
    const izq = i ? (p.x + l[i - 1].x) / 2 : GM;
    const der = i < l.length - 1 ? (p.x + l[i + 1].x) / 2 : GW.value - 8;

    return { x: izq, ancho: der - izq };
  })
);

function yDe(p) {
  const alto = GH - 48;

  return 14 + alto - (Number(p) / 100) * alto;
}

function etiquetaMes(mes) {
  const [anio, m] = String(mes).split('-');

  return `${MESES[Number(m) - 1] || m} ${anio}`;
}

// ---------- filtros y consulta
function validar() {
  Object.keys(errores).forEach((k) => (errores[k] = ''));
  errorGeneral.value = '';

  if (errorDeFechas()) return false;

  const { fecha_desde: desde, fecha_hasta: hasta } = filtros;

  if (desde && hasta) {
    const dias = diasEntre(desde, hasta);

    if (dias < 0) errores.fecha_hasta = 'La fecha final no puede ser anterior a la fecha inicial.';
    else if (dias > RANGO_MAXIMO_DIAS) errores.fecha_hasta = 'El rango de fechas no puede superar 3 años. Acorta el período.';
  }

  return !errores.fecha_hasta;
}

const parametros = () => Object.fromEntries(Object.entries(filtros).filter(([, v]) => v !== '' && v !== null));

async function consultar() {
  cargando.value = true;

  try {
    datos.value = (await diagnosticoService.desempenoModelo(parametros())).data;
  } catch (e) {
    const lista = e?.response?.data?.errors;

    if (e?.response?.status === 422 && lista) {
      for (const campo of Object.keys(errores)) if (lista[campo]?.[0]) errores[campo] = lista[campo][0];
    } else {
      errorGeneral.value = obtenerMensajeError(e, 'No se pudo calcular el desempeño del modelo.');
    }
  } finally {
    cargando.value = false;
  }
}

onMounted(consultar);

function aplicar() {
  if (!cargando.value && validar()) consultar();
}

function limpiar() {
  Object.assign(filtros, { fecha_desde: '', fecha_hasta: '', modelo_version: '' });
  validar();
  consultar();
}

async function exportarPdf() {
  if (exportando.value || !validar()) return;

  exportando.value = true;

  try {
    const { data } = await diagnosticoService.desempenoModeloPdf(parametros());

    descargarBlob(data, `desempeno_modelo_${hoyIso()}.pdf`, 'application/pdf');
  } catch (e) {
    toast.error(obtenerMensajeError(e, 'No se pudo exportar el PDF.'));
  } finally {
    exportando.value = false;
  }
}

async function exportarDataset() {
  if (exportandoDataset.value) return;

  exportandoDataset.value = true;

  try {
    const respuesta = await diagnosticoService.exportarDataset(parametros());
    const fotos = respuesta.headers?.['x-total-fotos'];

    descargarBlob(respuesta.data, `dataset_validado_${hoyIso()}.zip`, 'application/zip');
    toast.exito(fotos ? `Dataset exportado: ${fotos} fotos con su metadata.csv` : 'Dataset exportado');
  } catch (e) {
    toast.error(obtenerMensajeError(e, 'No se pudo exportar el dataset validado.'));
  } finally {
    exportandoDataset.value = false;
  }
}
</script>

<style scoped>
.dm-filtros {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr)) auto;
  align-items: start;
  gap: 12px 16px;
  margin-bottom: 18px;
  padding: 16px 18px;
  background: var(--f-fff);
  border-radius: 20px;
}

.dm-filtros__botones {
  margin-top: 31px;
  display: flex;
  gap: 8px;
}

.dm-avisos {
  display: grid;
  gap: 8px;
  margin: 0 0 16px;
  padding: 0;
  list-style: none;
}

.dm-avisos li {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 12px 14px;
  border-radius: 14px;
  background: var(--f-fffbeb);
  color: var(--t-92400e);
  font-size: 13px;
  font-weight: 600;
}

.dm-kpis {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 14px;
  margin-bottom: 18px;
}

.dm-rejilla {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 18px;
}

.dm-tarjeta {
  display: grid;
  gap: 12px;
  align-content: start;
  padding: 18px 20px;
  background: var(--f-fff);
  border-radius: 20px;
  min-width: 0;
}

.dm-ancho {
  grid-column: 1 / -1;
}

.dm-tarjeta h2 {
  margin: 0;
  font-size: 17px;
  font-weight: 700;
}

.dm-nota {
  margin: 0;
  font-size: 13px;
  color: var(--t-4a6070);
}

.dm-matriz {
  display: grid;
  grid-template-columns: minmax(110px, 1.2fr) repeat(var(--n), minmax(64px, 1fr));
  gap: 2px;
  overflow-x: auto;
}

.dm-matriz__esquina,
.dm-matriz__col,
.dm-matriz__fila {
  padding: 8px;
  font-size: 12px;
  font-weight: 700;
  color: var(--t-4a6070);
}

.dm-matriz__col {
  text-align: center;
}

.dm-matriz__fila {
  display: grid;
  align-content: center;
}

.dm-matriz__fila small {
  font-weight: 500;
}

.dm-matriz__celda {
  display: grid;
  place-items: center;
  align-content: center;
  min-height: 64px;
  border-radius: 8px;
  background: var(--f-f8fafc);
  font-variant-numeric: tabular-nums;
}

.dm-matriz__celda strong {
  font-size: 18px;
}

.dm-matriz__celda small {
  font-size: 11px;
  opacity: 0.85;
}

.dm-matriz__celda.is-cero {
  color: var(--t-8ba3b5);
}

.dm-leyenda {
  display: flex;
  flex-wrap: wrap;
  gap: 14px;
  margin: 0;
  padding: 0;
  list-style: none;
  font-size: 13px;
  color: var(--t-4a6070);
}

.dm-leyenda li {
  display: flex;
  align-items: center;
  gap: 6px;
}

.dm-leyenda span {
  width: 12px;
  height: 12px;
  border-radius: 3px;
}

.dm-clases {
  display: grid;
  gap: 14px;
}

.dm-clase__nombre {
  margin: 0 0 6px;
  font-size: 14px;
  font-weight: 700;
}

.dm-clase__nombre small {
  font-weight: 500;
  color: var(--t-4a6070);
}

.dm-barra {
  display: grid;
  grid-template-columns: 22px minmax(0, 1fr) 56px;
  align-items: center;
  gap: 8px;
  margin-bottom: 4px;
  font-size: 12px;
}

.dm-barra__etq {
  color: var(--t-4a6070);
  font-weight: 700;
}

.dm-barra__pista {
  height: 10px;
  border-radius: 999px;
  background: var(--f-eef2f6);
  overflow: hidden;
}

.dm-barra__pista i {
  display: block;
  height: 100%;
  border-radius: 0 4px 4px 0;
}

.dm-barra b {
  text-align: right;
  font-variant-numeric: tabular-nums;
}

.dm-linea {
  position: relative;
}

.dm-linea svg {
  display: block;
  width: 100%;
  height: 240px;
}

.dm-ejes line {
  stroke: var(--b-e2e8f0);
  stroke-width: 1;
}

.dm-ejes text,
.dm-mes {
  fill: var(--t-4a6070);
  font-size: 11px;
}

.dm-guia {
  stroke: var(--b-8ba3b5);
  stroke-dasharray: 3 3;
}

/* Solo el rectángulo de cada mes recibe el puntero: la guía, el punto y la etiqueta no lo tapan. */
.dm-guia,
.dm-linea circle,
.dm-linea polyline,
.dm-mes {
  pointer-events: none;
}

.dm-linea rect:focus {
  outline: none;
}

.dm-tooltip {
  position: absolute;
  z-index: 2;
  display: grid;
  gap: 2px;
  min-width: 180px;
  padding: 8px 10px;
  transform: translate(-50%, calc(-100% - 12px));
  background: var(--f-0d3d2b);
  color: var(--t-fff);
  border-radius: 10px;
  font-size: 12px;
  pointer-events: none;
}

.dm-tabla summary {
  font-size: 13px;
  font-weight: 700;
  color: var(--t-1a5c3e);
  cursor: pointer;
}

.dm-tabla table {
  width: 100%;
  margin-top: 8px;
  border-collapse: collapse;
  font-size: 13px;
}

.dm-tabla th,
.dm-tabla td {
  padding: 6px 8px;
  border-bottom: 1px solid var(--b-eef2f6);
  text-align: left;
}

.dm-conf {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 12px;
}

.dm-conf > div {
  display: grid;
  gap: 2px;
  padding: 14px;
  background: var(--f-f8fafc);
  border-radius: 14px;
}

.dm-conf span,
.dm-conf small {
  font-size: 12px;
  color: var(--t-4a6070);
}

.dm-conf strong {
  font-size: 22px;
  font-weight: 800;
}

.dm-esqueleto {
  height: 420px;
  border-radius: 20px;
  background: var(--f-eef2f6);
}

@media (max-width: 1279px) {
  .dm-kpis {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@media (max-width: 1023px) {
  .dm-rejilla,
  .dm-filtros {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  }

  .dm-filtros__botones {
    grid-column: 1 / -1;
    margin-top: 0;
    justify-content: flex-end;
  }
}

@media (max-width: 639px) {
  .dm-rejilla,
  .dm-filtros,
  .dm-kpis,
  .dm-conf {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
