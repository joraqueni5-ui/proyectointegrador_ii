import test from 'node:test';
import assert from 'node:assert/strict';
import { contrasenaCumple, requisitosDe } from '../src/utils/contrasena.js';

test('requisitos de contraseña como ContrasenaSegura del backend', () => {
  assert.equal(contrasenaCumple('Nueva123*'), true);
  assert.equal(contrasenaCumple('nueva123*'), false);
  assert.equal(contrasenaCumple('Nueva1234'), false);
  assert.equal(contrasenaCumple('Nv1*'), false);
  assert.equal(contrasenaCumple('Ñandú123#'), true);
  assert.equal(contrasenaCumple(`A1*${'a'.repeat(70)}`), false);
  assert.deepEqual(requisitosDe('abc').filter((r) => r.cumple).map((r) => r.id), ['minuscula']);
});
