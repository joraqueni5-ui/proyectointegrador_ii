import test from 'node:test';
import assert from 'node:assert/strict';
import { aNumero, decimalesDe } from '../src/utils/numeros.js';

test('aNumero acepta coma o punto decimal', () => {
  assert.equal(aNumero('12,5'), 12.5);
  assert.equal(aNumero('1.234,50'), 1234.5);
  assert.equal(aNumero('12.5'), 12.5);
  assert.equal(aNumero('  '), null);
  assert.ok(Number.isNaN(aNumero('abc')));
});

test('decimalesDe cuenta los decimales escritos', () => {
  assert.equal(decimalesDe('12,505'), 3);
  assert.equal(decimalesDe('12.5'), 1);
  assert.equal(decimalesDe('12'), 0);
  assert.equal(decimalesDe('1.234,5'), 1);
});
