import test from 'node:test';
import assert from 'node:assert/strict';
import { columnaDe, evolucionDe, puedeEnAlertas, reincidencias, semaforoPlazo, siguientePaso } from '../src/utils/alertaTablero.js';

test('cada estado cae en su columna y tiene el siguiente paso del flujo', () => {
  assert.equal(columnaDe({ estado_seguimiento: 'Nueva' }), 'pendientes');
  assert.equal(columnaDe({ estado_seguimiento: 'Reincidente' }), 'pendientes');
  assert.equal(columnaDe({ estado_seguimiento: 'En_seguimiento' }), 'tratamiento');
  assert.equal(columnaDe({ estado_seguimiento: 'Descartada' }), null);
  assert.equal(siguientePaso({ estado_seguimiento: 'En_revision' }).rol, 'planificar');
  assert.equal(siguientePaso({ estado_seguimiento: 'Planificada' }).texto, 'Registrar aplicación');
  assert.equal(siguientePaso({ estado_seguimiento: 'Resuelta' }), null);
});

test('semáforo del plazo con la fecha de La Paz', () => {
  const alerta = { estado_seguimiento: 'En_tratamiento', proxima_revision: '2026-12-11' };

  assert.equal(semaforoPlazo(alerta, '2026-12-05').tono, 'bien');
  assert.equal(semaforoPlazo(alerta, '2026-12-11').texto, 'Vence hoy');
  assert.equal(semaforoPlazo(alerta, '2026-12-13').texto, 'Atrasada 2 días');
  assert.equal(semaforoPlazo({ ...alerta, estado_seguimiento: 'Resuelta' }, '2026-12-13'), null);
});

test('evolución de la afectación y quién puede planificar', () => {
  const alerta = { diagnostico: { inspeccion: { pct_plantas_afectadas: '32.00' } }, ultima_revision: { pct_plantas_afectadas: 12 } };

  assert.deepEqual(evolucionDe(alerta), { inicial: 32, actual: 12 });
  assert.equal(evolucionDe({ ...alerta, ultima_revision: null }), null);
  assert.deepEqual(puedeEnAlertas('Técnico'), { planificar: false, registrar: true });
  assert.deepEqual(puedeEnAlertas('Agricultor'), { planificar: false, registrar: false });
});

test('reincidencia leída del cálculo de prioridad', () => {
  assert.equal(reincidencias({ motivos_prioridad: [{ factor: 'Reincidencia en la parcela', valor: '2 inspección(es) previa(s) en 30 días' }] }), 2);
  assert.equal(reincidencias({ motivos_prioridad: [] }), null);
});
