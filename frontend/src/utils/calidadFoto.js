// Control de calidad de la foto en el navegador (B12, cámara guiada). Se calcula sobre la zona del
// marco, reducida a ~240 px de ancho, para que corra varias veces por segundo en un celular modesto.
// Es solo una guía para el técnico: la revisión que manda es la del servicio CNN (que rechaza con
// brillo medio fuera de 35–220 y con su propia medida de nitidez).

// Límites de la guía (más exigentes que el rechazo del servicio, para que la foto pase con margen).
export const BRILLO_MIN = 60;
export const BRILLO_MAX = 200;
// Calibrado con 120 fotos de validación (dataset_v2b/val, reducidas a 240 px): las nítidas dan
// p5 = 75 y mediana 290; con desenfoque gaussiano de 1,5 px (a 240 px) dan p95 = 29.
export const NITIDEZ_MIN = 40; // varianza del Laplaciano sobre la imagen reducida
export const HOJA_MIN = 0.35; // fracción de píxeles verdes dentro del marco

// Luminancia (0–255) de cada píxel de un RGBA plano.
export function escalaDeGrises(rgba, ancho, alto) {
  const gris = new Float32Array(ancho * alto);

  for (let i = 0, p = 0; i < gris.length; i += 1, p += 4) {
    gris[i] = 0.299 * rgba[p] + 0.587 * rgba[p + 1] + 0.114 * rgba[p + 2];
  }

  return gris;
}

export function brilloMedio(gris) {
  if (!gris.length) return 0;

  let suma = 0;

  for (let i = 0; i < gris.length; i += 1) suma += gris[i];

  return suma / gris.length;
}

// Varianza del Laplaciano (núcleo 4-vecinos). Una foto movida o desenfocada tiene bordes suaves y da
// una varianza baja.
export function varianzaLaplaciano(gris, ancho, alto) {
  if (ancho < 3 || alto < 3) return 0;

  let suma = 0;
  let sumaCuadrados = 0;
  let n = 0;

  for (let y = 1; y < alto - 1; y += 1) {
    for (let x = 1; x < ancho - 1; x += 1) {
      const i = y * ancho + x;
      const l = gris[i - 1] + gris[i + 1] + gris[i - ancho] + gris[i + ancho] - 4 * gris[i];

      suma += l;
      sumaCuadrados += l * l;
      n += 1;
    }
  }

  const media = suma / n;

  return sumaCuadrados / n - media * media;
}

// Fracción de píxeles «de hoja»: exceso de verde (2G − R − B) o tonos pardos de lesión.
export function fraccionHoja(rgba) {
  const total = rgba.length / 4;

  if (!total) return 0;

  let hoja = 0;

  for (let p = 0; p < rgba.length; p += 4) {
    const r = rgba[p];
    const g = rgba[p + 1];
    const b = rgba[p + 2];
    const verde = 2 * g - r - b > 20;
    const pardo = r > b + 25 && g > b + 10 && r - g < 70 && r > 50;

    if (verde || pardo) hoja += 1;
  }

  return hoja / total;
}

export function medirCalidad(rgba, ancho, alto) {
  const gris = escalaDeGrises(rgba, ancho, alto);

  return {
    brillo: brilloMedio(gris),
    nitidez: varianzaLaplaciano(gris, ancho, alto),
    hoja: fraccionHoja(rgba),
  };
}

// Las 3 píldoras que se muestran sobre la cámara. `ok` decide el color (verde o ámbar).
export function pildorasCalidad({ brillo, nitidez, hoja }) {
  const luz =
    brillo < BRILLO_MIN
      ? { clave: 'luz', ok: false, texto: 'Poca luz: busca claridad' }
      : brillo > BRILLO_MAX
        ? { clave: 'luz', ok: false, texto: 'Mucha luz: haz sombra' }
        : { clave: 'luz', ok: true, texto: 'Buena luz' };

  const foco = nitidez >= NITIDEZ_MIN ? { clave: 'foco', ok: true, texto: 'Enfocada' } : { clave: 'foco', ok: false, texto: 'Borrosa: quédate quieto' };

  const cerca = hoja >= HOJA_MIN ? { clave: 'cerca', ok: true, texto: 'Hoja en el marco' } : { clave: 'cerca', ok: false, texto: 'Acércate un poco' };

  return [foco, luz, cerca];
}

export const calidadLista = (pildoras) => pildoras.every((p) => p.ok);
