<template>
  <div class="pagina">
    <PageHeader
      titulo="Historial fitosanitario"
      :resumen="resumen"
      :migas="[{ texto: 'Inicio', to: '/dashboard' }, { texto: 'Campo' }, { texto: 'Historial fitosanitario' }]"
    >
      <div class="pagina-acciones">
        <BaseButton variante="secundario" icono="ti-file-spreadsheet" :disabled="!visibles.length" @click="exportar('excel')">Excel</BaseButton>
        <BaseButton variante="secundario" icono="ti-file-type-pdf" :disabled="!visibles.length" @click="exportar('pdf')">PDF</BaseButton>
      </div>
    </PageHeader>

    <section class="hf-filtros" aria-label="Qué historial ver">
      <div class="hf-alcance" role="radiogroup" aria-label="Ver el historial de">
        <button
          v-for="a in ALCANCES"
          :key="a.valor"
          type="button"
          role="radio"
          :aria-checked="alcance === a.valor"
          :class="{ 'is-activo': alcance === a.valor }"
          @click="cambiarAlcance(a.valor)"
        >
          <i :class="['ti', a.icono]" aria-hidden="true"></i>{{ a.etiqueta }}
        </button>
      </div>

      <div class="hf-campos">
        <div class="hf-campo-ancho">
          <BaseSelect
            v-model="seleccion"
            :etiqueta="ALCANCES.find((a) => a.valor === alcance).etiqueta"
            :placeholder="ALCANCES.find((a) => a.valor === alcance).placeholder"
            :opciones="opcionesSeleccion"
            :cargando="cargandoCatalogo"
          />
        </div>
        <BaseSelect v-model="periodo" etiqueta="Periodo" :opciones="opcionesPeriodo" />
        <BaseSelect
          v-model="epoca"
          etiqueta="Época"
          :opciones="[
            { valor: 'todas', etiqueta: 'Todo el año' },
            { valor: 'primera', etiqueta: 'Primera época', detalle: 'enero a junio' },
            { valor: 'segunda', etiqueta: 'Segunda época', detalle: 'julio a diciembre' },
          ]"
        />
        <template v-if="periodo === 'rango'">
          <BaseDate v-model="desde" etiqueta="Desde" :max="hasta || hoy" :error="errorRango" :mostrar-errores="Boolean(errorRango)" />
          <BaseDate v-model="hasta" etiqueta="Hasta" :min="desde" :max="hoy" />
        </template>
      </div>
    </section>

    <p v-if="errorPagina" class="aviso-error" role="alert">{{ errorPagina }}</p>

    <EmptyState
      v-if="!seleccion"
      icono="ti-history"
      titulo="Elige qué historial quieres ver"
      texto="Una parcela, todas las de un productor o todas las de una comunidad: siembras, visitas, diagnósticos, alertas y cosechas en orden."
    />

    <template v-else>
      <div class="rejilla-kpi" :class="{ 'hf-cargando': cargando }" :aria-busy="cargando">
        <KpiCard etiqueta="Visitas" :valor="numero(cuenta.inspeccion, { decimales: 0 })" :contexto="ultimaVisita ? `la última ${fechaRelativa(ultimaVisita)}` : 'sin visitas en el periodo'" icono="ti-clipboard-check" />
        <KpiCard etiqueta="Diagnósticos" :valor="numero(cuenta.diagnostico, { decimales: 0 })" :contexto="`${numero(confirmados, { decimales: 0 })} confirmados o corregidos`" icono="ti-microscope" />
        <KpiCard etiqueta="Alertas" :valor="numero(cuenta.alerta, { decimales: 0 })" :contexto="alertasActivas ? `${alertasActivas} siguen activas` : 'ninguna activa'" :alerta="alertasActivas > 0" icono="ti-bell-ringing" />
        <KpiCard etiqueta="Producción" :valor="toneladas(produccion, 1)" :contexto="`${numero(cuenta.cosecha, { decimales: 0 })} cosechas · ${numero(cuenta.siembra, { decimales: 0 })} siembras`" icono="ti-basket" />
      </div>

      <section class="hf-resumen" :class="{ 'hf-cargando': cargando }" aria-label="Resumen técnico" :aria-busy="cargando">
        <div>
          <span>Enfermedad más diagnosticada</span>
          <strong>{{ enfermedadPrincipal ? enfermedadPrincipal.nombre : 'Sin diagnósticos de enfermedad' }}</strong>
          <small v-if="enfermedadPrincipal">{{ enfermedadPrincipal.veces }} de {{ diagnosticosConEnfermedad }} diagnósticos con enfermedad</small>
        </div>
        <div>
          <span>Seguimiento</span>
          <strong>{{ estadoSeguimiento.titulo }}</strong>
          <small>{{ estadoSeguimiento.texto }}</small>
        </div>
        <div class="hf-resumen__ancho">
          <span>Última recomendación del diagnóstico</span>
          <strong>{{ ultimaRecomendacion ? ultimaRecomendacion.recomendacion : 'Sin recomendaciones registradas en el periodo' }}</strong>
          <small v-if="ultimaRecomendacion">{{ fecha(ultimaRecomendacion.fecha) }} · {{ ultimaRecomendacion.enfermedad || 'sin enfermedad' }}<template v-if="varias"> · {{ nombreParcela(ultimaRecomendacion.id_parcela) }}</template></small>
        </div>
      </section>

      <FilterBar v-model:busqueda="busqueda" v-model:activo="tipo" placeholder="Buscar en el historial (enfermedad, técnico, variedad…)" :filtros="pildoras" />

      <p v-if="truncado" class="hf-aviso">
        <i class="ti ti-info-circle" aria-hidden="true"></i>
        Se muestran los {{ numero(eventos.length, { decimales: 0 }) }} eventos más recientes de {{ numero(total, { decimales: 0 }) }}. Acota el periodo para ver los anteriores.
      </p>

      <div v-if="cargando" class="hf-esqueletos" aria-hidden="true">
        <div v-for="n in 5" :key="n"></div>
      </div>

      <EmptyState
        v-else-if="!visibles.length"
        icono="ti-calendar-off"
        :titulo="eventos.length ? 'Ningún evento coincide con el filtro' : 'Sin actividad en este periodo'"
        :texto="eventos.length ? 'Prueba con otro tipo de evento o quita la búsqueda.' : 'Prueba con otra campaña o con «Últimos 3 años».'"
      >
        <BaseButton v-if="!eventos.length && periodo !== 'tres'" variante="secundario" icono="ti-history" @click="periodo = 'tres'">Ver los últimos 3 años</BaseButton>
      </EmptyState>

      <div v-else class="hf-linea">
        <section v-for="g in grupos" :key="g.clave" class="hf-mes">
          <h2 class="hf-mes__titulo">{{ g.titulo }} <span>{{ g.eventos.length }} {{ g.eventos.length === 1 ? 'evento' : 'eventos' }}</span></h2>
          <ol class="hf-eventos">
            <li v-for="e in g.eventos" :key="e.id">
              <span class="hf-punto" :style="{ background: ESTILOS_EVENTO[e.tipo].color }"><i :class="['ti', ESTILOS_EVENTO[e.tipo].icono]" aria-hidden="true"></i></span>
              <div class="hf-evento">
                <div class="hf-evento__cabeza">
                  <strong>{{ e.titulo }}</strong>
                  <time :datetime="e.fecha">{{ fecha(e.fecha) }}</time>
                </div>
                <p v-if="varias" class="hf-evento__parcela"><i class="ti ti-map-pin" aria-hidden="true"></i>{{ nombreParcela(e.id_parcela) }}</p>
                <p v-if="e.detalle">{{ e.detalle }}</p>
                <p v-if="e.recomendacion" class="hf-evento__reco">{{ e.recomendacion }}</p>
                <div v-if="e.estado || e.foto || e.severidad" class="hf-evento__pie">
                  <StatusBadge v-if="e.estado" :estado="e.estado" />
                  <StatusBadge v-if="e.severidad" tono="naranja" :texto="`Severidad ${String(e.severidad).replace(/_/g, ' ').toLowerCase()}`" />
                  <img v-if="e.foto && !fotosRotas.has(e.id)" :src="urlArchivo(e.foto)" alt="Foto del diagnóstico" loading="lazy" @error="fotosRotas.add(e.id)" />
                </div>
              </div>
            </li>
          </ol>
        </section>
      </div>
    </template>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import BaseDate from '@/components/ui/BaseDate.vue';
import KpiCard from '@/components/ui/KpiCard.vue';
import FilterBar from '@/components/ui/FilterBar.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import parcelaService from '@/services/modules/parcelaService';
import { urlArchivo } from '@/services/api';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { normalizeList } from '@/utils/datos';
import { fecha, fechaRelativa, numero, toneladas } from '@/utils/formato';
import { diasEntre, hoyIso, sumarDias } from '@/utils/fechas';
import { campanaDe, obtenerMesInicioCampana } from '@/utils/campana';
import { ESTILOS_EVENTO, TIPOS_EVENTO } from '@/utils/eventosSanidad';
import { nombreCortoProductor, opcionParcela } from '@/utils/opcionesSelect';
import { usuarioGuardado } from '@/utils/permisos';

const route = useRoute();
const router = useRouter();
const toast = useToast();

const ALCANCES = [
  { valor: 'parcela', etiqueta: 'Parcela', icono: 'ti-map-pin', placeholder: 'Busca por nombre, productor, comunidad o código' },
  { valor: 'productor', etiqueta: 'Productor', icono: 'ti-user', placeholder: 'Busca al productor' },
  { valor: 'comunidad', etiqueta: 'Comunidad', icono: 'ti-building-community', placeholder: 'Busca la comunidad' },
];
const MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

const hoy = hoyIso();
const parcelas = ref([]);
const cargandoCatalogo = ref(true);
const errorPagina = ref('');

// Filtros (se reflejan en la URL para poder compartir o volver al mismo historial).
const q = route.query;
const alcance = ref(q.productor ? 'productor' : q.comunidad ? 'comunidad' : 'parcela');
const seleccion = ref(Number(q.parcela || q.productor || q.comunidad) || null);
const periodo = ref(String(q.periodo || 'c0'));
const epoca = ref(['primera', 'segunda'].includes(q.epoca) ? q.epoca : 'todas');
const desde = ref(String(q.desde || ''));
const hasta = ref(String(q.hasta || ''));
const tipo = ref('todos');
const busqueda = ref('');

const eventos = ref([]);
const parcelasDelHistorial = ref([]);
const total = ref(0);
const truncado = ref(false);
const cargando = ref(Boolean(seleccion.value)); // si se abre con ?parcela=…, el esqueleto se ve desde el inicio
const fotosRotas = reactive(new Set());

// ---------- catálogo: productores y comunidades salen de la lista de parcelas (sin otros permisos)
onMounted(async () => {
  cargar(); // el historial no espera a la lista de parcelas

  try {
    const { data } = await parcelaService.listar({ todos: 1 });

    parcelas.value = normalizeList(data);
  } catch (e) {
    errorPagina.value = obtenerMensajeError(e, 'No se pudieron cargar las parcelas. Revisa tu conexión e intenta de nuevo.');
  } finally {
    cargandoCatalogo.value = false;
  }
});

const opcionesSeleccion = computed(() => {
  if (alcance.value === 'parcela') return parcelas.value.map((p) => opcionParcela(p, { cultivo: undefined }));

  const vistos = new Map();

  for (const p of parcelas.value) {
    const productor = p.productor;
    const comunidad = productor?.comunidad;

    if (alcance.value === 'productor' && productor) {
      const previo = vistos.get(productor.id);

      vistos.set(productor.id, {
        valor: productor.id,
        etiqueta: productor.nombre_completo || nombreCortoProductor(productor),
        detalle: `${comunidad?.nombre_comunidad || 'Sin comunidad'} · ${(previo?.n || 0) + 1} ${(previo?.n || 0) + 1 === 1 ? 'parcela' : 'parcelas'}`,
        n: (previo?.n || 0) + 1,
      });
    }

    if (alcance.value === 'comunidad' && comunidad) {
      const previo = vistos.get(comunidad.id);
      const n = (previo?.n || 0) + 1;

      vistos.set(comunidad.id, { valor: comunidad.id, etiqueta: comunidad.nombre_comunidad, detalle: `${comunidad.municipio ? `${comunidad.municipio} · ` : ''}${n} ${n === 1 ? 'parcela' : 'parcelas'}`, n });
    }
  }

  return [...vistos.values()].sort((a, b) => a.etiqueta.localeCompare(b.etiqueta, 'es'));
});

function cambiarAlcance(a) {
  if (alcance.value === a) return;

  alcance.value = a;
  seleccion.value = null;
}

// ---------- periodo: campañas (1-jul a 30-jun por defecto, config/agricola.php), 3 años o rango
const opcionesPeriodo = computed(() => {
  const actual = campanaDe(hoy);
  const mes = String(obtenerMesInicioCampana()).padStart(2, '0');
  const campanas = [0, 1, 2, 3, 4].map((k) => {
    const c = k === 0 ? actual : campanaDe(`${actual.anioInicio - k}-${mes}-01`);

    return { valor: `c${k}`, etiqueta: `Campaña ${c.etiqueta}`, detalle: `${fecha(c.desde)} al ${fecha(c.hasta)}${k === 0 ? ' · en curso' : ''}`, grupo: 'Campaña agrícola' };
  });

  return [
    ...campanas,
    { valor: 'tres', etiqueta: 'Últimos 3 años', detalle: `desde el ${fecha(sumarDias(hoy, -1095))}`, grupo: 'Otros' },
    { valor: 'rango', etiqueta: 'Elegir fechas', detalle: 'rango de hasta 3 años', grupo: 'Otros' },
  ];
});

const rango = computed(() => {
  if (periodo.value === 'tres') return { desde: sumarDias(hoy, -1095), hasta: hoy };
  if (periodo.value === 'rango') return { desde: desde.value || '', hasta: hasta.value || '' };

  const k = Number(String(periodo.value).slice(1)) || 0;
  const actual = campanaDe(hoy);
  const c = k === 0 ? actual : campanaDe(`${actual.anioInicio - k}-${String(obtenerMesInicioCampana()).padStart(2, '0')}-01`);

  return { desde: c.desde, hasta: c.hasta };
});

const errorRango = computed(() => {
  if (periodo.value !== 'rango' || !desde.value || !hasta.value) return '';
  if (hasta.value < desde.value) return 'La fecha final no puede ser anterior a la inicial.';
  if (diasEntre(desde.value, hasta.value) > 1095) return 'El rango no puede superar 3 años.';

  return '';
});

// ---------- carga
let pedido = 0;

async function cargar() {
  if (!seleccion.value || errorRango.value) return;

  const n = ++pedido;

  cargando.value = true;
  errorPagina.value = '';

  try {
    const { data } = await parcelaService.historialAgregado({
      [`id_${alcance.value}`]: seleccion.value,
      desde: rango.value.desde || undefined,
      hasta: rango.value.hasta || undefined,
      epoca: epoca.value === 'todas' ? undefined : epoca.value,
      limite: 500,
    });

    if (n !== pedido) return; // llegó la respuesta de un filtro anterior

    eventos.value = data.eventos || [];
    parcelasDelHistorial.value = data.parcelas || [];
    total.value = data.total || 0;
    truncado.value = Boolean(data.truncado);
  } catch (e) {
    if (n !== pedido) return;

    eventos.value = [];
    errorPagina.value = obtenerMensajeError(e, 'No se pudo cargar el historial. Intenta de nuevo.');
  } finally {
    if (n === pedido) cargando.value = false;
  }
}

watch([alcance, seleccion, periodo, epoca, desde, hasta], () => {
  router.replace({
    query: {
      [alcance.value]: seleccion.value || undefined,
      periodo: periodo.value !== 'c0' ? periodo.value : undefined,
      epoca: epoca.value !== 'todas' ? epoca.value : undefined,
      desde: periodo.value === 'rango' && desde.value ? desde.value : undefined,
      hasta: periodo.value === 'rango' && hasta.value ? hasta.value : undefined,
    },
  });

  if (seleccion.value) cargar();
  else eventos.value = [];
});

// ---------- vista
const varias = computed(() => parcelasDelHistorial.value.length > 1);
const mapaParcelas = computed(() => new Map(parcelasDelHistorial.value.map((p) => [p.id, p])));
const nombreParcela = (id) => {
  const p = mapaParcelas.value.get(id);

  return p ? `${p.nombre_visible} (${p.codigo_parcela})` : 'Parcela';
};

const cuenta = computed(() => Object.fromEntries(TIPOS_EVENTO.map((t) => [t, eventos.value.filter((e) => e.tipo === t).length])));

const pildoras = computed(() => [
  { valor: 'todos', etiqueta: 'Todo', conteo: eventos.value.length },
  ...TIPOS_EVENTO.map((t) => ({ valor: t, etiqueta: ESTILOS_EVENTO[t].plural, conteo: cuenta.value[t] })),
]);

const sinTildes = (t) => String(t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

const visibles = computed(() => {
  const texto = sinTildes(busqueda.value).trim();

  return eventos.value.filter((e) => {
    if (tipo.value !== 'todos' && e.tipo !== tipo.value) return false;
    if (texto && !sinTildes([e.titulo, e.detalle, e.recomendacion, e.estado, varias.value ? nombreParcela(e.id_parcela) : ''].join(' ')).includes(texto)) return false;

    return true;
  });
});

const grupos = computed(() => {
  const lista = [];

  for (const e of visibles.value) {
    const clave = String(e.fecha).slice(0, 7);
    let g = lista.at(-1);

    if (!g || g.clave !== clave) {
      g = { clave, titulo: `${MESES[Number(clave.slice(5, 7)) - 1]} ${clave.slice(0, 4)}`, eventos: [] };
      lista.push(g);
    }

    g.eventos.push(e);
  }

  return lista;
});

const diagnosticos = computed(() => eventos.value.filter((e) => e.tipo === 'diagnostico'));
const confirmados = computed(() => diagnosticos.value.filter((e) => ['Confirmado', 'Corregido'].includes(e.estado)).length);
const alertasActivas = computed(() => eventos.value.filter((e) => e.tipo === 'alerta' && e.estado === 'Activa').length);
const produccion = computed(() => eventos.value.filter((e) => e.tipo === 'cosecha').reduce((s, e) => s + Number(e.cantidad_toneladas || 0), 0));
const ultimaVisita = computed(() => eventos.value.find((e) => e.tipo === 'inspeccion')?.fecha || null);
const ultimaRecomendacion = computed(() => diagnosticos.value.find((e) => e.recomendacion) || null);

// Enfermedad más diagnosticada (sin contar «Sana»).
const conEnfermedad = computed(() => diagnosticos.value.filter((e) => e.enfermedad && !/^sana/i.test(e.enfermedad)));
const diagnosticosConEnfermedad = computed(() => conEnfermedad.value.length);
const enfermedadPrincipal = computed(() => {
  const cuenta = new Map();

  for (const e of conEnfermedad.value) cuenta.set(e.enfermedad, (cuenta.get(e.enfermedad) || 0) + 1);

  const [nombre, veces] = [...cuenta].sort((a, b) => b[1] - a[1])[0] || [];

  return nombre ? { nombre, veces } : null;
});

const estadoSeguimiento = computed(() => {
  if (alertasActivas.value) return { titulo: `${alertasActivas.value} ${alertasActivas.value === 1 ? 'alerta activa' : 'alertas activas'}`, texto: 'Requiere seguimiento en el módulo de Alertas.' };
  if (cuenta.value.alerta) return { titulo: 'Alertas atendidas', texto: 'Ninguna alerta del periodo sigue activa.' };
  if (ultimaVisita.value) return { titulo: 'Sin alertas', texto: `Última visita: ${fecha(ultimaVisita.value)}.` };

  return { titulo: 'Sin seguimiento', texto: 'No hay visitas registradas en el periodo.' };
});

const textoSeleccion = computed(() => opcionesSeleccion.value.find((o) => o.valor === seleccion.value)?.etiqueta || '');
const textoPeriodo = computed(() => {
  const op = opcionesPeriodo.value.find((o) => o.valor === periodo.value);
  const base = periodo.value === 'rango' ? (rango.value.desde && rango.value.hasta ? `${fecha(rango.value.desde)} al ${fecha(rango.value.hasta)}` : 'todas las fechas') : op?.etiqueta || '';

  return `${base}${epoca.value === 'primera' ? ' · primera época (ene–jun)' : epoca.value === 'segunda' ? ' · segunda época (jul–dic)' : ''}`;
});

const resumen = computed(() => {
  if (!seleccion.value || cargando.value || !textoSeleccion.value) return '';

  const n = parcelasDelHistorial.value.length;

  return `${textoSeleccion.value}${alcance.value !== 'parcela' ? ` (${n} ${n === 1 ? 'parcela' : 'parcelas'})` : ''} · ${textoPeriodo.value} · ${numero(eventos.value.length, { decimales: 0 })} ${eventos.value.length === 1 ? 'evento' : 'eventos'}`;
});

// ---------- exportar
async function exportar(formato) {
  try {
    const modulo = await import('@/utils/exportarHistorial');
    const datos = {
      titulo: `${ALCANCES.find((a) => a.valor === alcance.value).etiqueta}: ${textoSeleccion.value}`,
      periodo: textoPeriodo.value,
      filtros: [tipo.value !== 'todos' ? ESTILOS_EVENTO[tipo.value].plural : '', busqueda.value ? `búsqueda «${busqueda.value}»` : ''].filter(Boolean).join(' · '),
      eventos: visibles.value,
      nombreParcela: varias.value ? nombreParcela : null,
      resumen: [
        ['Visitas', numero(cuenta.value.inspeccion, { decimales: 0 })],
        ['Diagnósticos', `${numero(cuenta.value.diagnostico, { decimales: 0 })} (${confirmados.value} confirmados o corregidos)`],
        ['Alertas', `${numero(cuenta.value.alerta, { decimales: 0 })} (${alertasActivas.value} activas)`],
        ['Producción', `${toneladas(produccion.value, 2)} en ${cuenta.value.cosecha} cosechas`],
        ['Enfermedad más diagnosticada', enfermedadPrincipal.value ? `${enfermedadPrincipal.value.nombre} (${enfermedadPrincipal.value.veces})` : '—'],
      ],
    };

    if (formato === 'pdf') await modulo.exportarHistorialPdf(datos, usuarioGuardado());
    else await modulo.exportarHistorialExcel(datos, usuarioGuardado());
  } catch {
    toast.error('No se pudo generar el archivo. Intenta de nuevo.');
  }
}
</script>

<style scoped>
.hf-filtros {
  display: grid;
  gap: 16px;
  margin-bottom: 20px;
  padding: 18px 20px;
  background: var(--f-fff);
  border-radius: 20px;
}

.hf-alcance {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 4px;
  justify-self: start;
  padding: 4px;
  background: var(--f-eef3f0);
  border-radius: 14px;
}

.hf-alcance button {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 40px;
  padding: 0 16px;
  border: 0;
  border-radius: 10px;
  background: transparent;
  color: var(--t-4a6070);
  font-family: inherit;
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
}

.hf-alcance button.is-activo {
  background: var(--f-activo-0d3d2b);
  color: var(--t-activo-fff);
}

.hf-campos {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 14px 16px;
  align-items: start;
}

.hf-campo-ancho {
  grid-column: span 2;
}

.hf-resumen {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
  margin-bottom: 20px;
}

.hf-resumen > div {
  display: grid;
  gap: 4px;
  padding: 16px 18px;
  background: var(--f-fff);
  border-radius: 18px;
}

.hf-resumen span {
  font-size: 12px;
  font-weight: 800;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  color: var(--t-4a6070);
}

.hf-resumen strong {
  font-size: 16px;
  color: var(--t-111827);
}

.hf-resumen small {
  font-size: 13px;
  color: var(--t-4a6070);
}

.hf-resumen__ancho {
  grid-column: 1 / -1;
}

.hf-cargando {
  opacity: 0.45;
  transition: opacity 0.15s ease;
}

.hf-aviso {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0 0 14px;
  padding: 12px 14px;
  border-radius: 14px;
  background: var(--f-fffbeb);
  color: var(--t-92400e);
  font-size: 13px;
  font-weight: 600;
}

.hf-esqueletos {
  display: grid;
  gap: 10px;
}

.hf-esqueletos div {
  height: 72px;
  border-radius: 16px;
  background: linear-gradient(90deg, var(--f-eef2f6) 25%, var(--f-f8fafc) 50%, var(--f-eef2f6) 75%);
  background-size: 200% 100%;
  animation: hf-brillo 1.2s infinite linear;
}

@keyframes hf-brillo {
  to {
    background-position: -200% 0;
  }
}

.hf-linea {
  display: grid;
  gap: 18px;
}

.hf-mes {
  padding: 18px 20px 4px;
  background: var(--f-fff);
  border-radius: 20px;
}

.hf-mes__titulo {
  display: flex;
  align-items: baseline;
  gap: 10px;
  margin: 0 0 14px;
  font-size: 16px;
  font-weight: 800;
  color: var(--t-0d3d2b);
}

.hf-mes__titulo span {
  font-size: 12px;
  font-weight: 600;
  color: var(--t-4a6070);
}

.hf-eventos {
  display: grid;
  margin: 0;
  padding: 0;
  list-style: none;
}

.hf-eventos li {
  position: relative;
  display: flex;
  gap: 12px;
  padding-bottom: 16px;
}

.hf-eventos li:not(:last-child)::before {
  content: '';
  position: absolute;
  left: 15px;
  top: 32px;
  bottom: 0;
  width: 2px;
  background: var(--f-dce6ed);
}

.hf-punto {
  flex: none;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border-radius: 999px;
  color: var(--t-fff);
  font-size: 16px;
}

.hf-evento {
  flex: 1;
  min-width: 0;
}

.hf-evento__cabeza {
  display: flex;
  justify-content: space-between;
  gap: 10px;
  font-size: 14px;
}

.hf-evento__cabeza time {
  flex: none;
  font-size: 12px;
  color: var(--t-4a6070);
}

.hf-evento p {
  margin: 2px 0 4px;
  font-size: 13px;
  color: var(--t-4a6070);
}

.hf-evento__parcela {
  display: flex;
  align-items: center;
  gap: 4px;
  font-weight: 700;
  color: var(--t-0d3d2b) !important;
}

.hf-evento__reco {
  padding: 8px 10px;
  border-left: 3px solid var(--b-a8e6c6);
  background: var(--f-edfaf4);
  border-radius: 0 10px 10px 0;
  color: var(--t-0d3d2b) !important;
}

.hf-evento__pie {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-top: 4px;
}

.hf-evento__pie img {
  width: 56px;
  height: 56px;
  object-fit: cover;
  border-radius: 10px;
}

@media (max-width: 1023px) {
  .hf-campos {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 639px) {
  .hf-campos,
  .hf-resumen {
    grid-template-columns: minmax(0, 1fr);
  }

  .hf-campo-ancho {
    grid-column: auto;
  }

  .hf-filtros,
  .hf-mes {
    padding: 14px;
  }
}
</style>
