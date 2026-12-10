<template>
  <div class="pagina nv">
    <PageHeader
      :titulo="esCotizacion ? 'Nueva cotización' : 'Nueva venta'"
      :migas="[{ texto: 'Comercial' }, { texto: esCotizacion ? 'Cotizaciones' : 'Ventas', to: { name: esCotizacion ? 'cotizaciones' : 'ventas' } }, { texto: esCotizacion ? 'Nueva cotización' : 'Nueva venta' }]"
      :resumen="esCotizacion ? 'La cotización no descuenta stock: queda para aprobar y convertir en venta.' : 'El stock se descuenta del almacén al registrar la venta.'"
    >
      <BaseButton variante="secundario" icono="ti-arrow-left" @click="volver">Volver</BaseButton>
    </PageHeader>

    <div class="nv__cuerpo">
      <div class="nv__izq">
        <!-- CLIENTE -->
        <section class="nv__tarjeta" aria-labelledby="nv-cliente">
          <h2 id="nv-cliente">Cliente</h2>
          <div class="nv__grid">
            <div class="nv__ancho">
              <BaseSelect
                v-model="form.id_productor"
                etiqueta="Productor o cliente"
                obligatorio
                placeholder="Busca por nombre, carnet o comunidad"
                :opciones="opcionesProductor"
                :cargando="cargando"
                :error="errorCampo('id_productor')"
                :mostrar-errores="intento"
              />
            </div>
            <BaseSelect
              v-model="form.id_almacen"
              etiqueta="Almacén de salida"
              obligatorio
              placeholder="Elige el almacén"
              :opciones="opcionesAlmacen"
              :cargando="cargando"
              :error="errorCampo('id_almacen')"
              :mostrar-errores="intento"
            />
            <BaseSelect
              v-model="form.metodo_pago"
              etiqueta="Método de pago"
              obligatorio
              :opciones="METODOS"
            />
            <BaseDate
              v-if="form.metodo_pago === 'Credito' && !esCotizacion"
              v-model="form.fecha_vencimiento"
              etiqueta="Vence el pago"
              :min="hoy"
              ayuda="Opcional. Fecha límite del crédito."
            />
          </div>

          <div v-if="sugerencia" class="nv__sugerencia" role="status">
            <i class="ti ti-bulb" aria-hidden="true"></i>
            <div>
              <p>
                <strong>Sugerencia:</strong> este productor tiene una alerta de <strong>{{ sugerencia.enfermedad.nombre_comun }}</strong> en
                <strong>{{ sugerencia.parcela.nombre }}</strong>.
              </p>
              <p v-if="sugerencia.productos.length" class="nv__sug-prod">
                Recomendado: {{ sugerencia.productos.map((p) => p.nombre_producto + (p.dosis_recomendada ? ` (${p.dosis_recomendada})` : '')).join(', ') }}
              </p>
              <p v-else class="nv__sug-prod">La enfermedad no tiene productos recomendados registrados.</p>
            </div>
            <BaseButton v-if="faltantesSugeridos.length" variante="secundario" icono="ti-plus" @click="agregarSugeridos">Agregar tratamiento recomendado</BaseButton>
          </div>
        </section>

        <!-- PRODUCTOS -->
        <section class="nv__tarjeta" aria-labelledby="nv-productos">
          <h2 id="nv-productos">Productos</h2>
          <div class="nv__lineas">
            <div class="nv__cab" aria-hidden="true">
              <span>Producto</span><span>Cantidad</span><span>Precio (Bs)</span><span>Subtotal</span><span></span>
            </div>
            <div v-for="(l, i) in form.lineas" :key="l.uid" class="nv__linea" :class="{ 'nv__linea--mal': !esCotizacion && excede(l) }">
              <div class="nv__prod">
                <BaseSelect
                  v-model="l.id_producto"
                  :aria-label="`Producto de la línea ${i + 1}`"
                  placeholder="Elige el producto"
                  :opciones="opcionesProducto"
                  :error="errorLinea(i, 'id_producto')"
                  :mostrar-errores="intento"
                  @cambio="alElegirProducto(l)"
                />
                <small v-if="l.id_producto && almacen" :class="stockDe(l.id_producto) > 0 ? 'nv__disp' : 'nv__sin'">
                  {{ stockDe(l.id_producto) > 0 ? `${numero(stockDe(l.id_producto), { decimales: 3 })} ${unidadDe(l.id_producto)} disponibles` : `Sin stock en ${almacen.nombre_almacen}` }}
                </small>
                <small v-if="!esCotizacion && excede(l)" class="nv__excede">{{ textoExcede(l) }}</small>
                <small v-if="vencido(l)" class="nv__vencido"><i class="ti ti-calendar-x"></i>El stock de este almacén venció el {{ fecha(vencimientoDe(l.id_producto)) }}</small>
              </div>
              <BaseInput v-model="l.cantidad" :aria-label="`Cantidad de la línea ${i + 1}`" inputmode="decimal" placeholder="0" :unidad="unidadDe(l.id_producto)" :error="errorLinea(i, 'cantidad')" :mostrar-errores="intento" />
              <BaseInput v-model="l.precio" :aria-label="`Precio de la línea ${i + 1}`" inputmode="decimal" placeholder="0,00" :error="errorLinea(i, 'precio')" :mostrar-errores="intento" />
              <strong class="nv__sub">{{ bolivianos(subtotal(l)) }}</strong>
              <button type="button" class="nv__quitar" :aria-label="`Quitar la línea ${i + 1}`" :disabled="form.lineas.length === 1" @click="quitar(i)"><i class="ti ti-trash"></i></button>
            </div>
          </div>
          <BaseButton variante="fantasma" icono="ti-plus" :disabled="form.lineas.length >= 100" @click="agregar()">Agregar producto</BaseButton>

          <BaseInput v-model="form.observaciones" class="nv__obs" etiqueta="Observaciones" multilinea :filas="2" placeholder="Opcional" :maxlength="1000" />
        </section>
      </div>

      <!-- RESUMEN FIJO -->
      <aside class="nv__resumen" aria-label="Resumen">
        <h2>Resumen</h2>
        <dl>
          <div><dt>Subtotal</dt><dd>{{ bolivianos(subtotalTotal) }}</dd></div>
          <div class="nv__desc">
            <dt><label for="nv-descuento">Descuento</label></dt>
            <dd><BaseInput id="nv-descuento" v-model="form.descuento" inputmode="decimal" placeholder="0,00" unidad="Bs" :error="errorCampo('descuento')" :mostrar-errores="true" /></dd>
          </div>
          <div class="nv__total"><dt>Total</dt><dd>{{ bolivianos(total) }}</dd></div>
        </dl>

        <div v-if="erroresVisibles.length" class="nv__errores" role="alert">
          <strong>Para continuar, corrige:</strong>
          <ul><li v-for="e in erroresVisibles" :key="e">{{ e }}</li></ul>
        </div>
        <p v-if="errorServidor" class="nv__errores" role="alert">{{ errorServidor }}</p>

        <BaseButton v-if="!esCotizacion" bloque icono="ti-check" :cargando="guardando === 'venta'" :disabled="Boolean(errores.length) || Boolean(guardando)" @click="intentarVenta">
          Registrar venta
        </BaseButton>
        <BaseButton
          v-if="puedeCotizar"
          bloque
          :variante="esCotizacion ? 'primario' : 'secundario'"
          icono="ti-file-description"
          :cargando="guardando === 'cotizacion'"
          :disabled="Boolean(erroresCotizacion.length) || Boolean(guardando)"
          @click="guardarCotizacion"
        >
          {{ esCotizacion ? 'Guardar cotización' : 'Guardar como cotización' }}
        </BaseButton>
        <p class="nv__nota">Una cotización no descuenta stock y vence en {{ diasValidez }} días. Se puede convertir en venta una sola vez.</p>
      </aside>
    </div>

    <ConfirmDialog
      v-model="confirmarVencidos"
      titulo="Hay productos vencidos"
      :mensaje="`El stock de ${nombresVencidos} en ${almacen?.nombre_almacen || 'el almacén'} tiene fecha de vencimiento pasada. ¿Registrar la venta de todos modos?`"
      texto-confirmar="Sí, registrar la venta"
      :cargando="guardando === 'venta'"
      @confirmar="registrarVenta"
    />
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseDate from '@/components/ui/BaseDate.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import ventaService from '@/services/modules/ventaService';
import cotizacionService from '@/services/modules/cotizacionService';
import productoService from '@/services/modules/productoService';
import productorService from '@/services/modules/productorService';
import almacenService from '@/services/modules/almacenService';
import { obtenerMensajeError } from '@/services/errorService';
import { useToast } from '@/composables/useToast';
import { tienePermiso, usuarioGuardado } from '@/utils/permisos';
import { opcionAlmacen, opcionProducto, opcionProductor } from '@/utils/opcionesSelect';
import { bolivianos, fecha, numero } from '@/utils/formato';
import { hoyIso, sumarDias } from '@/utils/fechas';
import { aNumero, decimalesDe } from '@/utils/numeros';

const METODOS = [
  { valor: 'Efectivo', etiqueta: 'Efectivo' },
  { valor: 'Transferencia', etiqueta: 'Transferencia' },
  { valor: 'QR', etiqueta: 'QR' },
  { valor: 'Credito', etiqueta: 'Crédito' },
  { valor: 'Otro', etiqueta: 'Otro' },
];

const route = useRoute();
const router = useRouter();
const toast = useToast();
const usuario = usuarioGuardado();
const puedeVender = tienePermiso(usuario, 'gestionar_ventas');
const puedeCotizar = tienePermiso(usuario, 'gestionar_cotizaciones');
const esCotizacion = computed(() => route.query.tipo === 'cotizacion' || !puedeVender);

const hoy = hoyIso();
let contador = 0;
const nuevaLinea = (datos = {}) => ({ uid: ++contador, id_producto: null, cantidad: '', precio: '', ...datos });

const form = reactive({ id_productor: null, id_almacen: null, metodo_pago: 'Efectivo', fecha_vencimiento: '', descuento: '', observaciones: '', lineas: [nuevaLinea()] });

const productores = ref([]);
const productos = ref([]);
const almacenes = ref([]);
const cargando = ref(true);
const sugerencias = ref([]);
const intento = ref(false);
const guardando = ref('');
const errorServidor = ref('');
const erroresServidor = reactive({});
const confirmarVencidos = ref(false);
const diasValidez = ref(15);

const opcionesProductor = computed(() => productores.value.filter((p) => p.activo !== false).map(opcionProductor));
const almacenesActivos = computed(() => almacenes.value.filter((a) => a.estado === 'Activo' || a.estado === undefined));
const opcionesAlmacen = computed(() => almacenesActivos.value.map(opcionAlmacen));
const almacen = computed(() => almacenesActivos.value.find((a) => a.id === form.id_almacen) || null);
const producto = (id) => productos.value.find((p) => p.id === id) || null;
const unidadDe = (id) => producto(id)?.unidad_medida || '';

const inventarioDe = (idProducto, idAlmacen = form.id_almacen) => (producto(idProducto)?.inventarios || []).find((i) => i.id_almacen === idAlmacen) || null;
const stockDe = (idProducto) => Number(inventarioDe(idProducto)?.stock_actual ?? 0);
const vencimientoDe = (idProducto) => inventarioDe(idProducto)?.fecha_vencimiento || null;

const opcionesProducto = computed(() =>
  productos.value
    .filter((p) => p.activo !== false)
    .map((p) => (almacen.value ? opcionProducto(p, { almacen: almacen.value.nombre_almacen, stock: stockDe(p.id) }) : opcionProducto(p))),
);

const cantidadDe = (l) => aNumero(l.cantidad);
const precioDe = (l) => aNumero(l.precio);
const subtotal = (l) => {
  const c = cantidadDe(l);
  const p = precioDe(l);

  return Number.isFinite(c) && Number.isFinite(p) && c > 0 && p > 0 ? Math.round(c * p * 100) / 100 : 0;
};

const subtotalTotal = computed(() => Math.round(form.lineas.reduce((s, l) => s + subtotal(l), 0) * 100) / 100);
const descuentoNum = computed(() => {
  const d = aNumero(form.descuento);

  return d === null ? 0 : d;
});
const total = computed(() => Math.max(0, Math.round((subtotalTotal.value - (Number.isFinite(descuentoNum.value) ? descuentoNum.value : 0)) * 100) / 100));

// Cantidad pedida de un producto sumando todas sus líneas (dos líneas del mismo producto comparten stock).
const pedidoDe = (idProducto) => form.lineas.filter((x) => x.id_producto === idProducto).reduce((s, x) => s + (Number.isFinite(cantidadDe(x)) ? cantidadDe(x) : 0), 0);
const excede = (l) => Boolean(l.id_producto && almacen.value && pedidoDe(l.id_producto) > stockDe(l.id_producto));
const vencido = (l) => {
  const v = vencimientoDe(l.id_producto);

  return Boolean(l.id_producto && v && v < hoy && stockDe(l.id_producto) > 0);
};

function textoExcede(l) {
  const otro = almacenesActivos.value
    .filter((a) => a.id !== form.id_almacen)
    .map((a) => ({ a, stock: Number(inventarioDe(l.id_producto, a.id)?.stock_actual ?? 0) }))
    .sort((x, y) => y.stock - x.stock)[0];
  const hay = stockDe(l.id_producto);
  const base = hay > 0
    ? `Solo hay ${numero(hay, { decimales: 3 })} ${unidadDe(l.id_producto)} en ${almacen.value?.nombre_almacen}.`
    : `No hay stock en ${almacen.value?.nombre_almacen}.`;

  return otro && otro.stock > 0 ? `${base} ${otro.a.nombre_almacen} tiene ${numero(otro.stock, { decimales: 3 })} ${unidadDe(l.id_producto)}.`.replace(/\s+\./, '.') : base;
}

// Errores por campo (frontend). El backend vuelve a validar todo y recalcula el total.
const erroresLineas = computed(() =>
  form.lineas.map((l) => {
    const e = {};
    const c = cantidadDe(l);
    const p = precioDe(l);

    if (!l.id_producto) e.id_producto = 'Elige el producto.';
    if (c === null) e.cantidad = 'Escribe la cantidad.';
    else if (!Number.isFinite(c) || c <= 0) e.cantidad = 'Debe ser mayor a 0.';
    else if (decimalesDe(l.cantidad) > 3) e.cantidad = 'Máximo 3 decimales.';
    else if (c > 1000000) e.cantidad = 'Máximo 1.000.000.';
    if (p === null) e.precio = 'Escribe el precio.';
    else if (!Number.isFinite(p) || p < 0.01) e.precio = 'Debe ser mayor a 0.';
    else if (decimalesDe(l.precio) > 2) e.precio = 'Máximo 2 decimales.';
    else if (p > 9999999) e.precio = 'Máximo 9.999.999 Bs.';

    return e;
  }),
);

function listaErrores(conStock) {
  const lista = [];

  if (!form.id_productor) lista.push('Elige el productor o cliente.');
  if (!form.id_almacen) lista.push('Elige el almacén de salida.');

  const CAMPO = { id_producto: 'producto', cantidad: 'cantidad', precio: 'precio' };

  erroresLineas.value.forEach((e, i) => {
    const textos = Object.entries(e).map(([k, t]) => (k === 'id_producto' ? t : `${CAMPO[k]}: ${t.charAt(0).toLowerCase()}${t.slice(1)}`));

    if (textos.length) lista.push(`Línea ${i + 1}, ${textos.join(' ')}`);
  });

  if (conStock) {
    const vistos = new Set();

    for (const l of form.lineas) {
      if (excede(l) && !vistos.has(l.id_producto)) {
        vistos.add(l.id_producto);
        lista.push(`${producto(l.id_producto)?.nombre_producto}: la cantidad supera el stock del almacén.`);
      }
    }
  }

  if (!Number.isFinite(descuentoNum.value) || descuentoNum.value < 0) lista.push('El descuento debe ser un número igual o mayor a 0.');
  else if (decimalesDe(form.descuento) > 2) lista.push('El descuento admite como máximo 2 decimales.');
  else if (descuentoNum.value > subtotalTotal.value) lista.push('El descuento no puede superar el subtotal.');

  return lista;
}

const errores = computed(() => listaErrores(true));
const erroresCotizacion = computed(() => listaErrores(false));
const erroresVisibles = computed(() => (intento.value || form.lineas.some((l) => l.id_producto) ? (esCotizacion.value ? erroresCotizacion.value : errores.value) : []));

const errorCampo = (campo) => erroresServidor[campo] || (campo === 'id_productor' && !form.id_productor ? 'Elige el productor o cliente.' : campo === 'id_almacen' && !form.id_almacen ? 'Elige el almacén de salida.' : '');
const errorLinea = (i, campo) => erroresServidor[`detalles.${i}.${campo === 'precio' ? 'precio_unitario' : campo}`] || erroresLineas.value[i]?.[campo] || '';

const sugerencia = computed(() => sugerencias.value[0] || null);
// Productos recomendados que aún no están en la venta. Si ya hay almacén, solo los que tienen stock en él
// (si ninguno tiene, se ofrecen todos para que el aviso de stock diga dónde hay).
const faltantesSugeridos = computed(() => {
  const todos = (sugerencia.value?.productos || []).filter((p) => productos.value.some((x) => x.id === p.id) && !form.lineas.some((l) => l.id_producto === p.id));
  const conStock = form.id_almacen ? todos.filter((p) => stockDe(p.id) > 0) : todos;

  return conStock.length ? conStock : todos;
});
const nombresVencidos = computed(() => [...new Set(form.lineas.filter(vencido).map((l) => producto(l.id_producto)?.nombre_producto))].join(', '));

function agregar(datos = {}) {
  form.lineas.push(nuevaLinea(datos));
}

function quitar(i) {
  if (form.lineas.length > 1) form.lineas.splice(i, 1);
}

function alElegirProducto(l) {
  const p = producto(l.id_producto);

  if (p && (l.precio === '' || l.precio === null)) l.precio = numero(p.precio_unitario, { decimales: 2, fijos: true }).replace(/\./g, '');
}

function agregarSugeridos() {
  for (const p of faltantesSugeridos.value) {
    const vacia = form.lineas.find((l) => !l.id_producto);
    const datos = { id_producto: p.id, cantidad: '1', precio: numero(p.precio_unitario, { decimales: 2, fijos: true }).replace(/\./g, '') };

    if (vacia) Object.assign(vacia, datos);
    else agregar(datos);
  }

  toast.info('Se agregó el tratamiento recomendado. Revisa las cantidades.');
}

watch(
  () => form.id_productor,
  async (id) => {
    sugerencias.value = [];

    if (!id) return;

    try {
      const { data } = await ventaService.sugerencias(id);

      if (form.id_productor === id) sugerencias.value = Array.isArray(data) ? data : [];
    } catch {
      // La sugerencia es una ayuda: si falla, la venta se registra igual.
    }
  },
);

watch(form, () => {
  for (const k of Object.keys(erroresServidor)) delete erroresServidor[k];
  errorServidor.value = '';
}, { deep: true });

function cuerpo(tipo) {
  const datos = {
    id_productor: form.id_productor,
    metodo_pago: form.metodo_pago,
    descuento: descuentoNum.value || 0,
    observaciones: String(form.observaciones || '').trim() || null,
    detalles: form.lineas.map((l) => ({ id_producto: l.id_producto, id_almacen: form.id_almacen, cantidad: cantidadDe(l), precio_unitario: precioDe(l) })),
  };

  if (tipo === 'venta') {
    datos.tipo = 'Venta';
    datos.estado = form.metodo_pago === 'Credito' ? 'Pendiente' : 'Pagada';

    if (form.metodo_pago === 'Credito' && form.fecha_vencimiento) datos.fecha_vencimiento = form.fecha_vencimiento;
  } else {
    datos.fecha_vencimiento = sumarDias(hoy, diasValidez.value);
  }

  return datos;
}

function mostrarErroresServidor(e, defecto) {
  const del = e?.response?.data?.errors || {};

  for (const [campo, lista] of Object.entries(del)) erroresServidor[campo] = Array.isArray(lista) ? lista[0] : String(lista);

  errorServidor.value = Object.keys(del).length ? 'El servidor rechazó algunos datos: revisa los campos marcados.' : obtenerMensajeError(e, defecto);
}

function intentarVenta() {
  intento.value = true;

  if (errores.value.length || guardando.value) return;

  if (form.lineas.some(vencido)) {
    confirmarVencidos.value = true;

    return;
  }

  registrarVenta();
}

async function registrarVenta() {
  if (guardando.value) return;

  guardando.value = 'venta';

  try {
    const { data } = await ventaService.crear(cuerpo('venta'));
    const venta = data?.venta ?? data;

    confirmarVencidos.value = false;
    toast.exito(`Venta registrada por ${bolivianos(venta?.monto_total ?? total.value)}.`);
    router.push({ name: 'ventas', query: venta?.id ? { comprobante: venta.id } : {} });
  } catch (e) {
    confirmarVencidos.value = false;
    mostrarErroresServidor(e, 'No se pudo registrar la venta.');
  } finally {
    guardando.value = '';
  }
}

async function guardarCotizacion() {
  intento.value = true;

  if (erroresCotizacion.value.length || guardando.value) return;

  guardando.value = 'cotizacion';

  try {
    await cotizacionService.crear(cuerpo('cotizacion'));
    toast.exito('Cotización guardada.');
    router.push({ name: 'cotizaciones' });
  } catch (e) {
    mostrarErroresServidor(e, 'No se pudo guardar la cotización.');
  } finally {
    guardando.value = '';
  }
}

function volver() {
  router.push({ name: esCotizacion.value ? 'cotizaciones' : 'ventas' });
}

onMounted(async () => {
  try {
    const [pr, pd, al, res] = await Promise.all([
      productorService.listar({ todos: true }),
      productoService.listar({ todos: true }),
      almacenService.listar({ todos: true }),
      puedeCotizar ? cotizacionService.resumen().catch(() => ({ data: {} })) : Promise.resolve({ data: {} }),
    ]);

    productores.value = Array.isArray(pr.data) ? pr.data : pr.data?.data ?? [];
    productos.value = Array.isArray(pd.data) ? pd.data : pd.data?.data ?? [];
    almacenes.value = Array.isArray(al.data) ? al.data : al.data?.data ?? [];
    diasValidez.value = Number(res.data?.dias_validez) || 15;

    if (almacenesActivos.value.length === 1) form.id_almacen = almacenesActivos.value[0].id;

    if (route.query.productor) form.id_productor = Number(route.query.productor);
  } catch (e) {
    errorServidor.value = obtenerMensajeError(e, 'No se pudieron cargar productores, productos y almacenes.');
  } finally {
    cargando.value = false;
  }
});
</script>

<style scoped>
.nv { display: grid; gap: 16px; }
.nv__cuerpo { display: grid; grid-template-columns: minmax(0, 1fr) 340px; gap: 18px; align-items: start; }
.nv__izq { display: grid; gap: 16px; min-width: 0; }
.nv__tarjeta { background: var(--f-fff); border: 1px solid var(--b-e3ebe6); border-radius: 20px; padding: 18px; display: grid; gap: 14px; min-width: 0; }
.nv__tarjeta h2, .nv__resumen h2 { margin: 0; font-size: 16px; font-weight: 800; color: var(--t-111827); }
.nv__grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 14px; }
.nv__ancho { grid-column: 1 / -1; }
.nv__sugerencia { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; padding: 12px 14px; border-radius: 14px; background: var(--f-edfaf4); border: 1px solid var(--b-a8e6c6); color: var(--t-0d3d2b); }
.nv__sugerencia > i { font-size: 20px; color: var(--t-1a5c3e); }
.nv__sugerencia > div { flex: 1 1 260px; }
.nv__sugerencia p { margin: 0; font-size: 13px; }
.nv__sug-prod { color: var(--t-4a6070); margin-top: 2px !important; }
.nv__lineas { display: grid; gap: 8px; }
.nv__cab, .nv__linea { display: grid; grid-template-columns: minmax(0, 2.4fr) minmax(90px, 1fr) minmax(90px, 1fr) 130px 40px; gap: 10px; align-items: start; }
.nv__cab { font-size: 12px; font-weight: 700; color: var(--t-4a6070); text-transform: uppercase; letter-spacing: .02em; padding: 0 4px; }
.nv__linea { padding: 10px; border-radius: 14px; border: 1px solid var(--b-e3ebe6); }
.nv__linea--mal { border-color: var(--b-b91c1c); background: var(--f-fffafa); }
.nv__prod { display: grid; gap: 4px; min-width: 0; }
.nv__disp { color: var(--t-166534); font-weight: 700; font-size: 12px; }
.nv__sin { color: var(--t-92400e); font-weight: 700; font-size: 12px; }
.nv__excede { color: var(--t-b91c1c); font-weight: 700; font-size: 12px; }
.nv__vencido { display: flex; gap: 4px; align-items: center; color: var(--t-92400e); font-weight: 700; font-size: 12px; }
.nv__sub { padding-top: 12px; text-align: right; color: var(--t-111827); white-space: nowrap; }
.nv__quitar { margin-top: 6px; width: 36px; height: 36px; border: 1px solid var(--b-e3ebe6); border-radius: 10px; background: var(--f-fff); color: var(--t-b91c1c); cursor: pointer; }
.nv__quitar:disabled { color: var(--t-cbd5e1); cursor: not-allowed; }
.nv__obs { margin-top: 4px; }
.nv__resumen { position: sticky; top: 88px; background: var(--f-fff); border: 1px solid var(--b-e3ebe6); border-radius: 20px; padding: 18px; display: grid; gap: 12px; }
.nv__resumen dl { margin: 0; display: grid; gap: 10px; }
.nv__resumen dl > div { display: flex; justify-content: space-between; align-items: center; gap: 10px; }
.nv__resumen dt { color: var(--t-4a6070); font-weight: 600; font-size: 14px; }
.nv__resumen dd { margin: 0; font-weight: 700; color: var(--t-111827); }
.nv__desc dd { width: 150px; }
.nv__total { border-top: 1px solid var(--b-e3ebe6); padding-top: 10px; }
.nv__total dt { color: var(--t-111827); font-weight: 800; }
.nv__total dd { font-size: 26px; font-weight: 800; color: var(--t-0d3d2b); }
.nv__errores { margin: 0; padding: 10px 12px; border-radius: 12px; background: var(--f-fef2f2); color: var(--t-b91c1c); font-size: 13px; }
.nv__errores ul { margin: 6px 0 0; padding-left: 18px; }
.nv__nota { margin: 0; font-size: 12px; color: var(--t-4a6070); }
@media (max-width: 1100px) {
  .nv__cuerpo { grid-template-columns: minmax(0, 1fr); }
  .nv__resumen { position: static; }
}
@media (max-width: 700px) {
  .nv__grid { grid-template-columns: minmax(0, 1fr); }
  .nv__cab { display: none; }
  .nv__linea { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
  .nv__prod { grid-column: 1 / -1; }
  .nv__sub { grid-column: 1; text-align: left; padding-top: 6px; }
  .nv__quitar { justify-self: end; margin-top: 0; }
}
</style>
