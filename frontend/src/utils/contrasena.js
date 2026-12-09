// Requisitos de una contraseña segura, uno por uno (espejo de App\Rules\ContrasenaSegura).
export const REQUISITOS_CONTRASENA = [
  { id: 'largo', texto: 'Entre 8 y 72 caracteres', cumple: (t) => t.length >= 8 && t.length <= 72 },
  { id: 'mayuscula', texto: 'Una letra mayúscula', cumple: (t) => /\p{Lu}/u.test(t) },
  { id: 'minuscula', texto: 'Una letra minúscula', cumple: (t) => /\p{Ll}/u.test(t) },
  { id: 'numero', texto: 'Un número', cumple: (t) => /\d/.test(t) },
  { id: 'simbolo', texto: 'Un símbolo (por ejemplo ! # $ %)', cumple: (t) => /[^\p{L}\d\s]/u.test(t) },
];

export function requisitosDe(texto) {
  const t = String(texto ?? '');

  return REQUISITOS_CONTRASENA.map((r) => ({ id: r.id, texto: r.texto, cumple: r.cumple(t) }));
}

export const contrasenaCumple = (texto) => requisitosDe(texto).every((r) => r.cumple);
