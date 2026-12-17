// CONSTRUYE · Las plantillas del curso, listas para muchos cálculos seguidos.
//
// Envuelve el motor de curso/2_plantilla_financiera sin tocarlo: ni el motor,
// ni las plantillas, ni ninguna fórmula cambian. Dos clases:
//
// - Calculadora: la plantilla profesional corregida (PLANTILLA_LIBRE, el extra
//   de Financials). Construir su motor cuesta unos 3 s, así que se construye
//   una vez y se reutiliza.
// - PlantillasPequenas: las 5 plantillas incluidas en el curso (módulos 1, 2,
//   5, 7 y 8) y las del profesional que traen calculadora (los números gordos
//   del solar, Módulo 1). Sin ciclos: calculan en milisegundos.
//
// Antes de cada cálculo, cada motor vuelve exactamente al estado de recién
// construido: cada celda de entrada a su contenido original (valor o fórmula
// por defecto), cada celda de corte de ciclo a 0 y la hoja «Parámetros
// legales» a los valores del paquete. Después se aplican los parámetros
// legales vigentes que manda la plataforma (los fija el administrador), las
// tarifas de referencia (valores fijos de la plantilla profesional que el
// paquete dice que son de 2002; solo las celdas que lista
// valores_de_referencia.json, nunca una fórmula) y las entradas del usuario. Así un cálculo nunca hereda nada del anterior
// (test/calculadora.test.js lo prueba celda a celda frente a un motor nuevo).
//
// Lo que llega se comprueba antes de tocar el motor, y lo que escribe el
// alumno entra como lo que es: un nombre es un texto, nunca una fórmula
// (comoEntrada). Si aun así falla el propio motor, se sustituye por uno nuevo
// antes de responder: nadie calcula sobre un motor a medio evaluar.
'use strict';
const fs = require('node:fs');
const path = require('node:path');

const PAQUETE = process.env.PLANTILLA_DIR
  || path.join(__dirname, '..', 'curso', '2_plantilla_financiera');

const { PlantillaEngine, decode } = require(path.join(PAQUETE, 'motor', 'plantillaEngine.js'));

function leer(...partes) {
  return JSON.parse(fs.readFileSync(path.join(PAQUETE, ...partes), 'utf8'));
}

// Los parámetros legales del paquete, en el formato de setParametros().
const PARAMETROS_LEGALES = leer('plantilla', 'parametros_legales.json');
const PARAMETROS_DEL_PAQUETE = Object.freeze({
  ...Object.fromEntries(PARAMETROS_LEGALES.parametros.map((p) => [p.codigo, p.valor])),
  comunidades: Object.fromEntries(PARAMETROS_LEGALES.comunidades.map((c) => [c.nombre, { itp: c.itp, ajd: c.ajd }])),
});

// Lo que el servicio no admite de una petición (422), con la parte que lo trae
// (campo: 'datos', 'hojas', 'parametros', 'tarifas' o 'plantilla') y, si es una
// celda o una hoja, cuál. Con ello la plataforma dice al alumno qué valor suyo
// cambiar, y a quien la mantiene, qué dato de la plataforma no se admite.
class EntradaNoValida extends Error {
  constructor(mensaje, campo, { celda, hoja } = {}) {
    super(mensaje);
    this.campo = campo;
    this.celda = celda;
    this.hoja = hoja;
  }

  // La respuesta 422: el mensaje del motor y dónde (lo que no hay no se envía).
  get cuerpo() {
    return { error: this.message, campo: this.campo, celda: this.celda, hoja: this.hoja };
  }
}

// Un valor del alumno, como lo que es su celda en el diccionario de entradas.
// HyperFormula lee lo que se le escribe como Excel lo que se teclea: «=…» es
// una fórmula, «2027» un número, «10%» 0,1 y «TRUE» un booleano. Un nombre (de
// la promoción, de un capítulo) es un texto, y entra con el apóstrofo inicial
// de Excel, que no forma parte del valor: la celda vale lo escrito, letra por
// letra, como en el Excel que se descarga. Sin él, un nombre como
// «=COUNTBLANK(B1:Z10000)» era una fórmula que dejaba el motor de esa
// plantilla roto para todos los alumnos. Una lista o un SI/NO llegan como su
// opción (un texto, igual con apóstrofo que sin él); una cifra, como número;
// una fecha, como su número de serie o como «AAAA-MM-DD» o «dd/mm/aaaa», que
// convierte el motor. Nada más es una entrada.
const FECHA = /^(\d{4}-\d{2}-\d{2}|\d{1,2}\/\d{1,2}\/\d{4})$/;
function comoEntrada(meta, valor, celda) {
  if (valor === null || (typeof valor === 'number' && Number.isFinite(valor))) return valor;
  if (typeof valor !== 'string') throw new EntradaNoValida(`${celda}: se espera un texto, una cifra o nada`, 'datos', { celda });
  if (meta.tipo === 'fecha') {
    if (!FECHA.test(valor)) throw new EntradaNoValida(`Fecha no válida: ${valor}`, 'datos', { celda });
    return valor;
  }
  return valor === '' ? valor : `'${valor}`;
}

// Las celdas de tarifa que la plataforma puede fijar (valores_de_referencia.json):
// [{ hoja, celda }] de la plantilla profesional. Ninguna es una fórmula ni una entrada.
const REFERENCIA = JSON.parse(fs.readFileSync(path.join(__dirname, 'valores_de_referencia.json'), 'utf8'));
function celdasDeTarifa() {
  const celdas = [];
  for (const g of REFERENCIA.tarifas) {
    if (g.tabla) {
      for (const f of g.tabla.filas) for (const c of g.tabla.columnas) celdas.push({ hoja: g.hoja, celda: `${c.col}${f.fila}` });
    }
    for (const c of g.celdas || []) celdas.push({ hoja: c.hoja || g.hoja, celda: c.celda });
  }
  return celdas;
}

// Un motor y lo necesario para devolverlo a su estado de recién construido.
// Una plantilla sin hoja «Parámetros legales» (los números gordos del solar no
// llevan impuestos) no recibe parámetros: el motor no tendría dónde ponerlos.
class Plantilla {
  constructor(plantilla, entradas, tarifas = []) {
    this.plantilla = plantilla;
    this.entradas = entradas;
    this.conParametros = plantilla.hojas.some((h) => h.nombre === 'Parámetros legales');
    this.porCelda = new Map(entradas.entradas.map((e) => [`${e.hoja}!${e.celda}`, e]));
    this.motor = this.motorNuevo();

    // Contenido original de cada celda de entrada: su fórmula por defecto o
    // su valor, tal como viene en la plantilla (null si estaba vacía).
    const hojas = Object.fromEntries(plantilla.hojas.map((h) => [h.nombre, h.celdas]));
    this.originales = entradas.entradas.map((e) => {
      const celda = hojas[e.hoja] && hojas[e.hoja][e.celda];
      const contenido = celda === undefined ? null : (celda.f !== undefined ? celda.f : celda.v);
      return { hoja: e.hoja, celda: e.celda, contenido };
    });

    // Las celdas de tarifa que se pueden fijar, con su valor del paquete.
    this.tarifas = new Map(tarifas.map((t) => {
      const celda = hojas[t.hoja] && hojas[t.hoja][t.celda];
      if (!celda || celda.f !== undefined || typeof celda.v !== 'number') {
        throw new Error(`${t.hoja}!${t.celda} no es un valor fijo de la plantilla`);
      }
      return [`${t.hoja}!${t.celda}`, { ...t, contenido: celda.v }];
    }));
  }

  motorNuevo() {
    return new PlantillaEngine(this.plantilla, this.entradas, this.conParametros ? PARAMETROS_LEGALES : null);
  }

  // Un motor nuevo en lugar del que ha fallado (el de la plantilla profesional
  // tarda unos segundos en construirse; los de las pequeñas, milisegundos).
  sustituir(error) {
    console.error(`${this.plantilla.nombre}: el motor ha fallado y se sustituye por uno nuevo.`, error);
    this.motor = this.motorNuevo();
  }

  // Un cálculo sobre el motor compartido. Una entrada no admitida es
  // EntradaNoValida (422) y deja el motor limpio; cualquier otro fallo es del
  // propio motor, que se sustituye antes de responder: el cálculo siguiente,
  // de este alumno o de otro, no hereda un grafo a medio evaluar.
  conMotor(calculo) {
    try {
      return calculo();
    } catch (e) {
      if (!(e instanceof EntradaNoValida)) this.sustituir(e);
      throw e;
    }
  }

  // datos = { hoja: { celda: valor } }, comprobados antes de tocar el motor.
  comoEntradas(datos) {
    const entradas = Object.create(null);
    for (const [hoja, celdas] of Object.entries(datos || {})) {
      if (typeof celdas !== 'object' || celdas === null || Array.isArray(celdas)) {
        throw new EntradaNoValida(`Se espera { celda: valor } en la hoja ${hoja}`, 'datos', { hoja });
      }
      entradas[hoja] = Object.create(null);
      for (const [celda, valor] of Object.entries(celdas)) {
        const meta = this.porCelda.get(`${hoja}!${celda}`);
        if (!meta) throw new EntradaNoValida(`La celda ${hoja}!${celda} no es una entrada de la plantilla`, 'datos', { celda: `${hoja}!${celda}` });
        entradas[hoja][celda] = comoEntrada(meta, valor, `${hoja}!${celda}`);
      }
    }
    return entradas;
  }

  // tarifas = { hoja: { celda: número } }: solo las celdas de la lista, solo números.
  comoTarifas(tarifas) {
    const cambios = [];
    for (const [hoja, celdas] of Object.entries(tarifas || {})) {
      if (typeof celdas !== 'object' || celdas === null) throw new EntradaNoValida(`Tarifas de ${hoja} no válidas`, 'tarifas', { hoja });
      for (const [celda, valor] of Object.entries(celdas)) {
        if (!this.tarifas.has(`${hoja}!${celda}`)) throw new EntradaNoValida(`${hoja}!${celda} no es una tarifa de referencia`, 'tarifas', { celda: `${hoja}!${celda}` });
        if (typeof valor !== 'number' || !Number.isFinite(valor) || valor < 0) throw new EntradaNoValida(`${hoja}!${celda}: se espera un número`, 'tarifas', { celda: `${hoja}!${celda}` });
        cambios.push({ hoja, celda, valor });
      }
    }
    return cambios;
  }

  // Deja el motor como recién construido.
  restablecer() {
    const hf = this.motor.hf;
    hf.suspendEvaluation();
    for (const o of this.originales) {
      const { row, col } = decode(o.celda);
      hf.setCellContents({ sheet: this.motor.ids[o.hoja], row, col }, [[o.contenido]]);
    }
    for (const c of this.motor.cortes) {
      hf.setCellContents({ sheet: c.sheetId, row: c.row, col: c.col }, [[0]]);
    }
    for (const t of this.tarifas.values()) {
      const { row, col } = decode(t.celda);
      hf.setCellContents({ sheet: this.motor.ids[t.hoja], row, col }, [[t.contenido]]);
    }
    hf.resumeEvaluation();
    if (this.motor.parametros) this.motor.setParametros(PARAMETROS_DEL_PAQUETE);
  }

  // cambios = comoTarifas(…): [{ hoja, celda, valor }].
  fijarTarifas(cambios) {
    const hf = this.motor.hf;
    hf.suspendEvaluation();
    for (const c of cambios) {
      const { row, col } = decode(c.celda);
      hf.setCellContents({ sheet: this.motor.ids[c.hoja], row, col }, [[c.valor]]);
    }
    hf.resumeEvaluation();
  }

  // Parámetros legales vigentes, tarifas y entradas del usuario, en ese orden,
  // sobre el motor recién restablecido. Un valor no admitido deja el motor
  // limpio. Un motor que ya no se deja restablecer (lo dejó así un fallo
  // anterior) se sustituye, y el cálculo sigue con el nuevo.
  preparar(datos, parametros, tarifas) {
    const entradas = this.comoEntradas(datos);
    const cambios = this.comoTarifas(tarifas);
    try {
      this.restablecer();
    } catch (e) {
      this.sustituir(e);
    }
    if (this.motor.parametros) {
      try {
        this.motor.setParametros(parametros || {});
      } catch (e) {
        // El motor comprueba cada parámetro mientras los escribe: los ya
        // escritos se quitan. Si el motor no se deja restablecer, ese error
        // sube y conMotor lo sustituye.
        this.restablecer();
        throw new EntradaNoValida(e.message, 'parametros');
      }
    }
    this.fijarTarifas(cambios);
    this.motor.setDatos(entradas);
  }

  // Una hoja como la mostraría Excel: cada celda con su valor calculado y su
  // formato de número original.
  hoja(nombre) {
    const h = this.plantilla.hojas.find((x) => x.nombre === nombre);
    const celdas = {};
    for (const [addr, c] of Object.entries(h.celdas)) {
      celdas[addr] = { v: this.motor.valor(nombre, addr), nf: c.nf };
    }
    return { nombre, dimension: h.dimension || null, celdas };
  }
}

class Calculadora extends Plantilla {
  constructor() {
    super(leer('plantilla', 'plantilla_libre.json'), leer('plantilla', 'entradas.json'), celdasDeTarifa());
    this.vista = leer('plantilla', 'vista_simplificada.json');
  }

  // datos = { 'Datos de Partida': { C9: 24, D79: '01/01/2027', … } }
  // hojas = nombres de hojas completas que se quieren de vuelta.
  // parametros = { IVA_GENERAL: 0.21, …, comunidades: { 'Cataluña': { itp, ajd } } }
  // tarifas = { '3ª Construcción': { R39: 0.012, … } } (valores_de_referencia.json)
  calcular(datos, hojas = [], parametros = {}, tarifas = {}) {
    // Una hoja de la plantilla, por su nombre: «Datos de Partida» es la hoja 0,
    // y un nombre como «constructor» no es una hoja aunque lo tenga todo objeto.
    for (const nombre of hojas) {
      if (typeof nombre !== 'string' || !Object.hasOwn(this.motor.ids, nombre) || nombre === '__iteracion__') {
        throw new EntradaNoValida(`La hoja ${nombre} no existe en la plantilla`, 'hojas', { hoja: String(nombre) });
      }
    }
    return this.conMotor(() => {
      this.preparar(datos, parametros, tarifas);
      const calculo = this.motor.calcular();
      return {
        calculo,
        resumen: this.motor.resumenCoste(),
        vista: this.motor.vistaSimplificada(this.vista),
        parametros: this.motor.parametrosVigentes(),
        // El aviso de calendario junto al mes cero (Datos de Partida E79): «AVISO…»
        // si algún pago cae fuera de los 48 meses del cash-flow.
        calendario: this.motor.valor('Datos de Partida', 'E79'),
        hojas: Object.fromEntries(hojas.map((nombre) => [nombre, this.hoja(nombre)])),
      };
    });
  }
}

// Las 5 plantillas pequeñas del curso, por número, y las del profesional con
// calculadora, por su id (plantillas_pequenas/indice.json).
class PlantillasPequenas {
  constructor() {
    this.indice = leer('plantillas_pequenas', 'indice.json');
    const cargar = (p) => new Plantilla(leer('plantillas_pequenas', p.plantilla), leer('plantillas_pequenas', p.entradas));
    this.plantillas = new Map([
      ...this.indice.plantillas.map((p) => [p.numero, cargar(p)]),
      ...(this.indice.plantillas_del_profesional || []).filter((p) => p.plantilla).map((p) => [p.id, cargar(p)]),
    ]);
  }

  // clave = el número (1 a 5) o el id de una plantilla del profesional ('numeros_gordos_solar').
  calcular(clave, datos, parametros = {}) {
    const plantilla = this.plantillas.get(clave);
    if (!plantilla) throw new EntradaNoValida(`No hay plantilla ${clave}`, 'plantilla');
    return plantilla.conMotor(() => {
      plantilla.preparar(datos, parametros);
      const calculo = plantilla.motor.calcular();
      return {
        calculo,
        parametros: plantilla.motor.parametrosVigentes(),
        // La hoja de la plantilla (la primera; la otra, si la hay, es «Parámetros legales»).
        hoja: plantilla.hoja(plantilla.plantilla.hojas[0].nombre),
      };
    });
  }
}

module.exports = { Calculadora, PlantillasPequenas, EntradaNoValida, PAQUETE, PARAMETROS_DEL_PAQUETE };
