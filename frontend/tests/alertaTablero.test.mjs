import test from 'node:test';
import assert from 'node:assert/strict';
import { avisoSeguimiento, columnaDe, progresoDias, reincidencias, siguientePaso } from '../src/utils/alertaTablero.js';

test('cada estado cae en su columna y tiene el siguiente paso del flujo', () => {
  assert.equal(columnaDe({ estado_seguimiento: 'Nueva' }), 'pendientes');
  assert.equal(columnaDe({ estado_seguimiento: 'Reincidente' }), 'pendientes');
  assert.equal(columnaDe({ estado_seguimiento: 'En_seguimiento' }), 'tratamiento');
  assert.equal(columnaDe({ estado_seguimiento: 'Descartada' }), null);
  assert.equal(siguientePaso({ estado_seguimiento: 'En_revision' }).accion, 'planificar');
  assert.equal(siguientePaso({ estado_seguimiento: 'Planificada' }).texto, 'Iniciar tratamiento');
  assert.equal(siguientePaso({ estado_seguimiento: 'Resuelta' }), null);
});

test('progreso «día X de Y» y aviso de seguimiento con la fecha de La Paz', () => {
  // Inicio a las 22:00 de La Paz del 1 (02:00 UTC del 2): cuenta como día 1 el 1 de diciembre.
  const alerta = { estado_seguimiento: 'En_tratamiento', fecha_inicio_tratamiento: '2026-12-02T02:00:00.000000Z', proxima_revision: '2026-12-11T12:00:00.000000Z' };
  assert.deepEqual(progresoDias(alerta, '2026-12-04'), { dia: 4, total: 11, pct: 36, excedido: false });
  assert.equal(avisoSeguimiento(alerta, '2026-12-10').texto, 'Seguimiento vence mañana');
  assert.equal(avisoSeguimiento(alerta, '2026-12-11').texto, 'Seguimiento vence hoy');
  assert.match(avisoSeguimiento(alerta, '2026-12-13').texto, /vencido hace 2 días/);
  assert.equal(avisoSeguimiento(alerta, '2026-12-05'), null);
});

test('reincidencia leída del cálculo de prioridad', () => {
  assert.equal(reincidencias({ motivos_prioridad: [{ factor: 'Reincidencia en la parcela', valor: '2 inspección(es) previa(s) en 30 días' }] }), 2);
  assert.equal(reincidencias({ motivos_prioridad: [] }), null);
});
