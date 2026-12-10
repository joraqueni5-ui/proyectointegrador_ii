<template>
  <div class="pagina ic">
    <header class="ic__cabeza">
      <div>
        <h1>{{ saludo }}, {{ nombre }}</h1>
        <p>{{ resumen }}</p>
      </div>
      <div v-if="puedeVentas" class="ic__periodo" role="radiogroup" aria-label="Periodo de ventas">
        <button v-for="p in PERIODOS" :key="p.valor" type="button" role="radio" :aria-checked="periodo === p.valor" :class="{ 'is-activo': periodo === p.valor }" @click="periodo = p.valor">{{ p.etiqueta }}</button>
      </div>
    </header>

    <p v-if="error" class="aviso-error" role="alert">{{ error }}</p>

    <div v-if="kpis.length" class="ic__kpis" :style="{ '--n': kpis.length }">
      <KpiCard v-for="k in kpis" :key="k.clave" v-bind="k.props" />
    </div>

    <div class="ic__rejilla">
      <section v-if="puedeVentas" class="ic__tarjeta" aria-labelledby="ic-tend">
        <h2 id="ic-tend">Ventas de los últimos 6 meses</h2>
        <p v-if="!tendencia.some((m) => m.total > 0)" class="ic__nota">Sin ventas en los últimos 6 meses.</p>
        <div v-else class="ic__barras" role="img" :aria-label="`Ventas por mes: ${tendencia.map((m) => `${m.etiqueta} ${bolivianos(m.total)}`).join(', ')}`">
          <div v-for="m in tendencia" :key="m.mes" class="ic__barra" :title="`${m.etiqueta}: ${bolivianos(m.total)} en ${m.cantidad} ${Number(m.cantidad) === 1 ? 'venta' : 'ventas'}`">
            <span class="ic__barra-valor">{{ compacto(m.total) }}</span>
            <span class="ic__barra-pista"><i :style="{ height: m.total > 0 ? `${Math.max(2, (m.total / maxTendencia) * 100)}%` : '0' }"></i></span>
            <span class="ic__barra-mes">{{ m.etiqueta }}</span>
          </div>
        </div>
        <details class="ic__tabla">
          <summary>Ver como tabla</summary>
          <table>
            <thead><tr><th scope="col">Mes</th><th scope="col">Ventas</th><th scope="col">Monto</th></tr></thead>
            <tbody><tr v-for="m in tendencia" :key="m.mes"><td>{{ m.etiqueta }}</td><td>{{ m.cantidad }}</td><td>{{ bolivianos(m.total) }}</td></tr></tbody>
          </table>
        </details>
      </section>

      <section v-if="puedeStock" class="ic__tarjeta" aria-labelledby="ic-stock">
        <header class="ic__tarjeta-cabeza">
          <h2 id="ic-stock">Alertas de stock</h2>
          <RouterLink to="/dashboard/inventario/alertas-stock" class="ic__enlace">Ver todas →</RouterLink>
        </header>
        <p v-if="!alertasStock.length" class="ic__nota">Todo el stock está por encima del mínimo.</p>
        <ul v-else class="ic__lista">
          <li v-for="a in alertasStock.slice(0, 6)" :key="a.id">
            <span class="ic__texto">
              <strong>{{ a.producto?.nombre_producto }}</strong>
              <small>{{ a.almacen?.nombre_almacen ? `${a.almacen.nombre_almacen} · mínimo ${numero(a.stock_minimo)} ${a.producto?.unidad_medida || ''}` : 'Sin inventario en ningún almacén' }}</small>
            </span>
            <span class="ic__cantidad">{{ numero(a.stock_actual) }} {{ a.producto?.unidad_medida || '' }}</span>
            <StatusBadge :tono="TONO_STOCK[a.estado]" :texto="TEXTO_STOCK[a.estado] || a.estado" />
          </li>
        </ul>
      </section>

      <section v-if="puedeCotizaciones" class="ic__tarjeta" aria-labelledby="ic-cot">
        <header class="ic__tarjeta-cabeza">
          <h2 id="ic-cot">Cotizaciones por aprobar</h2>
          <RouterLink to="/dashboard/cotizaciones" class="ic__enlace">Ir a Cotizaciones →</RouterLink>
        </header>
        <p v-if="!cotizaciones.length" class="ic__nota">No hay cotizaciones pendientes.</p>
        <ul v-else class="ic__lista">
          <li v-for="c in cotizaciones" :key="c.id">
            <span class="ic__texto">
              <strong>{{ c.nro_cotizacion }} · {{ c.productor?.nombre_completo }}</strong>
              <small>Emitida {{ fechaRelativa(c.fecha_emision) }}<template v-if="c.fecha_vencimiento"> · vence {{ fechaRelativa(c.fecha_vencimiento) }}</template></small>
            </span>
            <span class="ic__cantidad">{{ bolivianos(c.monto_total) }}</span>
          </li>
        </ul>
      </section>

      <section v-if="puedeMovimientos" class="ic__tarjeta" aria-labelledby="ic-mov">
        <header class="ic__tarjeta-cabeza">
          <h2 id="ic-mov">Movimientos recientes</h2>
          <RouterLink to="/dashboard/inventario/movimientos" class="ic__enlace">Ver todos →</RouterLink>
        </header>
        <p v-if="!movimientos.length" class="ic__nota">Sin movimientos registrados.</p>
        <ul v-else class="ic__lista">
          <li v-for="m in movimientos" :key="m.id">
            <span class="ic__signo" :class="`is-${String(m.tipo).toLowerCase()}`"><i :class="['ti', m.tipo === 'Entrada' ? 'ti-arrow-down-left' : m.tipo === 'Salida' ? 'ti-arrow-up-right' : 'ti-adjustments']" aria-hidden="true"></i></span>
            <span class="ic__texto">
              <strong>{{ m.producto?.nombre_producto }}</strong>
              <small>{{ m.tipo }} · {{ m.almacen?.nombre_almacen }} · {{ fechaRelativa(m.fecha_movimiento) }}</small>
            </span>
            <span class="ic__cantidad">{{ m.tipo === 'Salida' ? '−' : '+' }}{{ numero(m.cantidad) }} {{ m.producto?.unidad_medida || '' }}</span>
          </li>
        </ul>
      </section>
    </div>
  </div>
</template>

<script setup>
import { partesLaPaz } from '@/utils/fechas';
import { saludoLaPaz } from '@/utils/fechas';
import { computed, onMounted, ref, watch } from 'vue';
import KpiCard from '@/components/ui/KpiCard.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import dashboardService from '@/services/modules/dashboardService';
import ventaService from '@/services/modules/ventaService';
import inventarioService from '@/services/modules/inventarioService';
import cotizacionService from '@/services/modules/cotizacionService';
import movimientoService from '@/services/modules/movimientoService';
import { obtenerMensajeError } from '@/services/errorService';
import { normalizeList } from '@/utils/datos';
import { bolivianos, fechaRelativa, numero } from '@/utils/formato';
import { tienePermiso, usuarioGuardado } from '@/utils/permisos';

// Inicio de Comercial y Encargado de almacén: cada bloque aparece solo con el permiso que su
// endpoint exige (ventas, alertas de stock, cotizaciones, movimientos).
const usuario = usuarioGuardado();
const puede = (p) => tienePermiso(usuario, p);
const puedeVentas = puede('gestionar_ventas');
const puedeStock = puede('ver_alertas_stock');
const puedeCotizaciones = puede('gestionar_cotizaciones');
const puedeMovimientos = puede('gestionar_inventario');
const puedeInventario = puede('ver_inventario');

const PERIODOS = [
  { valor: 'semana', etiqueta: 'Esta semana' },
  { valor: 'mes', etiqueta: 'Mes' },
  { valor: 'campana', etiqueta: 'Campaña' },
];
const MESES = ['ene.', 'feb.', 'mar.', 'abr.', 'may.', 'jun.', 'jul.', 'ago.', 'sep.', 'oct.', 'nov.', 'dic.'];
const TONO_STOCK = { sin_stock: 'rojo', bajo_minimo: 'naranja', alerta: 'ambar' };
const TEXTO_STOCK = { sin_stock: 'Sin stock', bajo_minimo: 'Bajo el mínimo', alerta: 'Cerca del mínimo' };

const periodo = ref('mes');
const inicio = ref(null);
const resumenVentas = ref(null);
const resumenInventario = ref(null);
const tendencia = ref([]);
const alertasStock = ref([]);
const cotizaciones = ref([]);
const movimientos = ref([]);
const error = ref('');

const nombre = String(usuario.name || '').split(' ')[0] || 'de nuevo';
const saludo = saludoLaPaz();

const resumen = computed(() => {
  const partes = [];

  if (inicio.value?.para_hoy?.cotizaciones !== undefined) partes.push(`${inicio.value.para_hoy.cotizaciones} cotizaciones por aprobar`);
  if (inicio.value?.para_hoy?.stock_bajo !== undefined) partes.push(`${inicio.value.para_hoy.stock_bajo} productos en el mínimo o sin stock`);

  return partes.join(' · ') || 'Resumen comercial';
});

const seguro = (promesa) => promesa.catch(() => ({ data: null }));

async function cargarInicio() {
  try {
    inicio.value = (await dashboardService.inicio({ periodo: periodo.value })).data;
  } catch (e) {
    error.value = obtenerMensajeError(e, 'No se pudo cargar el Inicio. Revisa tu conexión e intenta de nuevo.');
  }
}

onMounted(async () => {
  cargarInicio();

  const [ventas, tend, inv, alertas, cots, movs] = await Promise.all([
    puedeVentas ? seguro(ventaService.dashboard()) : null,
    puedeVentas ? seguro(ventaService.tendencia({ meses: 6 })) : null,
    puedeInventario ? seguro(inventarioService.dashboard()) : null,
    puedeStock ? seguro(inventarioService.alertas()) : null,
    puedeCotizaciones ? seguro(cotizacionService.listar({ estado: 'Pendiente', per_page: 5 })) : null,
    puedeMovimientos ? seguro(movimientoService.listar({ per_page: 6 })) : null,
  ]);

  resumenVentas.value = ventas?.data || null;
  resumenInventario.value = inv?.data || null;
  // Los 6 meses hasta el actual, con 0 en los meses sin ventas (el eje de tiempo no se salta meses).
  const porMes = new Map(normalizeList(tend?.data || []).map((m) => [String(m.mes), m]));
  const ahoraLP = partesLaPaz();
  const hoy = new Date(ahoraLP.anio, ahoraLP.mes - 1, 1);

  tendencia.value = puedeVentas
    ? Array.from({ length: 6 }, (_, k) => {
        const d = new Date(hoy.getFullYear(), hoy.getMonth() - 5 + k, 1);
        const clave = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
        const m = porMes.get(clave);

        return { mes: clave, total: Number(m?.total) || 0, cantidad: Number(m?.cantidad) || 0, etiqueta: `${MESES[d.getMonth()]} ${String(d.getFullYear()).slice(2)}` };
      })
    : [];
  alertasStock.value = normalizeList(alertas?.data || []);
  cotizaciones.value = normalizeList(cots?.data || []);
  movimientos.value = normalizeList(movs?.data || []);
});

watch(periodo, cargarInicio);

const maxTendencia = computed(() => Math.max(1, ...tendencia.value.map((m) => m.total)));
const compacto = (n) => (n >= 1000 ? `${numero(n / 1000, { decimales: 1 })} mil` : numero(n, { decimales: 0 }));

const kpis = computed(() => {
  const lista = [];
  const v = inicio.value?.kpis?.ventas;
  const ph = inicio.value?.para_hoy || {};

  if (v) {
    lista.push({ clave: 'ventas', props: { etiqueta: 'Ventas', valor: bolivianos(v.total_bs), contexto: `${inicio.value.periodo.etiqueta} · antes ${bolivianos(v.anterior_bs)}`, variacion: v.variacion_pct, serie: v.serie.map((s) => s.total), icono: 'ti-coins' } });
  }

  if (resumenVentas.value) {
    lista.push({
      clave: 'saldos',
      props: {
        etiqueta: 'Saldos por cobrar',
        valor: bolivianos(resumenVentas.value.saldos_pendientes),
        contexto: Number(resumenVentas.value.facturas_vencidas) ? `${resumenVentas.value.facturas_vencidas} ${Number(resumenVentas.value.facturas_vencidas) === 1 ? 'factura vencida' : 'facturas vencidas'}` : 'ninguna factura vencida',
        alerta: Number(resumenVentas.value.facturas_vencidas) > 0,
        icono: 'ti-receipt',
      },
    });
  }

  if (ph.cotizaciones !== undefined) lista.push({ clave: 'cot', props: { etiqueta: 'Cotizaciones por aprobar', valor: numero(ph.cotizaciones, { decimales: 0 }), contexto: 'pendientes de respuesta', icono: 'ti-file-invoice' } });
  if (ph.stock_bajo !== undefined) lista.push({ clave: 'stock', props: { etiqueta: 'En el mínimo o sin stock', valor: numero(ph.stock_bajo, { decimales: 0 }), contexto: 'registros de inventario', alerta: ph.stock_bajo > 0, icono: 'ti-package' } });
  if (resumenInventario.value?.kpis) lista.push({ clave: 'mov', props: { etiqueta: 'Movimientos del mes', valor: numero(resumenInventario.value.kpis.movimientos_mes, { decimales: 0 }), contexto: 'entradas, salidas y ajustes', icono: 'ti-arrows-exchange' } });

  return lista;
});
</script>

<style scoped>
.ic__cabeza {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: space-between;
  gap: 12px 20px;
  margin-bottom: 20px;
}

.ic__cabeza h1 {
  margin: 0;
  font-size: 28px;
  font-weight: 800;
  letter-spacing: -0.02em;
}

.ic__cabeza p {
  margin: 4px 0 0;
  font-size: 14px;
  color: var(--t-4a6070);
}

.ic__periodo {
  display: inline-flex;
  padding: 4px;
  background: var(--f-fff);
  border-radius: 12px;
}

.ic__periodo button {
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

.ic__periodo button.is-activo {
  background: var(--f-activo-0d3d2b);
  color: var(--t-activo-fff);
}

.ic__kpis {
  display: grid;
  grid-template-columns: repeat(var(--n), minmax(0, 1fr));
  gap: 14px;
  margin-bottom: 18px;
}

.ic__rejilla {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 18px;
}

.ic__tarjeta {
  display: grid;
  gap: 12px;
  align-content: start;
  padding: 18px;
  background: var(--f-fff);
  border-radius: 20px;
  min-width: 0;
}

.ic__tarjeta h2 {
  margin: 0;
  font-size: 17px;
  font-weight: 700;
}

.ic__tarjeta-cabeza {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 10px;
}

.ic__enlace {
  color: var(--t-1a5c3e);
  font-size: 13px;
  font-weight: 700;
  text-decoration: none;
}

.ic__nota {
  margin: 0;
  font-size: 13px;
  color: var(--t-4a6070);
}

.ic__barras {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(0, 1fr));
  grid-auto-flow: column;
  gap: 10px;
  height: 200px;
}

.ic__barra {
  display: grid;
  grid-template-rows: auto 1fr auto;
  gap: 4px;
  min-width: 0;
  text-align: center;
}

.ic__barra-valor,
.ic__barra-mes {
  font-size: 11px;
  color: var(--t-4a6070);
  white-space: nowrap;
}

.ic__barra-pista {
  display: flex;
  align-items: flex-end;
  justify-content: center;
  border-bottom: 1px solid var(--b-dce6ed);
}

.ic__barra-pista i {
  display: block;
  width: min(36px, 70%);
  border-radius: 4px 4px 0 0;
  background: var(--f-2f8a5f);
}

.ic__tabla summary {
  font-size: 13px;
  font-weight: 700;
  color: var(--t-1a5c3e);
  cursor: pointer;
}

.ic__tabla table {
  width: 100%;
  margin-top: 8px;
  border-collapse: collapse;
  font-size: 13px;
}

.ic__tabla th,
.ic__tabla td {
  padding: 6px 8px;
  border-bottom: 1px solid var(--b-eef2f6);
  text-align: left;
}

.ic__lista {
  display: grid;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ic__lista li {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 2px;
  border-bottom: 1px solid var(--b-eef2f6);
}

.ic__lista li:last-child {
  border-bottom: 0;
}

.ic__texto {
  display: grid;
  gap: 2px;
  flex: 1;
  min-width: 0;
}

.ic__texto strong {
  font-size: 14px;
}

.ic__texto small {
  font-size: 12px;
  color: var(--t-4a6070);
}

.ic__cantidad {
  flex: none;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.ic__signo {
  flex: none;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border-radius: 10px;
  background: var(--f-eef2f6);
  color: var(--t-4a6070);
}

.ic__signo.is-entrada {
  background: var(--f-edfaf4);
  color: var(--t-166534);
}

.ic__signo.is-salida {
  background: var(--f-fff3e8);
  color: var(--t-9a3412);
}

@media (max-width: 1279px) {
  .ic__kpis {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@media (max-width: 1023px) {
  .ic__rejilla {
    grid-template-columns: minmax(0, 1fr);
  }

  .ic__kpis {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 639px) {
  .ic__kpis {
    grid-template-columns: minmax(0, 1fr);
  }

  .ic__cabeza h1 {
    font-size: 23px;
  }
}
</style>
