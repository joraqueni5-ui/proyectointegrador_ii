// Errores de un 422 como { campo: mensaje } para mostrarlos bajo cada campo; el resto va en `general`.
import { obtenerMensajeError } from '@/services/errorService';

export function erroresDe(error, porDefecto) {
  const campos = error?.response?.data?.errors;

  if (!campos) return { general: obtenerMensajeError(error, porDefecto) };

  return Object.fromEntries(Object.entries(campos).map(([k, v]) => [k, v[0]]));
}
