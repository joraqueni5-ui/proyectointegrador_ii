import api from '../api';

const dashboardService = {
  // Inicio (B2): encabezado, indicadores con serie y «Para hoy» según los permisos. periodo: semana | mes | campana
  inicio(params = {}) {
    return api.get('/dashboard/inicio', { params });
  },

  kpis() {
    return api.get('/dashboard/kpis');
  },

  mapaParcelas() {
    return api.get('/dashboard/mapa-parcelas');
  },

  alertasRecientes() {
    return api.get('/dashboard/alertas-recientes');
  },

  inspeccionesRecientes() {
    return api.get('/dashboard/inspecciones-recientes');
  },

  graficoEnfermedades() {
    return api.get('/dashboard/grafico-enfermedades');
  },

  graficoCosechas() {
    return api.get('/dashboard/grafico-cosechas');
  },
};

export default dashboardService;
