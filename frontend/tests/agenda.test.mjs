import test from 'node:test';
import assert from 'node:assert/strict';
import { choques, lunesDe, motivoDe, observacionesConMotivo, textoSemana } from '../src/utils/agenda.js';

test('semana de lunes a domingo', () => {
  assert.equal(lunesDe('2026-12-08'), '2026-12-07');
  assert.equal(lunesDe('2026-12-13'), '2026-12-07'); // domingo
  assert.equal(textoSemana('2026-12-28'), 'Semana del 28 de diciembre al 3 de enero');
});

test('choque solo entre visitas del mismo técnico y día a menos de 1 hora', () => {
  const v = [
    { id: 1, id_usuario: 5, fecha_visita: '2026-12-09', hora_visita: '09:00:00', estado: 'Pendiente' },
    { id: 2, id_usuario: 5, fecha_visita: '2026-12-09', hora_visita: '09:40:00', estado: 'Pendiente' },
    { id: 3, id_usuario: 5, fecha_visita: '2026-12-09', hora_visita: '10:40:00', estado: 'Pendiente' },
    { id: 4, id_usuario: 6, fecha_visita: '2026-12-09', hora_visita: '09:10:00', estado: 'Pendiente' },
    { id: 5, id_usuario: 5, fecha_visita: '2026-12-09', hora_visita: '09:20:00', estado: 'No_realizada' },
  ];
  const c = choques(v);
  assert.deepEqual([...c.keys()].sort(), [1, 2]); // 10:40 está justo a 60 min de 09:40: no choca
  assert.equal(c.get(1).id, 2);
});

test('motivo guardado en la primera línea de las observaciones', () => {
  const obs = observacionesConMotivo('Tratamiento', 'Motivo: Rutina.\nHojas con manchas');
  assert.equal(obs, 'Motivo: Tratamiento.\nHojas con manchas');
  assert.equal(motivoDe({ observaciones: obs }), 'Tratamiento');
  assert.equal(motivoDe({ observaciones: 'Sin motivo' }), null);
});
