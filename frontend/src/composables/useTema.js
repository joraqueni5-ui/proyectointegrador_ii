// Tema de la interfaz: claro, oscuro o el del sistema operativo. Se guarda en este navegador.
// El mismo cálculo corre en index.html antes de dibujar la página (para que no parpadee).
import { computed, nextTick, ref } from 'vue';

export const CLAVE_TEMA = 'tema';
export const OPCIONES_TEMA = [
  { valor: 'claro', etiqueta: 'Claro', icono: 'ti-sun' },
  { valor: 'oscuro', etiqueta: 'Oscuro', icono: 'ti-moon' },
  { valor: 'sistema', etiqueta: 'Sistema', icono: 'ti-device-desktop' },
];

function leer() {
  try {
    const v = localStorage.getItem(CLAVE_TEMA);

    return OPCIONES_TEMA.some((o) => o.valor === v) ? v : 'sistema';
  } catch {
    return 'sistema';
  }
}

const consulta = window.matchMedia('(prefers-color-scheme: dark)');
const preferencia = ref(leer());
const sistemaOscuro = ref(consulta.matches);
const oscuro = computed(() => preferencia.value === 'oscuro' || (preferencia.value === 'sistema' && sistemaOscuro.value));

function pintar() {
  document.documentElement.dataset.theme = oscuro.value ? 'dark' : 'light';
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', oscuro.value ? '#0a2a1e' : '#0d3d2b');
}

// Si el tema cambia con la página ya dibujada, los colores se funden en 150 ms (ver tema-oscuro.css).
function aplicar() {
  const actual = document.documentElement.dataset.theme;
  const cambia = actual && actual !== (oscuro.value ? 'dark' : 'light');
  const sinMovimiento = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  if (!cambia || sinMovimiento || !document.startViewTransition || document.hidden) {
    pintar();

    return;
  }

  document.startViewTransition(async () => {
    pintar();
    await nextTick();
  });
}

consulta.addEventListener('change', (e) => {
  sistemaOscuro.value = e.matches;
  aplicar();
});

// Si se cambia en otra pestaña, esta lo sigue.
window.addEventListener('storage', (e) => {
  if (e.key !== CLAVE_TEMA && e.key !== null) return;

  preferencia.value = leer();
  aplicar();
});

aplicar();

// Borde de los círculos de los mapas: blanco en claro, oscuro en oscuro. El elegido resalta.
export const bordeMapa = computed(() => (oscuro.value ? '#0b120e' : '#ffffff'));
export const bordeElegido = computed(() => (oscuro.value ? '#ffffff' : '#0d3d2b'));

export function useTema() {
  function elegir(valor) {
    preferencia.value = valor;

    try {
      localStorage.setItem(CLAVE_TEMA, valor);
    } catch {
      /* sin almacenamiento: vale solo para esta visita */
    }

    aplicar();
  }

  return { preferencia, oscuro, elegir };
}
