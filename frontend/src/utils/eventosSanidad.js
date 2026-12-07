// Eventos del historial sanitario (ficha de parcela e Historial fitosanitario): color e ícono por tipo.

export const ESTILOS_EVENTO = {
  siembra: { color: '#2e7d5a', icono: 'ti-seeding', plural: 'Siembras' },
  inspeccion: { color: '#2563eb', icono: 'ti-clipboard-check', plural: 'Visitas' },
  diagnostico: { color: '#1a5c3e', icono: 'ti-microscope', plural: 'Diagnósticos' },
  alerta: { color: '#f07a2a', icono: 'ti-bell-ringing', plural: 'Alertas' },
  cosecha: { color: '#d97706', icono: 'ti-basket', plural: 'Cosechas' },
};

export const TIPOS_EVENTO = Object.keys(ESTILOS_EVENTO);
