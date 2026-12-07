import { ref } from 'vue';
import climaService from '@/services/modules/climaService';
import { puedeVerClima } from '@/utils/riesgoTizon';

// Un solo pedido del resumen por visita (lo comparten la tarjeta del Inicio, las capas de los mapas
// y las fichas). Se vuelve a pedir después de 10 minutos.
const resumen = ref(null);
const cargando = ref(false);
let pedido = null;
let hora = 0;

export function useRiesgoTizon() {
  function cargar() {
    if (!puedeVerClima()) return Promise.resolve(null);
    if (pedido && Date.now() - hora < 10 * 60 * 1000) return pedido;

    cargando.value = true;
    hora = Date.now();
    pedido = climaService
      .resumen()
      .then(({ data }) => (resumen.value = data))
      .catch(() => (resumen.value = { disponible: false, motivo: 'No se pudo consultar el riesgo por clima.' }))
      .finally(() => (cargando.value = false));

    return pedido;
  }

  // Nivel máximo de los próximos 3 días de la comunidad de una parcela (para colorear mapas).
  function nivelDeComunidad(idComunidad) {
    return resumen.value?.comunidades?.find((c) => c.id === idComunidad)?.maximo_3_dias ?? null;
  }

  return { resumen, cargando, cargar, nivelDeComunidad };
}
