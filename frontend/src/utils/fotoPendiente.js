// Entrega de la foto de la cámara guiada (B12) a «Nuevo diagnóstico», que es quien la analiza y
// muestra el resultado. Vive solo en memoria: si se recarga la página, se vuelve a tomar.
let pendiente = null;

export function guardarFotoPendiente(idInspeccion, archivo) {
  pendiente = { idInspeccion: String(idInspeccion), archivo };
}

// Devuelve la foto solo si es de esa inspección, y la borra (se usa una sola vez).
export function tomarFotoPendiente(idInspeccion) {
  const foto = pendiente && pendiente.idInspeccion === String(idInspeccion) ? pendiente.archivo : null;

  pendiente = null;

  return foto;
}
