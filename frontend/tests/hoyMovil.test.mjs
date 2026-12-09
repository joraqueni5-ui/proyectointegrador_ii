import test from 'node:test';
import assert from 'node:assert/strict';
import { distanciaKm, ordenarRuta, siguienteVisita, textoDistancia } from '../src/utils/rutaHoy.js';
import { brilloMedio, escalaDeGrises, fraccionHoja, pildorasCalidad, varianzaLaplaciano, calidadLista } from '../src/utils/calidadFoto.js';

const P = (lat, lon) => ({ latitud: lat, longitud: lon });

test('distancia por haversine y texto en formato boliviano', () => {
  const d = distanciaKm(P(-16.5, -68.15), P(-16.5, -68.0));
  assert.ok(d > 15.9 && d < 16.1, `d=${d}`);
  assert.equal(distanciaKm(P(null, -68), P(-16, -68)), null);
  assert.equal(textoDistancia(0.346), 'A 350 m');
  assert.equal(textoDistancia(4.24), 'A 4,2 km');
  assert.equal(textoDistancia(15.97), 'A 16 km');
  assert.equal(textoDistancia(null), '');
});

test('orden de ruta: por hora y luego el más cercano', () => {
  const visitas = [
    { id: 1, hora_visita: null, estado: 'Pendiente', parcela: P(-16.5, -68.3) },
    { id: 2, hora_visita: '10:00:00', estado: 'Completada', parcela: P(-16.5, -68.0) },
    { id: 3, hora_visita: '08:30:00', estado: 'Completada', parcela: P(-16.5, -68.1) },
    { id: 4, hora_visita: null, estado: 'Pendiente', parcela: P(-16.5, -68.05) },
    { id: 5, hora_visita: null, estado: 'Pendiente', parcela: {} },
  ];
  assert.deepEqual(ordenarRuta(visitas).map((v) => v.id), [3, 2, 4, 1, 5]);
  assert.equal(siguienteVisita(ordenarRuta(visitas)).id, 4);
  assert.equal(siguienteVisita([{ estado: 'Pendiente' }, { estado: 'En_proceso', id: 9 }]).id, 9);
});

function imagen(ancho, alto, f) {
  const rgba = new Uint8ClampedArray(ancho * alto * 4);
  for (let y = 0; y < alto; y += 1) for (let x = 0; x < ancho; x += 1) {
    const [r, g, b] = f(x, y);
    const p = (y * ancho + x) * 4;
    rgba.set([r, g, b, 255], p);
  }
  return rgba;
}

test('calidad: brillo, nitidez y hoja en el marco', () => {
  const plano = imagen(40, 40, () => [60, 140, 50]);
  const tablero = imagen(40, 40, (x, y) => ((x + y) % 2 ? [40, 160, 40] : [120, 220, 90]));
  const gPlano = escalaDeGrises(plano, 40, 40);
  const gTablero = escalaDeGrises(tablero, 40, 40);
  assert.ok(Math.abs(brilloMedio(gPlano) - (0.299 * 60 + 0.587 * 140 + 0.114 * 50)) < 0.01);
  assert.equal(varianzaLaplaciano(gPlano, 40, 40), 0);
  assert.ok(varianzaLaplaciano(gTablero, 40, 40) > 1000);
  assert.equal(fraccionHoja(plano), 1);
  assert.equal(fraccionHoja(imagen(10, 10, () => [128, 128, 128])), 0);

  const bien = pildorasCalidad({ brillo: 120, nitidez: 300, hoja: 0.6 });
  assert.deepEqual(bien.map((p) => p.texto), ['Enfocada', 'Buena luz', 'Hoja en el marco']);
  assert.ok(calidadLista(bien));
  const mal = pildorasCalidad({ brillo: 30, nitidez: 10, hoja: 0.1 });
  assert.deepEqual(mal.map((p) => p.texto), ['Borrosa: quédate quieto', 'Poca luz: busca claridad', 'Acércate un poco']);
  assert.equal(pildorasCalidad({ brillo: 240, nitidez: 100, hoja: 1 })[1].texto, 'Mucha luz: haz sombra');
  assert.ok(!calidadLista(mal));
});
