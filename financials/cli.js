// CONSTRUYE · Un cálculo por la entrada y la salida estándar.
//
// Para donde el servicio no puede quedarse escuchando (la vista previa en
// Vercel: la API lo arranca en su misma función). Recibe por stdin
//   { "path": "/calcular" | "/pequenas/N/calcular" | "/pequenas/numeros_gordos_solar/calcular", "body": { datos, hojas?, parametros?, tarifas? }, "id"?: "…" }
// y escribe por stdout { "status": 200 | 422 | 404 | 500, "body": … }: lo mismo
// que respondería server.js, con las mismas clases y el mismo motor. «id» es el
// del cálculo en el registro de la API, y acompaña a un fallo en stderr.
'use strict';
const { Calculadora, PlantillasPequenas, EntradaNoValida } = require('./calculadora');

const esObjeto = (x) => typeof x === 'object' && x !== null && !Array.isArray(x);
// Una plantilla pequeña por su número, o una del profesional por su id.
const clave = (x) => (/^\d$/.test(x) ? Number(x) : x);

function calcular(peticion) {
  const { path, body = {} } = esObjeto(peticion) ? peticion : {};
  const { datos = {}, hojas = [], parametros = {}, tarifas = {} } = esObjeto(body) ? body : {};
  if (!esObjeto(datos) || !esObjeto(parametros) || !esObjeto(tarifas) || !Array.isArray(hojas)) {
    return { status: 422, body: { error: 'Se espera { datos: { hoja: { celda: valor } }, parametros: {}, hojas: [] }' } };
  }
  const pequena = /^\/pequenas\/([1-9]|[a-z][a-z_]{0,40})\/calcular$/.exec(String(path));
  if (pequena) return { status: 200, body: new PlantillasPequenas().calcular(clave(pequena[1]), datos, parametros) };
  if (path === '/calcular') return { status: 200, body: new Calculadora().calcular(datos, hojas, parametros, tarifas) };
  return { status: 404, body: { error: 'No encontrado' } };
}

// El id del cálculo que manda la API, si es uno (letras, cifras y guiones).
const idDe = (peticion) => {
  const id = esObjeto(peticion) ? peticion.id : undefined;
  return typeof id === 'string' && /^[A-Za-z0-9-]{1,64}$/.test(id) ? id : '-';
};

let entrada = '';
process.stdin.setEncoding('utf8');
process.stdin.on('data', (parte) => { entrada += parte; });
process.stdin.on('end', () => {
  let respuesta;
  let peticion;
  try {
    peticion = JSON.parse(entrada);
    respuesta = calcular(peticion);
  } catch (e) {
    if (e instanceof EntradaNoValida) {
      respuesta = { status: 422, body: e.cuerpo };
    } else if (e instanceof SyntaxError && peticion === undefined) {
      respuesta = { status: 400, body: { error: 'JSON no válido' } };
    } else {
      console.error(`${esObjeto(peticion) ? String(peticion.path) : '-'} [${idDe(peticion)}]: error al calcular la plantilla`, e);
      respuesta = { status: 500, body: { error: 'Error al calcular la plantilla' } };
    }
  }
  process.stdout.write(JSON.stringify(respuesta));
});
