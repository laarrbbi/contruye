// Lo que el servicio y la línea de órdenes responden a una petición que no
// pueden usar, antes de calcular nada: la API cuenta con ello. Aquí no se
// construye ningún motor: las calculadoras son dobles que anotan sus llamadas.
'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { crearServidor } = require('../server');

function dobles() {
  const llamadas = [];
  const calculadora = { calcular: (...args) => { llamadas.push(['profesional', ...args]); return { calculo: {} }; } };
  const pequenas = { plantillas: new Map(), calcular: (...args) => { llamadas.push(['pequena', ...args]); return { hoja: {} }; } };
  return { calculadora, pequenas, llamadas };
}

async function conServidor(calculadora, pequenas, fn) {
  const servidor = crearServidor(calculadora, pequenas).listen(0, '127.0.0.1');
  await new Promise((r) => servidor.once('listening', r));
  try {
    return await fn(`http://127.0.0.1:${servidor.address().port}`);
  } finally {
    servidor.close();
  }
}

test('un cuerpo con otra forma es un 422 y cualquier otra ruta un 404, sin calcular nada', async () => {
  const { calculadora, pequenas, llamadas } = dobles();
  await conServidor(calculadora, pequenas, async (base) => {
    for (const [ruta, cuerpo] of [
      ['/calcular', { datos: [] }],
      ['/calcular', { datos: 'Datos de Partida' }],
      ['/calcular', { hojas: '8º Resumen' }],
      ['/calcular', { parametros: null }],
      ['/calcular', { tarifas: [0.01] }],
      ['/pequenas/1/calcular', { datos: [{ B5: 1 }] }],
    ]) {
      const r = await fetch(`${base}${ruta}`, { method: 'POST', body: JSON.stringify(cuerpo) });
      assert.equal(r.status, 422, `${ruta} ${JSON.stringify(cuerpo)}`);
      assert.match((await r.json()).error, /^Se espera \{ datos/);
    }
    for (const [metodo, ruta] of [['GET', '/calcular'], ['POST', '/pequenas/10/calcular'], ['POST', '/pequenas/Numeros/calcular'], ['POST', '/salud'], ['POST', '/calcular/']]) {
      const r = await fetch(`${base}${ruta}`, { method: metodo, body: metodo === 'GET' ? undefined : '{}' });
      assert.equal(r.status, 404, `${metodo} ${ruta}`);
    }
  });
  assert.deepEqual(llamadas, []);
});

test('un cuerpo de 512 KB se admite y uno de un byte más es un 413, sin calcular nada', async () => {
  const { calculadora, pequenas, llamadas } = dobles();
  // Un cuerpo JSON de exactamente n bytes.
  const cuerpo = (n) => {
    const vacio = JSON.stringify({ datos: {}, relleno: '' });
    return JSON.stringify({ datos: {}, relleno: 'x'.repeat(n - Buffer.byteLength(vacio)) });
  };
  await conServidor(calculadora, pequenas, async (base) => {
    const justo = await fetch(`${base}/pequenas/1/calcular`, { method: 'POST', body: cuerpo(512 * 1024) });
    assert.equal(justo.status, 200);
    const demasiado = await fetch(`${base}/pequenas/1/calcular`, { method: 'POST', body: cuerpo(512 * 1024 + 1) });
    assert.equal(demasiado.status, 413);
    assert.deepEqual(await demasiado.json(), { error: 'Cuerpo demasiado grande' });
  });
  assert.equal(llamadas.length, 1);
});

test('la línea de órdenes responde como el servicio: 400 si no es JSON, 422 si el cuerpo tiene otra forma', () => {
  const cli = (entrada) => JSON.parse(execFileSync(process.execPath, [path.join(__dirname, '..', 'cli.js')], { input: entrada }).toString());

  assert.deepEqual(cli('{no es json'), { status: 400, body: { error: 'JSON no válido' } });
  for (const peticion of [
    { path: '/calcular', body: { datos: [] } },
    { path: '/pequenas/1/calcular', body: { hojas: {} } },
    { path: '/otra', body: { parametros: 'IVA' } },
  ]) {
    const r = cli(JSON.stringify(peticion));
    assert.equal(r.status, 422, JSON.stringify(peticion));
    assert.match(r.body.error, /^Se espera \{ datos/);
  }
});
