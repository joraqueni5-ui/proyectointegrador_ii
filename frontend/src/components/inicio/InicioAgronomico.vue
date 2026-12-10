<template>
  <div class="pagina ia">
    <header class="ia__cabeza">
      <div>
        <h1>{{ saludo }}, {{ nombre }}</h1>
        <p v-if="datos">Campaña {{ datos.encabezado.campana }} · {{ numero(datos.encabezado.parcelas_activas, { decimales: 0 }) }} parcelas activas en {{ numero(datos.encabezado.comunidades, { decimales: 0 }) }} comunidades</p>
      </div>
      <div class="ia__periodo" role="radiogroup" aria-label="Periodo de los indicadores">
        <button v-for="p in PERIODOS" :key="p.valor" type="button" role="radio" :aria-checked="periodo === p.valor" :class="{ 'is-activo': periodo === p.valor }" @click="periodo = p.valor">{{ p.etiqueta }}</button>
      </div>
    </header>

    <p v-if="error" class="aviso-error" role="alert">{{ error }}</p>

    <div v-if="kpis.length" class="ia__kpis" :style="{ '--n': kpis.length }">
      <KpiCard v-for="k in kpis" :key="k.clave" v-bind="k.props" :class="{ 'ia__cargando': cargando }" />
    </div>

    <div class="ia__fila1" :class="{ 'sin-mapa': !puedeVerMapa }">
      <section v-if="puedeVerMapa" class="ia__mapa" aria-labelledby="ia-mapa">
        <header>
          <h2 id="ia-mapa">{{ { sanidad: 'Mapa de sanidad', visitas: 'Mapa de visitas', riesgo: 'Riesgo por clima (próximos 3 días)' }[capa] }}</h2>
          <div class="ia__capas" role="radiogroup" aria-label="Capa del mapa">
            <button v-for="c in CAPAS" :key="c.valor" type="button" role="radio" :aria-checked="capa === c.valor" :class="{ 'is-activo': capa === c.valor }" @click="capa = c.valor">{{ c.etiqueta }}</button>
          </div>
        </header>
        <div class="ia__mapa-caja">
          <ParcelasMapa :parcelas="parcelasMapa" :seleccionada-id="seleccionada" :capa="capa" :riesgo-por-comunidad="riesgoPorComunidad" inicio @seleccionar="(p) => (seleccionada = p.id)" @ver-ficha="(p) => router.push({ path: '/dashboard/parcelas', query: { parcela: p.id } })" />
        </div>
      </section>

      <div class="ia__derecha">
        <RiesgoTizonTarjeta v-if="puedeVerClima()" />
        <ParaHoy :datos="datos?.para_hoy" :cargando="cargando && !datos" :id-usuario="usuario.id" />
      </div>
    </div>

    <DiagnosticosPorValidar v-if="puedeVerDiagnosticos" :diagnosticos="pendientes" :total="totalPendientes" :cargando="cargandoDiag" :puede-validar="puedeValidar" />

    <div v-if="puedeVerAlertas || puedeVerActividad" class="ia__fila3" :class="{ 'una-sola': !(puedeVerAlertas && puedeVerActividad) }">
      <AlertasPorComunidad v-if="puedeVerAlertas" :alertas="tablero" :cargando="cargandoTablero" />
      <ActividadReciente v-if="puedeVerActividad" :diagnosticos="actividad.diagnosticos" :ventas="actividad.ventas" :visitas="actividad.visitas" :cargando="cargandoActividad" />
    </div>
  </div>
</template>

<script setup>
import { saludoLaPaz } from '@/utils/fechas';
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import KpiCard from '@/components/ui/KpiCard.vue';
import ParcelasMapa from '@/components/parcelas/ParcelasMapa.vue';
import ParaHoy from '@/components/inicio/ParaHoy.vue';
import DiagnosticosPorValidar from '@/components/inicio/DiagnosticosPorValidar.vue';
import RiesgoTizonTarjeta from '@/components/inicio/RiesgoTizonTarjeta.vue';
import AlertasPorComunidad from '@/components/inicio/AlertasPorComunidad.vue';
import ActividadReciente from '@/components/inicio/ActividadReciente.vue';
import { puedeVerClima } from '@/utils/riesgoTizon';
import { useRiesgoTizon } from '@/composables/useRiesgoTizon';
import dashboardService from '@/services/modules/dashboardService';
import parcelaService from '@/services/modules/parcelaService';
import diagnosticoService from '@/services/modules/diagnosticoService';
import alertaService from '@/services/modules/alertaService';
import ventaService from '@/services/modules/ventaService';
import inspeccionService from '@/services/modules/inspeccionService';
import { claveSanidad } from '@/utils/sanidad';
import { obtenerMensajeError } from '@/services/errorService';
import { normalizeList } from '@/utils/datos';
import { bolivianos, numero, porcentaje } from '@/utils/formato';
import { tienePermiso, usuarioGuardado } from '@/utils/permisos';

// Inicio de Administrador, Agrónomo, Superadmin (y Agricultor, con lo que su permiso permite).
const router = useRouter();
const usuario = usuarioGuardado();
const puede = (p) => tienePermiso(usuario, p);

const PERIODOS = [
  { valor: 'semana', etiqueta: 'Esta semana' },
  { valor: 'mes', etiqueta: 'Mes' },
  { valor: 'campana', etiqueta: 'Campaña' },
];
const CAPAS = [
  { valor: 'sanidad', etiqueta: 'Sanidad' },
  ...(puedeVerClima() ? [{ valor: 'riesgo', etiqueta: 'Riesgo por clima' }] : []),
  { valor: 'visitas', etiqueta: 'Visitas' },
];

const puedeVerMapa = ['gestionar_parcelas', 'ver_inspecciones', 'ver_diagnosticos', 'ver_alertas', 'ver_reportes'].some(puede);
const puedeVerDiagnosticos = puede('ver_diagnosticos');
const puedeValidar = puede('validar_diagnosticos');
const puedeVerAlertas = puede('ver_alertas');
const puedeVerVentas = puede('gestionar_ventas');
const puedeVerVisitas = puede('ver_inspecciones');
const puedeVerActividad = puedeVerDiagnosticos || puedeVerVentas || puedeVerVisitas;

const { resumen: riesgo, cargar: cargarRiesgo } = useRiesgoTizon();
const riesgoPorComunidad = computed(() => Object.fromEntries((riesgo.value?.comunidades || []).map((c) => [c.id, c.maximo_3_dias])));

const periodo = ref('semana');
const capa = ref('sanidad');
const datos = ref(null);
const cargando = ref(true);
const error = ref('');
const parcelas = ref([]);
const parcelasListas = ref(false);
const parcelasMapa = computed(() => parcelas.value.filter((p) => p.estado !== 'Inactiva'));
const tablero = ref([]);
const cargandoTablero = ref(puedeVerAlertas);
const emitidas = ref(null); // fechas de emisión de todas las alertas (null si no entran en una página)
const actividad = ref({ diagnosticos: [], ventas: [], visitas: [] });
const cargandoActividad = ref(puedeVerActividad);
const seleccionada = ref(null);
const pendientes = ref([]);
const totalPendientes = ref(0);
const cargandoDiag = ref(puedeVerDiagnosticos);

const nombre = String(usuario.name || 'de nuevo').split(' ')[0];
const saludo = saludoLaPaz();

async function cargarInicio() {
  cargando.value = true;
  error.value = '';

  try {
    datos.value = (await dashboardService.inicio({ periodo: periodo.value })).data;
  } catch (e) {
    error.value = obtenerMensajeError(e, 'No se pudo cargar el Inicio. Revisa tu conexión e intenta de nuevo.');
  } finally {
    cargando.value = false;
  }
}

onMounted(() => {
  cargarInicio();
  cargarRiesgo();

  if (puedeVerMapa) {
    parcelaService
      .listar({ todos: 1, resumen: 1 })
      .then(({ data }) => {
        parcelas.value = normalizeList(data);
        parcelasListas.value = true;
      })
      .catch(() => {});
  }

  if (puedeVerAlertas) cargarAlertas();
  if (puedeVerActividad) cargarActividad();

  if (puedeVerDiagnosticos) {
    diagnosticoService
      .listar({ estado_validacion: 'Pendiente', per_page: 4 })
      .then(({ data }) => {
        pendientes.value = data.data || [];
        totalPendientes.value = data.total || 0;
      })
      .catch(() => {})
      .finally(() => (cargandoDiag.value = false));
  }
});

function cargarAlertas() {
  alertaService
    .tablero()
    .then(({ data }) => (tablero.value = normalizeList(data)))
    .catch(() => {})
    .finally(() => (cargandoTablero.value = false));

  alertaService
    .listar({ per_page: 100 })
    .then(({ data }) => {
      if (Number(data.last_page) <= 1) emitidas.value = normalizeList(data).map((a) => String(a.fecha_emision).slice(0, 10));
    })
    .catch(() => {});
}

async function cargarActividad() {
  const pedir = (permitido, llamada) => (permitido ? llamada().then(({ data }) => normalizeList(data)).catch(() => []) : Promise.resolve([]));
  const [diagnosticos, ventas, visitas] = await Promise.all([
    pedir(puedeVerDiagnosticos, () => diagnosticoService.listar({ per_page: 100 })),
    pedir(puedeVerVentas, () => ventaService.listar({ per_page: 6 })),
    pedir(puedeVerVisitas, () => inspeccionService.listar({ per_page: 100 })),
  ]);

  actividad.value = { diagnosticos, ventas, visitas };
  cargandoActividad.value = false;
}

watch(periodo, cargarInicio);

const etiquetaPeriodo = computed(() => datos.value?.periodo?.etiqueta || '');

// Solo los indicadores que el backend devolvió (cada uno según el permiso del rol).
const kpis = computed(() => {
  const k = datos.value?.kpis || {};
  const lista = [];

  if (k.sanas) {
    // Misma clasificación que la leyenda del mapa: sana = último diagnóstico validado sin enfermedad.
    const activas = parcelas.value.filter((p) => p.estado === 'Activa');
    const sanas = activas.filter((p) => claveSanidad(p) === 'sana').length;

    lista.push({
      clave: 'sanas',
      props: {
        etiqueta: 'Parcelas sanas',
        valor: parcelasListas.value && activas.length ? porcentaje((sanas / activas.length) * 100, 0) : '—',
        contexto: parcelasListas.value ? `${sanas} de ${activas.length} activas con diagnóstico validado sano` : 'Calculando…',
        icono: 'ti-leaf',
      },
    });
  }

  if (k.visitas) {
    lista.push({
      clave: 'visitas',
      props: {
        etiqueta: { semana: 'Visitas de la semana', mes: 'Visitas del mes', campana: 'Visitas de la campaña' }[periodo.value],
        valor: `${k.visitas.hechas} / ${k.visitas.programadas}`,
        contexto: `hechas / programadas ${etiquetaPeriodo.value}`,
        serie: k.visitas.serie.map((s) => s.hechas),
        icono: 'ti-clipboard-check',
      },
    });
  }

  if (k.aciertos) {
    lista.push({
      clave: 'aciertos',
      props: {
        etiqueta: 'Aciertos de la IA',
        valor: k.aciertos.pct === null ? '—' : porcentaje(k.aciertos.pct, 0),
        contexto: `${k.aciertos.confirmados} confirmados de ${k.aciertos.validados} validados ${etiquetaPeriodo.value}`,
        serie: k.aciertos.serie.map((s) => (s.validados ? (s.confirmados / s.validados) * 100 : 0)),
        icono: 'ti-sparkles',
      },
    });
  }

  const alertas = datos.value?.para_hoy?.alertas;

  if (alertas) {
    // Alertas emitidas en cada una de las últimas 8 semanas.
    const semanas = datos.value.semanas || [];
    const serie = emitidas.value ? semanas.map((s, n) => emitidas.value.filter((f) => f >= s && (n === semanas.length - 1 || f < semanas[n + 1])).length) : [];

    lista.push({
      clave: 'alertas',
      props: {
        etiqueta: 'Alertas activas',
        valor: numero(alertas.total, { decimales: 0 }),
        contexto: serie.length ? 'hoy · gráfico: emitidas por semana' : 'hoy',
        serie,
        alerta: alertas.total > 0,
        icono: 'ti-bell',
      },
    });
  } else if (k.ventas) {
    lista.push({
      clave: 'ventas',
      props: {
        etiqueta: 'Ventas',
        valor: bolivianos(k.ventas.total_bs),
        contexto: `${etiquetaPeriodo.value} · antes ${bolivianos(k.ventas.anterior_bs)}`,
        variacion: k.ventas.variacion_pct,
        serie: k.ventas.serie.map((s) => s.total),
        icono: 'ti-coins',
      },
    });
  }

  return lista;
});
</script>

<style scoped>
.ia__cabeza {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: space-between;
  gap: 12px 20px;
  margin-bottom: 20px;
}

.ia__cabeza h1 {
  margin: 0;
  font-size: 28px;
  font-weight: 800;
  letter-spacing: -0.02em;
}

.ia__cabeza p {
  margin: 4px 0 0;
  font-size: 14px;
  color: var(--t-4a6070);
}

.ia__periodo,
.ia__capas {
  display: inline-flex;
  padding: 4px;
  background: var(--f-fff);
  border-radius: 12px;
  box-shadow: var(--s-5);
}

.ia__capas {
  background: var(--f-eef3f0);
  box-shadow: none;
}

.ia__periodo button,
.ia__capas button {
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

.ia__periodo button.is-activo,
.ia__capas button.is-activo {
  background: var(--f-activo-0d3d2b);
  color: var(--t-activo-fff);
}

.ia__fila1 {
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
  gap: 18px;
  margin-bottom: 18px;
}

.ia__derecha {
  display: grid;
  gap: 18px;
  align-content: start;
}

.ia__fila3 {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 18px;
  margin-top: 18px;
}

.ia__fila3.una-sola {
  grid-template-columns: minmax(0, 1fr);
}

.ia__fila1.sin-mapa {
  grid-template-columns: minmax(0, 1fr);
}

.ia__mapa {
  display: flex;
  flex-direction: column;
  min-width: 0;
  overflow: hidden;
  gap: 12px;
  padding: 16px;
  background: var(--f-fff);
  border-radius: 20px;
}

.ia__mapa header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.ia__mapa h2 {
  margin: 0;
  font-size: 17px;
  font-weight: 700;
}

.ia__mapa-caja {
  flex: 1;
  min-height: 440px;
  position: relative;
  border-radius: 16px;
  overflow: hidden;
}

.ia__mapa-caja > * {
  position: absolute;
  inset: 0;
}

.ia__kpis {
  display: grid;
  grid-template-columns: repeat(var(--n), minmax(0, 1fr));
  gap: 14px;
  margin-bottom: 18px;
}

.ia__cargando {
  opacity: 0.5;
}

@media (max-width: 1023px) {
  .ia__fila1 {
    grid-template-columns: minmax(0, 1fr);
  }

  .ia__kpis {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .ia__mapa-caja {
    flex: none;
    height: 440px;
  }

  .ia__fila3 {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (max-width: 639px) {
  .ia__cabeza h1 {
    font-size: 23px;
  }

  .ia__mapa-caja {
    min-height: 0;
    height: auto;
  }

  .ia__mapa-caja > * {
    position: relative;
  }

  .ia__kpis {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
