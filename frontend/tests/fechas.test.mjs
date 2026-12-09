// Pruebas del helper de fechas (sin dependencias): `npm test`.
// A las 21:00 de La Paz (UTC−4) ya son las 01:00 del día siguiente en UTC.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { ahoraIsoLaPaz, diasEntre, hoyIso, horaLaPaz, saludoLaPaz, sumarDias } from '../src/utils/fechas.js';

const a_las_21_en_la_paz = new Date('2026-12-11T01:00:00Z');

test('a las 21:00 de La Paz «hoy» es el día de La Paz, no el de UTC', () => {
  assert.equal(a_las_21_en_la_paz.toISOString().slice(0, 10), '2026-12-11'); // lo que hacía el error
  assert.equal(hoyIso(a_las_21_en_la_paz), '2026-12-10');
  assert.equal(ahoraIsoLaPaz(a_las_21_en_la_paz), '2026-12-10T21:00:00');
  assert.equal(horaLaPaz(a_las_21_en_la_paz), 21);
  assert.equal(saludoLaPaz(a_las_21_en_la_paz), 'Buenas noches');
});

test('medianoche y cambio de año en La Paz', () => {
  assert.equal(hoyIso(new Date('2027-01-01T03:59:00Z')), '2026-12-31');
  assert.equal(hoyIso(new Date('2027-01-01T04:00:00Z')), '2027-01-01');
  assert.equal(saludoLaPaz(new Date('2026-12-10T13:00:00Z')), 'Buenos días'); // 09:00
});

test('aritmética de fechas sin zona', () => {
  assert.equal(sumarDias('2026-12-31', 1), '2027-01-01');
  assert.equal(sumarDias('2026-03-01', -1), '2026-02-28');
  assert.equal(diasEntre('2026-12-01', '2026-12-10'), 9);
});
