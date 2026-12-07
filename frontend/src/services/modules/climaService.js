import api from '../api';

// Clima y riesgo de tizón tardío (B6). El backend guarda Open-Meteo 3 horas en caché.
const climaService = {
  resumen() {
    return api.get('/clima/riesgo-tizon/resumen');
  },

  comunidad(id) {
    return api.get('/clima/riesgo-tizon', { params: { comunidad: id } });
  },

  actual() {
    return api.get('/clima/actual');
  },
};

export default climaService;
