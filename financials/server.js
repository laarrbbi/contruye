// CONSTRUYE · Servicio de las plantillas financieras.
//
// Solo lo llama la API de Laravel (que comprueba antes que el alumno tiene
// acceso a la plantilla, y le pasa los parámetros legales vigentes): escucha
// en 127.0.0.1 salvo que PLANTILLA_HOST diga otra cosa (en Docker, la red
// interna). HyperFormula, el motor de hojas de cálculo, es GPLv3: corre aquí,
// en el servidor, y no se distribuye al navegador (ESPECIFICACION_TECNICA.md,
// punto 10).
//
//   GET  /salud                 → { ok: true } si cada plantilla calcula; 503 { ok: false, fallan: [...] } si no
//   POST /calcular              { datos, hojas?, parametros?, tarifas? } → { calculo, resumen, vista, parametros, hojas }
//   POST /pequenas/:n/calcular  { datos, parametros? } → { calculo, parametros, hoja }
//                               (:n = 1 a 5, o el id de una plantilla del profesional: numeros_gordos_solar)
//
// Lo que no se admite es un 422 { error, campo, celda?, hoja? } (EntradaNoValida).
// La API manda con cada cálculo un X-Request-Id: un fallo se registra con él, la
// ruta y el error, y se encuentra igual en el registro de la API.
'use strict';
const http = require('node:http');
const { Calculadora, PlantillasPequenas, EntradaNoValida } = require('./calculadora');

const MAX_CUERPO = 512 * 1024;

function responder(res, estado, cuerpo, cabeceras = {}) {
  const json = JSON.stringify(cuerpo);
  res.writeHead(estado, { 'Content-Type': 'application/json; charset=utf-8', 'Content-Length': Buffer.byteLength(json), ...cabeceras });
  res.end(json);
}

// El cuerpo de la petición. Uno de más de MAX_CUERPO se deja de guardar, se lee
// hasta el final y se rechaza (413): cortar la conexión mientras el cliente aún
// envía le dejaba sin la respuesta (ECONNRESET). Un cuerpo que no termina nunca
// lo corta el propio servidor HTTP de Node (requestTimeout).
function leerCuerpo(req) {
  return new Promise((resolve, reject) => {
    let tamano = 0;
    const partes = [];
    req.on('data', (parte) => {
      tamano += parte.length;
      if (tamano <= MAX_CUERPO) partes.push(parte);
      else partes.length = 0;
    });
    req.on('end', () => {
      if (tamano > MAX_CUERPO) reject(Object.assign(new Error('Cuerpo demasiado grande'), { estado: 413 }));
      else resolve(Buffer.concat(partes).toString('utf8'));
    });
    req.on('error', reject);
  });
}

// El X-Request-Id que manda la API, si es uno (letras, cifras y guiones).
const idDe = (req) => {
  const id = req.headers['x-request-id'];
  return typeof id === 'string' && /^[A-Za-z0-9-]{1,64}$/.test(id) ? id : '-';
};

// Cada plantilla calcula su ejemplo (unos 20 ms la profesional, milisegundos las
// pequeñas): así la comprobación del despliegue y la monitorización ven un motor
// que no calcula, y no solo un proceso que escucha. Un motor que falla aquí se
// sustituye, como en cualquier cálculo; la respuesta dice que falló.
function salud(calculadora, pequenas) {
  const fallan = [];
  try { calculadora.calcular({}); } catch (e) { fallan.push('profesional'); }
  for (const clave of pequenas.plantillas.keys()) {
    try { pequenas.calcular(clave, {}); } catch (e) { fallan.push(String(clave)); }
  }
  return fallan.length ? { ok: false, fallan } : { ok: true };
}

const esObjeto = (x) => typeof x === 'object' && x !== null && !Array.isArray(x);
// Una plantilla pequeña por su número, o una del profesional por su id.
const clave = (x) => (/^\d$/.test(x) ? Number(x) : x);

function crearServidor(calculadora, pequenas) {
  return http.createServer(async (req, res) => {
    try {
      if (req.method === 'GET' && req.url === '/salud') {
        const estado = salud(calculadora, pequenas);
        return responder(res, estado.ok ? 200 : 503, estado);
      }
      const pequena = req.url.match(/^\/pequenas\/([1-9]|[a-z][a-z_]{0,40})\/calcular$/);
      if (req.method === 'POST' && (req.url === '/calcular' || pequena)) {
        let peticion;
        try { peticion = JSON.parse(await leerCuerpo(req)); } catch (e) {
          if (e.estado === 413) return responder(res, 413, { error: e.message }, { Connection: 'close' });
          return responder(res, 400, { error: 'JSON no válido' });
        }
        const { datos = {}, hojas = [], parametros = {}, tarifas = {} } = peticion || {};
        if (!esObjeto(datos) || !esObjeto(parametros) || !esObjeto(tarifas) || !Array.isArray(hojas)) {
          return responder(res, 422, { error: 'Se espera { datos: { hoja: { celda: valor } }, parametros: {}, hojas: [] }' });
        }
        if (pequena) return responder(res, 200, pequenas.calcular(clave(pequena[1]), datos, parametros));
        return responder(res, 200, calculadora.calcular(datos, hojas, parametros, tarifas));
      }
      return responder(res, 404, { error: 'No encontrado' });
    } catch (e) {
      if (e instanceof EntradaNoValida) return responder(res, 422, e.cuerpo);
      console.error(`${req.method} ${req.url} [${idDe(req)}]: error al calcular la plantilla`, e);
      return responder(res, 500, { error: 'Error al calcular la plantilla' });
    }
  });
}

if (require.main === module) {
  const inicio = Date.now();
  const calculadora = new Calculadora();
  const pequenas = new PlantillasPequenas();
  const puerto = Number(process.env.PLANTILLA_PORT || 3100);
  const host = process.env.PLANTILLA_HOST || '127.0.0.1';
  crearServidor(calculadora, pequenas).listen(puerto, host, () => {
    console.log(`Plantillas cargadas en ${(Date.now() - inicio) / 1000} s · escuchando en http://${host}:${puerto}`);
  });
}

module.exports = { crearServidor };
