import api from '../api';

const alertaService = {
  listar(params = {}) {
    return api.get('/alertas', { params });
  },

  obtener(id) {
    return api.get(`/alertas/${id}`);
  },

  tablero(params = {}) {
    return api.get('/alertas/tablero', { params });
  },

  estadisticas() {
    return api.get('/alertas/estadisticas');
  },

  noLeidas() {
    return api.get('/alertas/no-leidas');
  },

  marcarLeida(id) {
    return api.patch(`/alertas/${id}/leer`);
  },

  // Seguimiento fitosanitario
  iniciarRevision(id, data = {}) {
    return api.patch(`/alertas/${id}/atender`, data);
  },

  planificar(id, data) {
    return api.patch(`/alertas/${id}/planificar`, data);
  },

  escalar(id, data) {
    return api.patch(`/alertas/${id}/escalar`, data);
  },

  resolver(id, data = {}) {
    return api.patch(`/alertas/${id}/resolver`, data);
  },

  ficha(id) {
    return api.get(`/alertas/${id}/ficha`);
  },

  tareas() {
    return api.get('/alertas/tareas');
  },

  opciones() {
    return api.get('/alertas/opciones');
  },

  registrarRevision(id, formData) {
    return api.post(`/alertas/${id}/revisiones`, formData);
  },

  vinculos(idAplicacion) {
    return api.get(`/aplicaciones/${idAplicacion}/vinculos`);
  },

  registrarAplicacion(idAplicacion, data) {
    return api.post(`/aplicaciones/${idAplicacion}/registrar`, data);
  },
};

export default alertaService;
