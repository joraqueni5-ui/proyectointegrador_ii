import { createRouter, createWebHistory } from 'vue-router';
import { obtenerRolNombre, tienePermiso, usuarioGuardado } from '@/utils/permisos';

// ── Auth ───────────────────────────────────────────────────────────────────
import LoginView from '../views/auth/LoginView.vue';
import OtpView from '../views/auth/OtpView.vue';

// ── Dashboard ──────────────────────────────────────────────────────────────
// El layout se carga de entrada; cada pantalla, recién cuando se abre (carga diferida, B13).
import DashboardLayout from '../components/layout/DashboardLayout.vue';

const routes = [
  // ── Auth ─────────────────────────────────────────────────────────────────
  {
    path: '/',
    component: LoginView,
    name: 'login',
    meta: { guestOnly: true },
  },

  // Sistema interno: no hay registro público
  {
    path: '/register',
    redirect: { name: 'login' },
  },

  {
    path: '/verificar-otp',
    component: OtpView,
    name: 'otp',
    meta: { guestOnly: true, requiresPendingOtp: true },
    props: (route) => ({ email: route.query.email }),
  },

  // ── Dashboard ────────────────────────────────────────────────────────────
  {
    path: '/dashboard',
    component: DashboardLayout,
    meta: { requiresAuth: true },
    children: [
      {
        path: '',
        component: () => import('../views/dashboard/HomeView.vue'),
        name: 'home',
      },
      {
        path: 'perfil',
        component: () => import('../views/dashboard/ProfileView.vue'),
        name: 'perfil',
      },

      // ── Comercial / Inventario ───────────────────────────────────────────
      {
        path: 'inventario',
        component: () => import('../views/dashboard/comercial/InventarioView.vue'),
        name: 'inventario',
        meta: { permiso: 'ver_inventario' },
      },
      {
        path: 'inventario/productos',
        component: () => import('../views/dashboard/comercial/inventario/ProductosView.vue'),
        name: 'inventario-productos',
        meta: { permiso: 'gestionar_productos' },
      },
      {
        path: 'inventario/almacenes',
        component: () => import('../views/dashboard/comercial/inventario/AlmacenesView.vue'),
        name: 'inventario-almacenes',
        meta: { permiso: 'gestionar_almacenes' },
      },
      {
        path: 'inventario/movimientos',
        component: () => import('../views/dashboard/comercial/inventario/MovimientosView.vue'),
        name: 'inventario-movimientos',
        meta: { permiso: 'gestionar_movimientos' },
      },
      {
        path: 'inventario/alertas-stock',
        component: () => import('../views/dashboard/comercial/inventario/AlertasStockView.vue'),
        name: 'inventario-alertas-stock',
        meta: { permiso: 'ver_alertas_stock' },
      },
      {
        path: 'ventas',
        component: () => import('../views/dashboard/comercial/VentasView.vue'),
        name: 'ventas',
        meta: { permiso: 'gestionar_ventas' },
      },
      {
        path: 'ventas/nueva',
        component: () => import('../views/dashboard/comercial/NuevaVentaView.vue'),
        name: 'nueva-venta',
        meta: { permiso: ['gestionar_ventas', 'gestionar_cotizaciones'] },
      },
      {
        path: 'cotizaciones',
        component: () => import('../views/dashboard/comercial/CotizacionesView.vue'),
        name: 'cotizaciones',
        meta: { permiso: 'gestionar_cotizaciones' },
      },
      {
        path: 'reportes',
        component: () => import('../views/dashboard/comercial/ReportesView.vue'),
        name: 'reportes',
        meta: { permiso: 'ver_reportes' },
      },

      // ── Admin ────────────────────────────────────────────────────────────
      {
        path: 'usuarios',
        component: () => import('../views/dashboard/admin/UsersView.vue'),
        name: 'usuarios',
        meta: { permiso: 'gestionar_usuarios' },
      },
      // Guía interna de componentes: solo Superadmin y solo en desarrollo (no entra en el build de producción).
      ...(import.meta.env.DEV || import.meta.env.VITE_MOSTRAR_GUIA_UI === 'true'
        ? [{
            path: 'guia-ui',
            component: () => import('../views/dashboard/admin/GuiaUiView.vue'),
            name: 'guia-ui',
            meta: { rol: 'Superadmin' },
          }]
        : []),

      // ── Agrícola ─────────────────────────────────────────────────────────
      {
        path: 'comunidades',
        component: () => import('../views/dashboard/agricola/ComunidadesView.vue'),
        name: 'comunidades',
        meta: { permiso: 'gestionar_productores' },
      },
      {
        path: 'productores',
        component: () => import('../views/dashboard/agricola/ProductoresView.vue'),
        name: 'productores',
        meta: { permiso: 'gestionar_productores' },
      },
      {
        path: 'parcelas',
        component: () => import('../views/dashboard/agricola/ParcelasView.vue'),
        name: 'parcelas',
        meta: { permiso: 'gestionar_parcelas' },
      },
      {
        path: 'historial-fitosanitario',
        name: 'historial-fitosanitario',
        component: () => import('../views/dashboard/agricola/HistorialFitosanitarioView.vue'),
        meta: { permiso: 'gestionar_parcelas' },
      },
      {
        path: 'cosechas',
        component: () => import('../views/dashboard/agricola/CosechasView.vue'),
        name: 'cosechas',
        meta: { permiso: 'registrar_cosechas' },
      },
      {
        path: 'cultivos',
        name: 'cultivos',
        component: () => import('@/views/dashboard/agricola/CultivosView.vue'),
        meta: { permiso: 'gestionar_parcelas' },
      },

      // ── Diagnóstico ──────────────────────────────────────────────────────
      {
        path: 'inspecciones',
        component: () => import('../views/dashboard/diagnostico/InspeccionesView.vue'),
        name: 'inspecciones',
        meta: { permiso: 'ver_inspecciones' },
      },
      {
        path: 'diagnosticos',
        component: () => import('../views/dashboard/diagnostico/DiagnosticosView.vue'),
        name: 'diagnosticos',
        meta: { permiso: 'ver_diagnosticos' },
      },
      {
        path: 'diagnosticos/nuevo',
        component: () => import('../views/dashboard/diagnostico/NuevoDiagnosticoView.vue'),
        name: 'nuevo-diagnostico',
        meta: { permiso: 'crear_diagnosticos' },
      },
      {
        path: 'diagnosticos/validar/:id?',
        component: () => import('../views/dashboard/diagnostico/ValidacionView.vue'),
        name: 'validacion-diagnosticos',
        meta: { permiso: 'validar_diagnosticos' },
      },
      {
        path: 'desempeno-modelo',
        component: () => import('../views/dashboard/diagnostico/DesempenoModeloView.vue'),
        name: 'desempeno-modelo',
        meta: { permiso: { todos: ['ver_diagnosticos', 'ver_reportes'] } },
      },
      {
        path: 'alertas',
        component: () => import('../views/dashboard/diagnostico/AlertasView.vue'),
        name: 'alertas',
        meta: { permiso: 'ver_alertas' },
      },
      {
        path: 'enfermedades',
        component: () => import('../views/dashboard/diagnostico/EnfermedadesView.vue'),
        name: 'enfermedades',
        meta: { permiso: 'gestionar_enfermedades' },
      },
      {
        // B10: los reportes fitosanitarios viven ahora en la pantalla única de reportes.
        path: 'reportes-fitosanitarios',
        name: 'reportes-fitosanitarios',
        redirect: { name: 'reportes', query: { reporte: 'general' } },
      },
    ],
  },

  // ── Cámara guiada del técnico (B12): pantalla completa, sin menú ─────────
  {
    path: '/camara/:inspeccion(\\d+)',
    component: () => import('../views/movil/CamaraGuiadaView.vue'),
    name: 'camara-guiada',
    meta: { requiresAuth: true, permiso: 'crear_diagnosticos' },
  },

  // ── Ruta no encontrada ───────────────────────────────────────────────────
  {
    path: '/:pathMatch(.*)*',
    redirect: { name: 'login' },
  },
];

const router = createRouter({
  history: createWebHistory(),
  routes,
});

// ── Helpers ────────────────────────────────────────────────────────────────
function tieneOtpPendiente() {
  return Boolean(localStorage.getItem('pending_email'));
}

// ── Guards ────────────────────────────────────────────────────────────────
router.beforeEach((to, from, next) => {
  const token = localStorage.getItem('user_token');
  const userData = usuarioGuardado();

  const requiereAuth = to.matched.some((route) => route.meta.requiresAuth);
  const soloInvitado = to.matched.some((route) => route.meta.guestOnly);
  const requiereOtpPendiente = to.matched.some((route) => route.meta.requiresPendingOtp);

  const permisoNecesario = to.matched
    .map((route) => route.meta.permiso)
    .filter(Boolean)
    .at(-1);

  const rolNecesario = to.matched
    .map((route) => route.meta.rol)
    .filter(Boolean)
    .at(-1);

  // 1. Si intenta entrar al dashboard sin token, vuelve al login
  if (requiereAuth && !token) {
    return next({ name: 'login' });
  }

  // 2. Si intenta entrar a OTP sin login pendiente, vuelve al login
  if (requiereOtpPendiente && !token && !tieneOtpPendiente()) {
    return next({ name: 'login' });
  }

  // 3. Si ya tiene token y entra a login u OTP, va al dashboard
  if (soloInvitado && token) {
    return next({ name: 'home' });
  }

  // 4. Si la ruta pide permiso y el usuario no lo tiene, va al home
  if (requiereAuth && permisoNecesario && !tienePermiso(userData, permisoNecesario)) {
    return next(to.name !== 'home' ? { name: 'home' } : false);
  }

  // 5. Si la ruta es de un rol concreto y el usuario tiene otro, va al home
  if (requiereAuth && rolNecesario && obtenerRolNombre(userData) !== rolNecesario) {
    return next({ name: 'home' });
  }

  return next();
});

export default router;