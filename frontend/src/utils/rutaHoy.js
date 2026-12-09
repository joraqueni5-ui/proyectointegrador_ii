// Ayudas de la pantalla «Hoy» del técnico en el celular (B12): distancia a la parcela y orden de ruta.

const RADIO_TIERRA_KM = 6371;

const aNumero = (v) => (v === null || v === undefined || v === '' ? NaN : Number(v));

export function tieneCoordenadas(p) {
  const lat = aNumero(p?.latitud);
  const lon = aNumero(p?.longitud);

  return Number.isFinite(lat) && Number.isFinite(lon) && Math.abs(lat) <= 90 && Math.abs(lon) <= 180;
}

// Distancia en línea recta (fórmula del haversine). null si falta alguna coordenada.
export function distanciaKm(a, b) {
  if (!tieneCoordenadas(a) || !tieneCoordenadas(b)) return null;

  const rad = (g) => (Number(g) * Math.PI) / 180;
  const dLat = rad(b.latitud) - rad(a.latitud);
  const dLon = rad(b.longitud) - rad(a.longitud);
  const h = Math.sin(dLat / 2) ** 2 + Math.cos(rad(a.latitud)) * Math.cos(rad(b.latitud)) * Math.sin(dLon / 2) ** 2;

  return 2 * RADIO_TIERRA_KM * Math.asin(Math.min(1, Math.sqrt(h)));
}

// «A 350 m» / «A 4,2 km» / «A 12 km» (en línea recta).
export function textoDistancia(km) {
  if (km === null || km === undefined || !Number.isFinite(km)) return '';
  if (km < 1) return `A ${Math.max(10, Math.round((km * 1000) / 10) * 10)} m`;
  if (km < 10) return `A ${km.toLocaleString('es-BO', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} km`;

  return `A ${Math.round(km).toLocaleString('es-BO')} km`;
}

const hora = (v) => (v?.hora_visita ? String(v.hora_visita).slice(0, 5) : '');

// Orden de ruta: primero las visitas con hora (en orden de hora); las que no tienen hora van después,
// cada una la más cercana a la anterior (vecino más próximo), partiendo de la posición del celular
// si se conoce. Las que no tienen coordenadas quedan al final en su orden original.
export function ordenarRuta(visitas, origen = null) {
  const conHora = visitas.filter(hora).sort((a, b) => hora(a).localeCompare(hora(b)));
  const sinHora = visitas.filter((v) => !hora(v));
  const ubicables = sinHora.filter((v) => tieneCoordenadas(v.parcela));
  const resto = sinHora.filter((v) => !tieneCoordenadas(v.parcela));

  const ruta = [...conHora];
  let actual = [...conHora].reverse().find((v) => tieneCoordenadas(v.parcela))?.parcela || (tieneCoordenadas(origen) ? origen : null);
  const pendientes = [...ubicables];

  while (pendientes.length) {
    let indice = 0;

    if (actual) {
      let mejor = Infinity;

      pendientes.forEach((v, i) => {
        const d = distanciaKm(actual, v.parcela);

        if (d < mejor) {
          mejor = d;
          indice = i;
        }
      });
    }

    const [siguiente] = pendientes.splice(indice, 1);

    ruta.push(siguiente);
    actual = siguiente.parcela;
  }

  return [...ruta, ...resto];
}

// La visita que toca: la que está en curso o, si no hay, la primera pendiente de la ruta.
export function siguienteVisita(ruta) {
  return ruta.find((v) => v.estado === 'En_proceso') || ruta.find((v) => v.estado === 'Pendiente') || null;
}

export const visitaHecha = (v) => v.estado === 'Completada' || v.estado === 'Validada';
