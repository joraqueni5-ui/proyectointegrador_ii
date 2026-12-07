// Revisión de la foto en el navegador antes de enviarla a la CNN (mismos límites que Laravel y el
// servicio) y textos de los motivos de rechazo que devuelve el servicio.

export const MAX_BYTES = 5 * 1024 * 1024;
export const LADO_MINIMO_PX = 160;
export const TIPOS_FOTO = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];

export const MOTIVOS_RECHAZO = {
  borrosa: { titulo: 'La foto está borrosa', icono: 'ti-focus-2' },
  muy_oscura: { titulo: 'La foto tiene poca luz', icono: 'ti-moon' },
  sobreexpuesta: { titulo: 'La foto tiene demasiada luz', icono: 'ti-sun' },
  poco_contraste: { titulo: 'La foto tiene poco contraste', icono: 'ti-contrast-2' },
  no_vegetal: { titulo: 'No se ve una hoja en la foto', icono: 'ti-leaf-off' },
  no_es_papa: { titulo: 'No parece una hoja de papa', icono: 'ti-plant-off' },
  baja_certeza: { titulo: 'La IA no está segura del resultado', icono: 'ti-help-hexagon' },
  clases_similares: { titulo: 'El resultado es ambiguo', icono: 'ti-arrows-diff' },
  resolucion_baja: { titulo: 'La imagen es muy pequeña', icono: 'ti-arrows-minimize' },
  resolucion_excesiva: { titulo: 'La imagen es demasiado grande', icono: 'ti-arrows-maximize' },
  formato_invalido: { titulo: 'Formato de imagen no válido', icono: 'ti-file-alert' },
  peso_excesivo: { titulo: 'La imagen pesa demasiado', icono: 'ti-weight' },
  imagen_vacia: { titulo: 'El archivo está vacío', icono: 'ti-file-off' },
  archivo_danado: { titulo: 'No se pudo leer la imagen', icono: 'ti-file-alert' },
  imagen_animada: { titulo: 'La imagen es animada', icono: 'ti-file-alert' },
};

export const motivoRechazo = (codigo) => MOTIVOS_RECHAZO[codigo] || { titulo: 'La IA no pudo analizar la foto', icono: 'ti-photo-x' };

function dimensiones(archivo) {
  return new Promise((resolve) => {
    const url = URL.createObjectURL(archivo);
    const imagen = new Image();

    imagen.onload = () => {
      URL.revokeObjectURL(url);
      resolve({ ancho: imagen.naturalWidth, alto: imagen.naturalHeight });
    };
    imagen.onerror = () => {
      URL.revokeObjectURL(url);
      resolve(null);
    };
    imagen.src = url;
  });
}

// '' si la foto se puede enviar; si no, el mensaje que dice qué hacer.
export async function revisarFoto(archivo) {
  if (!archivo || archivo.size <= 0) return 'La fotografía está vacía o no es válida. Elige otra.';
  if (!TIPOS_FOTO.includes(archivo.type)) return 'La fotografía debe ser JPG, PNG o WEBP.';
  if (archivo.size > MAX_BYTES) return 'La fotografía pesa más de 5 MB. Toma otra con menos resolución o redúcela.';

  const d = await dimensiones(archivo);

  if (!d) return 'No se pudo leer la imagen: el archivo puede estar dañado. Elige otra fotografía.';
  if (d.ancho < LADO_MINIMO_PX || d.alto < LADO_MINIMO_PX) {
    return `La imagen es muy pequeña (${d.ancho} × ${d.alto} px): debe medir al menos ${LADO_MINIMO_PX} × ${LADO_MINIMO_PX} px. Acércate a la hoja.`;
  }

  return '';
}
