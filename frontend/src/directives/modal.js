// Comportamiento común de los modales: Esc cierra, el foco queda atrapado dentro y vuelve al botón
// que lo abrió, el fondo no se desplaza y se avisa (en desarrollo) si se abren dos modales apilados.
// Uso: <Teleport to="body"><div class="modal-overlay" v-modal @click.self="close">…</div></Teleport>
// Esc dispara el mismo cierre que el clic en el fondo (@click.self), o la función que se pase: v-modal="cerrar".

const pila = [];
let bloqueos = 0;

const ENFOCABLES =
  'a[href], button:not(:disabled), input:not([type=hidden]):not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex]:not([tabindex="-1"])';

// El área que se desplaza es .main-content (no el body): se bloquea con una clase en <html>.
export function bloquearScroll() {
  bloqueos += 1;
  document.documentElement.classList.add('modal-abierto');
}

export function liberarScroll() {
  bloqueos = Math.max(0, bloqueos - 1);

  if (bloqueos === 0) document.documentElement.classList.remove('modal-abierto');
}

// Un modal que queda debajo de otro se oculta y se vuelve inerte (no recibe foco ni clics).
function ocultarDebajo(el, ocultar) {
  if (!el) return;

  el.classList.toggle('modal-bajo', ocultar);
  el.toggleAttribute('inert', ocultar);
}

function enfocables(el) {
  return [...el.querySelectorAll(ENFOCABLES)].filter((n) => n.offsetParent !== null || n === document.activeElement);
}

function alTeclado(evento) {
  const tope = pila.at(-1);

  if (!tope || !tope.el.isConnected) return;

  if (evento.key === 'Escape') {
    if (document.querySelector('.ui-sel__panel')) return; // Esc cierra primero la lista abierta

    evento.stopPropagation();

    if (typeof tope.cerrar === 'function') tope.cerrar();
    else tope.el.dispatchEvent(new MouseEvent('click', { bubbles: false })); // equivale a @click.self

    return;
  }

  if (evento.key !== 'Tab') return;

  const lista = enfocables(tope.el);

  if (!lista.length) {
    evento.preventDefault();
    return;
  }

  const primero = lista[0];
  const ultimo = lista.at(-1);
  const dentro = tope.el.contains(document.activeElement);

  if (!dentro) {
    evento.preventDefault();
    primero.focus();
  } else if (evento.shiftKey && document.activeElement === primero) {
    evento.preventDefault();
    ultimo.focus();
  } else if (!evento.shiftKey && document.activeElement === ultimo) {
    evento.preventDefault();
    primero.focus();
  }
}

export default {
  mounted(el, binding) {
    if (pila.length && import.meta.env.DEV) {
      console.warn('[modal] Hay más de un modal abierto a la vez: cierra el anterior antes de abrir el siguiente.');
    }

    ocultarDebajo(pila.at(-1)?.el, true); // nunca se ven dos modales a la vez

    pila.push({ el, previo: document.activeElement, cerrar: typeof binding.value === 'function' ? binding.value : null });

    if (pila.length === 1) document.addEventListener('keydown', alTeclado, true);

    bloquearScroll();

    const tarjeta = el.querySelector('.modal-card, [class*="modal"]:not(.modal-overlay)') || el;

    tarjeta.setAttribute('role', tarjeta.getAttribute('role') || 'dialog');
    tarjeta.setAttribute('aria-modal', 'true');

    // Foco inicial: el primer campo del formulario; si no hay, el propio modal.
    setTimeout(() => {
      if (!el.isConnected || el.contains(document.activeElement)) return;

      const campo = el.querySelector('.modal-body input:not([type=hidden]):not(:disabled), .modal-body select:not(:disabled), .modal-body textarea:not(:disabled)');
      const destino = campo || enfocables(el).find((n) => !n.classList.contains('modal-close')) || tarjeta;

      if (destino === tarjeta) tarjeta.setAttribute('tabindex', '-1');

      destino.focus({ preventScroll: true });
    }, 60);
  },

  unmounted(el) {
    const i = pila.findIndex((x) => x.el === el);

    if (i === -1) return;

    const { previo } = pila.splice(i, 1)[0];

    ocultarDebajo(pila.at(-1)?.el, false); // si había uno debajo, vuelve a verse

    liberarScroll();

    if (!pila.length) document.removeEventListener('keydown', alTeclado, true);

    // Vuelve al botón que abrió el modal (si todavía existe).
    if (previo && typeof previo.focus === 'function' && document.contains(previo)) previo.focus({ preventScroll: true });
  },
};
