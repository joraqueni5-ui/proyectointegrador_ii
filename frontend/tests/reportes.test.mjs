import test from 'node:test';
import assert from 'node:assert/strict';
import { errorRango, esteMes, gruposPermitidos, nombreArchivo, parametros, REPORTES, reportesPermitidos } from '../src/utils/reportes.js';

const usuario = (rol, permisos) => ({ rol: { nombre: rol, permisos }, permisos });

test('cada rol ve solo los grupos que el backend le permite', () => {
  assert.deepEqual(gruposPermitidos(usuario('Agrónomo', ['ver_reportes', 'ver_diagnosticos'])), { sanidad: true, comercial: false });
  assert.deepEqual(gruposPermitidos(usuario('Comercial', ['ver_reportes', 'gestionar_ventas'])), { sanidad: false, comercial: true });
  assert.deepEqual(gruposPermitidos(usuario('Agricultor', ['ver_diagnosticos'])), { sanidad: false, comercial: false });
  assert.equal(reportesPermitidos(usuario('Superadmin', [])).length, REPORTES.length);
});

test('parámetros: tipo según el backend, fechas y solo los filtros del reporte', () => {
  const ventas = REPORTES.find((r) => r.id === 'ventas');
  const general = REPORTES.find((r) => r.id === 'general');
  const inventario = REPORTES.find((r) => r.id === 'inventario');
  const f = { desde: '2026-12-01', hasta: '2026-12-08', productor: 6, estado_venta: 'Pagada', tecnico: 3, almacen: '' };

  assert.deepEqual(parametros(ventas, f), { tipo: 'ventas', fecha_inicio: '2026-12-01', fecha_fin: '2026-12-08', id_productor: 6, estado: 'Pagada' });
  assert.deepEqual(parametros(general, f), { tipo_reporte: 'general', fecha_inicio: '2026-12-01', fecha_fin: '2026-12-08', id_productor: 6, id_usuario: 3 });
  assert.deepEqual(parametros(inventario, f), { tipo: 'inventario' });
});

test('rango de fechas como el backend', () => {
  assert.equal(errorRango('2026-12-08', '2026-12-01'), 'La fecha «Hasta» debe ser igual o posterior a «Desde».');
  assert.match(errorRango('2020-01-01', '2026-12-08'), /3 años/);
  assert.equal(errorRango('2026-01-01', '2026-12-08'), '');
  assert.deepEqual(esteMes('2026-12-08'), { desde: '2026-12-01', hasta: '2026-12-08' });
});

test('nombre de archivo legible', () => {
  assert.equal(nombreArchivo('Reporte fitosanitario por parcela', 'pdf', '2026-12-08'), 'reporte-fitosanitario-por-parcela_08-12-2026.pdf');
});
test('esMonto distingue conteos de montos', async () => { const { esMonto } = await import('../src/utils/reportes.js'); const a = (await import('node:assert/strict')).default; a.equal(esMonto('total_facturas'), false); a.equal(esMonto('total_vendido'), true); a.equal(esMonto('total'), true); a.equal(esMonto('pendientes'), false); });
