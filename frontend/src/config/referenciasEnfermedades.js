// Fotos de referencia por código de enfermedad (no se guardan en la base: ver
// public/referencias/README.md con la fuente y la licencia CC BY 4.0). Solo existen para las 3
// clases que reconoce la CNN; el resto de las enfermedades se muestra con un ícono.

export const REFERENCIAS = {
  'CNN-TTP': {
    foto: '/referencias/tizon-temprano.jpg',
    color: 'var(--enf-medio)',
    sintomas: 'Manchas pardas con anillos concéntricos («diana»), primero en hojas viejas, rodeadas de amarillo.',
  },
  'CNN-TT': {
    foto: '/referencias/tizon-tardio.jpg',
    color: 'var(--enf-critico)',
    sintomas: 'Lesiones grandes, pardas y de aspecto húmedo desde el borde de la hoja; avanza rápido con humedad y frío.',
  },
  'CNN-SANA': {
    foto: '/referencias/sana.jpg',
    color: 'var(--prop-sana)',
    sintomas: 'Hoja verde y uniforme, con nervaduras visibles y sin manchas ni bordes secos.',
  },
};

// Orden de las 3 tarjetas de «Compara con fotos de referencia».
export const CODIGOS_CNN = ['CNN-TT', 'CNN-TTP', 'CNN-SANA'];

export const ATRIBUCION_REFERENCIAS = 'Fotos: Laizer et al. (2023), Irish Potato Imagery Dataset, Zenodo, CC BY 4.0';

export const referenciaDe = (codigo) => REFERENCIAS[codigo] || null;
