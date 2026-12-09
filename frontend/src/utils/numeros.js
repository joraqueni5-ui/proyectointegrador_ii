// Números escritos por el usuario con coma o punto decimal («12,5» o «12.5»).
// Vacío → null; texto que no es número → NaN (para distinguir «falta» de «inválido»).
export function aNumero(texto) {
  const t = String(texto ?? '').trim().replace(/\s/g, '');

  if (!t) return null;

  const normal = t.includes(',') ? t.replace(/\./g, '').replace(',', '.') : t;

  return /^-?\d+(\.\d+)?$/.test(normal) ? Number(normal) : NaN;
}

// Cantidad de decimales escritos («12,505» → 3). Sirve para validar el límite del backend.
export function decimalesDe(texto) {
  const t = String(texto ?? '').trim();
  const sep = t.includes(',') ? ',' : '.';
  const i = t.lastIndexOf(sep);

  return i < 0 || (sep === '.' && t.split('.').length > 2) ? 0 : t.length - i - 1;
}
