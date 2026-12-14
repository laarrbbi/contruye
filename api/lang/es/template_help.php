<?php

/*
 * The «?» beside each value of a template (TemplateHelp): what the value is,
 * told to someone who has never built anything, and Nicolás's own figure for
 * it, as the lesson named in config/template_help.php tells it.
 *
 * Written by us, not by the instructor: the template's labels, formulas and
 * values stay as delivered, and these words are shown beside them, never in
 * their place (constitution II, amendment 2026-12-14).
 *
 * `what` carries no rate and no amount of its own: a legal figure is the
 * template's («Parámetros legales») or the lesson's, never ours. In `example`,
 * {B5} is that cell of Nicolás's run (config/assistant_examples.php), written
 * as the course writes it; any other figure there is one the lesson gives
 * (TemplateHelpTest checks every one against the lesson's text).
 *
 * `professional` is the professional template (Financials, the extra). Its
 * inputs repeat by blocks, so an input is explained by one or more of the
 * texts of `inputs`, joined in the order config/template_help.php gives; each
 * says what the template does with the value, checked against its formulas.
 * `example` words the value the package's 24-home example gives a cell
 * ({valor}, written by TemplateHelp). `results` explains the rows of the cost
 * summary with the professional's real example, every figure from Lesson F.3.
 */

return [
    'calculators' => [
        // Plantilla 1 · Compra del solar (Module 1).
        '1' => [
            'B4' => [
                'what' => 'La comunidad autónoma donde está el solar. Cada comunidad fija sus propios tipos de ITP y de AJD, los impuestos de la compra, así que de ella depende cuánto pagas.',
                'example' => 'El solar de Nicolás está en Alicante: elige {B4}.',
            ],
            'B5' => [
                'what' => 'Lo que acuerdas pagar al vendedor por el terreno, sin impuestos ni gastos. Sobre este precio se calculan después el impuesto de la compra y la notaría.',
                'example' => 'Nicolás paga {B5} € por su solar.',
            ],
            'B6' => [
                'what' => 'Quién te vende decide qué impuesto paga la compra. Si vende una empresa o un profesional, la compra lleva IVA y, además, AJD: elige SI. Si vende un particular, no hay IVA y pagas ITP: elige NO.',
                'example' => 'A Nicolás le vende un particular: elige {B6} y paga ITP, no IVA.',
            ],
            'B7' => [
                'what' => 'Los metros cuadrados que el planeamiento te deja construir en el solar, sumando todas las plantas. Se llaman m² de techo. Con ellos sabrás cuánto te cuesta el suelo por cada metro que podrás construir.',
                'example' => 'En el solar de Nicolás salen {B7} m² de techo.',
            ],
            'B8' => [
                'what' => 'Firmar la escritura ante notario e inscribirla en el Registro de la Propiedad cuesta dinero. Aquí lo estimas como un porcentaje del precio; después pides presupuesto a la notaría para afinarlo.',
                'example' => 'Nicolás lo estima en torno al {B8} del precio, y pidió presupuesto a la notaría para afinarlo.',
            ],
            'B9' => [
                'what' => 'Otros gastos de la compra, en euros. La plusvalía municipal es el impuesto del ayuntamiento sobre lo que ha subido el valor del terreno: la paga el vendedor, salvo que pactéis otra cosa. API es el agente inmobiliario: su comisión va aquí si la pagas tú.',
                'example' => 'Nicolás no pone nada aquí: la plusvalía municipal la paga el vendedor.',
            ],
            'B10' => [
                'what' => 'Lo que gastas en comprobar el solar antes de comprarlo: la revisión legal y urbanística (la due diligence), la tasación y los estudios técnicos del terreno.',
                'example' => 'Nicolás cuenta {B10} € de due diligence, tasación y estudios.',
            ],
            'B13' => [
                'what' => 'Si te vende una empresa, pagas el IVA general sobre el precio. No es un coste: tu sociedad lo adelanta el día de la compra y lo recupera después en sus declaraciones de IVA. Por eso no entra en el coste del solar, pero sí en el dinero que necesitas ese día.',
                'example' => 'A Nicolás le vende un particular: no hay IVA y esta línea le sale a cero.',
            ],
            'B14' => [
                'what' => 'Actos Jurídicos Documentados: el impuesto de la escritura cuando la compra lleva IVA. Es un porcentaje del precio que fija cada comunidad, y no se recupera: es coste del solar.',
                'example' => 'Nicolás no lo paga: compra a un particular, y su impuesto es el ITP.',
            ],
            'B15' => [
                'what' => 'Impuesto sobre Transmisiones Patrimoniales: lo pagas cuando compras a un particular, sin IVA. Es un porcentaje del precio que fija cada comunidad, y no se recupera: es coste del solar.',
                'example' => 'Nicolás paga el ITP de la Comunitat Valenciana, el 9 %: {B15} sobre los {B5} € del solar.',
            ],
            'B16' => [
                'what' => 'La notaría y el registro en euros: el precio del solar por el porcentaje que has estimado arriba.',
                'example' => 'A Nicolás le salen {B16}: en torno al {B8} del precio.',
            ],
            'B17' => [
                'what' => 'Lo que de verdad te cuesta el solar: el precio más todo lo que no recuperas (el ITP o el AJD, la notaría y el registro, la plusvalía y otros, la due diligence y los estudios). El IVA no está, porque lo recuperas. Es la cifra que llevas a tu estudio de viabilidad.',
                'example' => 'A Nicolás el solar le cuesta {B17}: los {B5} € del precio más el ITP, la notaría, el registro y los estudios.',
            ],
            'B18' => [
                'what' => 'El dinero que debes tener disponible el día de la firma: el coste del solar más el IVA, si lo hay, que adelantas aunque después lo recuperes.',
                'example' => 'Como Nicolás no paga IVA, necesita lo mismo que le cuesta el solar: {B17}.',
            ],
            'B19' => [
                'what' => 'Lo que te cuesta el suelo por cada metro cuadrado que puedes construir: el coste del solar entre la edificabilidad. Sirve para comparar solares de distinto tamaño.',
                'example' => 'A Nicolás le sale a {B19} de techo.',
            ],
            'B20' => [
                'what' => 'El porcentaje de impuesto que la plantilla ha aplicado a tu compra: el AJD de tu comunidad si lleva IVA, o su ITP si no. Sale de la hoja «Parámetros legales», que CONSTRUYE mantiene al día.',
                'example' => 'A Nicolás le aplica el ITP de la Comunitat Valenciana: el 9 %.',
            ],
        ],

        // The professional's «Números gordos del solar» (Module 1).
        'numeros_gordos_solar' => [
            'C4' => [
                'what' => 'En qué situación está el suelo según el planeamiento. «Urbano consolidado» es suelo de ciudad ya terminado, con calles y servicios, donde puedes pedir licencia y construir. Es un dato para tu ficha: la plantilla no calcula con él.',
                'example' => 'El solar de Nicolás está en suelo urbano consolidado, con servicios.',
            ],
            'C5' => [
                'what' => 'Los metros cuadrados de suelo que mide la parcela (m²s). No son los que puedes construir: esos son los de techo, que van debajo.',
                'example' => 'El solar de Nicolás mide {C5} m².',
            ],
            'C6' => [
                'what' => 'Los metros cuadrados de techo (m²t) que puedes construir para viviendas, sumando todas las plantas. Te los da la edificabilidad de la zona.',
                'example' => 'Con la edificabilidad de su zona, a Nicolás le salen {C6} m² de techo en B+5.',
            ],
            'C7' => [
                'what' => 'Si el planeamiento te deja construir también locales u oficinas, pon aquí cuántos m² de techo de ese uso te da por cada m² de suelo. Si solo vas a hacer viviendas, déjalo a cero.',
                'example' => 'Nicolás solo hace viviendas: lo deja a cero.',
            ],
            'C8' => [
                'what' => 'Los m² de techo de vivienda: repite la edificabilidad residencial que has puesto arriba.',
                'example' => 'Para Nicolás, {C6} m² de techo.',
            ],
            'C9' => [
                'what' => 'Los m² de techo de locales u oficinas: la superficie del solar por la edificabilidad de ese uso.',
                'example' => 'Nicolás no tiene: le sale cero.',
            ],
            'C10' => [
                'what' => 'Todo lo que puedes construir: el techo de vivienda más el de locales. Sobre este total se calculan el precio del solar, el coste y las ventas.',
                'example' => 'A Nicolás le salen {C6} m² de techo en total, todos de vivienda.',
            ],
            'C11' => [
                'what' => 'La parte del solar que el edificio puede ocupar en planta. Es un dato para tu ficha: la plantilla no calcula con él.',
                'example' => 'Nicolás deja el dato del ejemplo del profesional que trae la plantilla.',
            ],
            'C12' => [
                'what' => 'Cuántas plantas tendrá el edificio. Se escribe con la planta baja y las que van encima: «B+5» es planta baja más cinco. Es un dato para tu ficha: la plantilla no calcula con él.',
                'example' => 'El edificio de Nicolás es {C12}.',
            ],
            'C13' => [
                'what' => 'Lo que vas a construir con ese techo: cuántas viviendas y de qué tipo. Es un dato para tu ficha: la plantilla no calcula con él.',
                'example' => 'A Nicolás le salen 18 viviendas, 2 de ellas áticos.',
            ],
            'C14' => [
                'what' => 'Lo que vale el solar según estos números: el total de m² de techo por la repercusión que pones debajo. No lleva impuestos, notaría ni registro: eso lo afinas con la Plantilla 1.',
                'example' => 'A Nicolás el solar le sale por {C14}: {C6} m² de techo a {C15} € cada uno.',
            ],
            'C15' => [
                'what' => 'La repercusión del suelo: cuánto pagas de suelo por cada m² de techo que puedes construir. Es la forma habitual de poner precio a un solar, porque un solar vale lo que deja construir.',
                'example' => 'Nicolás cuenta el suelo a {C15} € el m² de techo.',
            ],
            'C16' => [
                'what' => 'Lo que cuesta urbanizar, por cada m² de techo: calles, aceras y redes de agua, luz y saneamiento. Si el solar ya tiene calles y servicios, es cero.',
                'example' => 'El solar de Nicolás ya tiene servicios: lo deja a cero.',
            ],
            'C17' => [
                'what' => 'Lo que cuesta construir cada m² de techo, a precio de hoy. Cambia con las calidades y con la provincia: pídelo a constructoras de tu zona. La casilla trae el precio del ejemplo del profesional, que es de hace años.',
                'example' => 'Nicolás pone {C17} €/m², el precio de hoy para sus calidades medias-altas.',
            ],
            'C18' => [
                'what' => 'Todo lo demás que cuesta la promoción además del suelo y la obra: licencias, proyectos y otros gastos, estimado como un porcentaje del coste de construcción.',
                'example' => 'Nicolás cuenta un {C18} sobre la construcción.',
            ],
            'C19' => [
                'what' => 'Lo que te cuesta en total cada m² de techo: la construcción con su porcentaje de licencias, proyectos y otros, más la urbanización, más el suelo.',
                'example' => 'A Nicolás le suma la construcción a {C17} €/m², su {C18} de licencias, proyectos y otros, y el suelo a {C15} €.',
            ],
            'C20' => [
                'what' => 'Lo que quieres ganar, como porcentaje sobre el coste. Con él la plantilla calcula a qué precio tienes que vender.',
                'example' => 'Nicolás busca un beneficio del {C20} sobre el coste.',
            ],
            'C21' => [
                'what' => 'Los m² construidos (m²c) de una vivienda normal de tu promoción. Sirve para pasar del precio por metro al precio de una vivienda.',
                'example' => 'La vivienda tipo de Nicolás tiene {C21} m².',
            ],
            'C22' => [
                'what' => 'El precio al que tendrías que vender una vivienda tipo, sin IVA: el precio por m² por los metros de la vivienda tipo.',
                'example' => 'A Nicolás le sale a unos {C22} una vivienda tipo de {C21} m², sin IVA.',
            ],
            'C23' => [
                'what' => 'El precio por m² al que necesitas vender para cubrir el coste y ganar tu beneficio: el coste de cada m² de techo más ese porcentaje. Compáralo con lo que se vende en la zona: si el mercado no lo paga, el solar no da los números.',
                'example' => 'La plantilla le dice a Nicolás que necesita vender a {C23}.',
            ],
            'C24' => [
                'what' => 'Lo que ingresarías vendiéndolo todo, sin IVA: el precio por m² por el total de m² de techo.',
                'example' => 'A Nicolás le salen {C24} por toda la promoción.',
            ],
            'C25' => [
                'what' => 'Lo que ganas: las ventas menos el coste total de la promoción, antes de impuestos.',
                'example' => 'Para Nicolás, lo que queda de sus {C24} de ventas después de pagar el coste: el {C20} sobre el coste que buscaba.',
            ],
            'C26' => [
                'what' => 'El beneficio dividido entre las ventas: qué parte de cada euro que vendes es ganancia. No es lo mismo que el beneficio sobre coste: el mismo beneficio da un porcentaje más bajo sobre las ventas que sobre el coste.',
                'example' => 'Nicolás busca un {C20} sobre el coste; medido sobre las ventas, el porcentaje sale más bajo.',
            ],
            'C27' => [
                'what' => 'Lo que cuesta hacer toda la promoción, con el suelo dentro: el coste de cada m² de techo por el total de m² de techo.',
                'example' => 'Para Nicolás: sus {C6} m² de techo por lo que le cuesta cada uno, con el suelo, la construcción y lo demás.',
            ],
        ],

        // Plantilla 2 · Viabilidad rápida y método residual (Module 2).
        '2' => [
            'B4' => [
                'what' => 'La comunidad autónoma del solar. De ella sale el impuesto de la compra del suelo, el ITP o el AJD, que fija cada comunidad.',
                'example' => 'Nicolás pone {B4}.',
            ],
            'B5' => [
                'what' => 'Si te vende el solar una empresa, la compra lleva IVA y pagas AJD: elige SI. Si te lo vende un particular, no lleva IVA y pagas ITP: elige NO. La plantilla aplica el tipo de tu comunidad.',
                'example' => 'Nicolás elige {B5}: su solar va sin IVA, porque vende un particular.',
            ],
            'B6' => [
                'what' => 'Los m² construidos que vas a vender en total. Te los da el encaje del arquitecto. Las ventas y el coste de la obra se calculan sobre ellos.',
                'example' => 'El encaje del arquitecto de Nicolás da {B6} m² construidos.',
            ],
            'B7' => [
                'what' => 'Cuántas viviendas tiene la promoción. Aquí solo sirve para sacar el precio medio de cada una.',
                'example' => 'Nicolás hace {B7} viviendas.',
            ],
            'B8' => [
                'what' => 'A cuánto vas a vender cada m² construido, sin IVA. No lo decides a ojo: sale de tu estudio de mercado, mirando a qué venden las promociones de tu zona.',
                'example' => 'A Nicolás su estudio de mercado le da {B8} € el m² construido, sin IVA.',
            ],
            'B9' => [
                'what' => 'Lo que te cobra la constructora por cada m² construido. Cambia con las calidades y con la provincia: pide precio a constructoras de tu zona.',
                'example' => 'A Nicolás dos constructoras locales le dan {B9} €/m², para unas calidades medias-altas.',
            ],
            'B10' => [
                'what' => 'Lo que cuesta, en euros, urbanizar lo que le falte al solar y conectar el edificio a las redes de agua, luz, gas, saneamiento y telecomunicaciones. Es fácil olvidarlo.',
                'example' => 'Nicolás cuenta {B10} € de urbanización y acometidas. No las olvidó: olvidarlas es uno de los errores típicos.',
            ],
            'B11' => [
                'what' => 'Lo que cobran los técnicos por los proyectos y por dirigir la obra: arquitecto, aparejador e ingenieros. Se estima como un porcentaje del coste de construcción.',
                'example' => 'Nicolás deja el {B11} de la construcción que trae la plantilla.',
            ],
            'B12' => [
                'what' => 'Lo que pagas al ayuntamiento por construir: la tasa de la licencia y el ICIO, el impuesto sobre construcciones. El tipo exacto está en la ordenanza fiscal de tu municipio: pídela.',
                'example' => 'Nicolás, con la ordenanza de su ayuntamiento delante, lo deja en el {B12} sobre la construcción.',
            ],
            'B13' => [
                'what' => 'Los seguros de la obra, el organismo de control técnico (OCT) que revisa el proyecto y la obra para la aseguradora, y el control de calidad de lo que se construye. Se estima como un porcentaje de la construcción.',
                'example' => 'Nicolás cuenta el {B13} de la construcción.',
            ],
            'B14' => [
                'what' => 'Lo que cuesta vender: la comisión de quien vende, la publicidad y el punto de venta. Se estima como un porcentaje de las ventas.',
                'example' => 'Nicolás cuenta el {B14} de las ventas.',
            ],
            'B15' => [
                'what' => 'Lo que te cuesta el dinero del banco: los intereses, las comisiones y los gastos del préstamo promotor. Aquí es una primera estimación sobre las ventas; se afina con la Plantilla 3.',
                'example' => 'Nicolás pone el {B15} de las ventas, y lo afinará con el banco.',
            ],
            'B16' => [
                'what' => 'Lo que cuesta tener abierta tu empresa mientras dura la promoción: sueldos, oficina y asesoría.',
                'example' => 'Nicolás cuenta el {B16} de las ventas.',
            ],
            'B17' => [
                'what' => 'Lo que quieres ganar, como porcentaje de las ventas y antes de impuestos. Con él la plantilla calcula lo máximo que puedes pagar por el solar. El curso marca un mínimo: por debajo, el riesgo no compensa.',
                'example' => 'Nicolás busca un margen del {B17} de las ventas.',
            ],
            'B18' => [
                'what' => 'Lo que pide el propietario por el solar, sin impuestos. La plantilla lo compara con el precio máximo que te deja pagar tu margen objetivo.',
                'example' => 'A Nicolás el propietario le pide {B18} €.',
            ],
            'B21' => [
                'what' => 'Todo lo que ingresas si vendes todas las viviendas, sin IVA: los m² construidos por el precio de venta por m².',
                'example' => 'A Nicolás le salen unas ventas de {B21}.',
            ],
            'B22' => [
                'what' => 'Lo que cuesta la obra: los m² construidos por el coste de construcción por m².',
                'example' => 'A Nicolás la obra le sale por {B22}, a {B9} €/m².',
            ],
            'B23' => [
                'what' => 'Los honorarios técnicos en euros: el coste de construcción por el porcentaje que has puesto arriba.',
                'example' => 'A Nicolás, {B23}: el {B11} de la construcción.',
            ],
            'B24' => [
                'what' => 'Las licencias, el ICIO y las tasas en euros: el coste de construcción por su porcentaje.',
                'example' => 'A Nicolás, {B24}: el {B12} sobre la construcción.',
            ],
            'B25' => [
                'what' => 'Los seguros, el OCT, el control de calidad y otros en euros: el coste de construcción por su porcentaje.',
                'example' => 'A Nicolás, {B25}: el {B13} de la construcción.',
            ],
            'B26' => [
                'what' => 'El importe de urbanización y acometidas que has puesto arriba, tal cual.',
                'example' => 'A Nicolás, {B26}.',
            ],
            'B27' => [
                'what' => 'Lo que cuesta vender, en euros: las ventas por el porcentaje de comercialización.',
                'example' => 'A Nicolás, {B27}: el {B14} de las ventas.',
            ],
            'B28' => [
                'what' => 'Los gastos financieros en euros: las ventas por su porcentaje.',
                'example' => 'A Nicolás, {B28}: el {B15} de las ventas.',
            ],
            'B29' => [
                'what' => 'Los gastos generales en euros: las ventas por su porcentaje.',
                'example' => 'A Nicolás, {B29}: el {B16} de las ventas.',
            ],
            'B30' => [
                'what' => 'La suma de todo lo anterior: lo que cuesta la promoción sin contar el solar. Es lo que el método residual resta de las ventas.',
                'example' => 'A Nicolás le suman {B30} de costes sin suelo.',
            ],
            'B31' => [
                'what' => 'El porcentaje de impuesto que pagará la compra del solar: el AJD de tu comunidad si lleva IVA, o su ITP si no. Sale de la hoja «Parámetros legales».',
                'example' => 'A Nicolás le aplica su ITP del 9 %.',
            ],
            'B32' => [
                'what' => 'Lo máximo que puedes pagar por el solar y seguir ganando tu margen objetivo. Es el método residual: a las ventas les quitas los costes sin suelo y el beneficio que buscas, y lo que queda es lo que puedes pagar por el solar, con su impuesto. Si te piden más, negocia o no compres.',
                'example' => 'A Nicolás le sale en {B32}. El propietario pide {B18} €.',
            ],
            'B33' => [
                'what' => 'Lo que te cuesta el solar si lo pagas al precio que piden: ese precio más el ITP o el AJD. No lleva notaría ni registro: eso lo afinas con la Plantilla 1.',
                'example' => 'A Nicolás, {B33}: el solar con su ITP del 9 %.',
            ],
            'B34' => [
                'what' => 'Todo lo que cuesta la promoción: los costes sin suelo más el solar con su impuesto. Es la cifra que llevarás al banco y a la Plantilla 3.',
                'example' => 'A Nicolás le sale un coste total de {B34}.',
            ],
            'B35' => [
                'what' => 'Lo que ganas: las ventas menos el coste total, antes del Impuesto sobre Sociedades.',
                'example' => 'A Nicolás, {B35}.',
            ],
            'B36' => [
                'what' => 'El beneficio dividido entre las ventas: qué parte de cada euro que vendes es ganancia. Es el número con el que decides si la promoción compensa.',
                'example' => 'A Nicolás le sale un {B36}: pasa con holgura del mínimo del 15 %.',
            ],
            'B37' => [
                'what' => 'SÍ cuando el precio que piden por el solar no pasa del precio máximo del método residual; NO cuando lo supera. Con un NO, a ese precio no llegas a tu margen objetivo.',
                'example' => 'A Nicolás le sale SÍ: el método residual le deja pagar hasta {B32} y el propietario pide {B18} €.',
            ],
            'B38' => [
                'what' => 'Lo que pagas de suelo por cada m² construido: el precio que piden por el solar entre la edificabilidad.',
                'example' => 'Nicolás paga una repercusión de 45 € por m² construido.',
            ],
            'B39' => [
                'what' => 'Lo que vale de media cada vivienda, sin IVA: las ventas entre el número de viviendas. Compáralo con lo que puede pagar tu comprador.',
                'example' => 'A Nicolás le sale un precio medio de {B39} sin IVA.',
            ],
            'B40' => [
                'what' => 'El mismo precio medio con el IVA de la vivienda nueva: lo que paga de verdad el comprador.',
                'example' => 'A Nicolás, {B40} con el 10 % de IVA.',
            ],
        ],

        // Plantilla 3 · Préstamo promotor (Module 5).
        '3' => [
            'B4' => [
                'what' => 'Todo lo que cuesta la promoción, con el solar dentro. Lo traes de la Plantilla 2. El banco presta un porcentaje de este coste.',
                'example' => 'Nicolás parte del coste total de su Plantilla 2: {B4} €.',
            ],
            'B5' => [
                'what' => 'La parte del coste que te presta el banco. El resto lo pones tú: son tus fondos propios.',
                'example' => 'A Nicolás el banco le financia el {B5}.',
            ],
            'B6' => [
                'what' => 'Lo que te cobra el banco cada año, en porcentaje, por el dinero que ya has dispuesto. Sale de la oferta del banco.',
                'example' => 'El préstamo de Nicolás va a un interés del {B6} anual.',
            ],
            'B7' => [
                'what' => 'Lo que cobra el banco, una sola vez, por abrir el préstamo: un porcentaje del importe prestado.',
                'example' => 'A Nicolás le cobran una comisión de apertura del {B7}.',
            ],
            'B8' => [
                'what' => 'Cuánto dura la obra. El banco no te entrega el préstamo de golpe: lo vas disponiendo con cada certificación de obra, y solo pagas intereses de lo que ya has dispuesto.',
                'example' => 'La obra de Nicolás dura {B8} meses, en los que dispone por certificaciones.',
            ],
            'B9' => [
                'what' => 'El tiempo que pasa entre que acabas la obra y firmas las escrituras con los compradores. En esos meses ya debes el préstamo entero y pagas intereses por todo.',
                'example' => 'Nicolás cuenta {B9} meses más hasta las escrituras de venta.',
            ],
            'B10' => [
                'what' => 'Lo que cobra la sociedad de tasación del banco: la tasación de la promoción y la comprobación del avance de la obra antes de cada disposición del préstamo.',
                'example' => 'Entre tasación, notaría y registro, Nicolás cuenta {B21}.',
            ],
            'B11' => [
                'what' => 'El préstamo promotor es una hipoteca: se firma ante notario y se inscribe en el Registro de la Propiedad. Aquí va lo que cuestan las dos cosas.',
                'example' => 'Entre tasación, notaría y registro, Nicolás cuenta {B21}.',
            ],
            'B12' => [
                'what' => 'Una hipoteca no garantiza solo el dinero prestado, sino también sus intereses y gastos: por eso se inscribe por más que el préstamo. Aquí pones cuántas veces. La plantilla solo lo usa para calcular el AJD del préstamo, más abajo.',
                'example' => 'Nicolás deja el valor que trae la plantilla.',
            ],
            'B15' => [
                'what' => 'Lo que te presta el banco: el coste total por el porcentaje que financia.',
                'example' => 'A Nicolás, {B15}: el {B5} de su coste.',
            ],
            'B16' => [
                'what' => 'Lo que tienes que poner tú: el coste total menos el préstamo. El solar que ya has pagado cuenta como fondos propios.',
                'example' => 'Nicolás pone {B16}, el 30 %; el solar, ya pagado, cuenta dentro de esos fondos propios.',
            ],
            'B17' => [
                'what' => 'La comisión de apertura en euros: el importe del préstamo por su porcentaje.',
                'example' => 'A Nicolás, {B17}.',
            ],
            'B18' => [
                'what' => 'Los intereses que pagas mientras construyes. Como el préstamo se dispone poco a poco, de media debes la mitad: la plantilla calcula el interés sobre medio préstamo durante los meses de obra. Es una aproximación.',
                'example' => 'A Nicolás, {B18} en sus {B8} meses de obra.',
            ],
            'B19' => [
                'what' => 'Los intereses desde el fin de la obra hasta las escrituras. Aquí ya debes el préstamo entero: el interés se calcula sobre todo el importe.',
                'example' => 'A Nicolás, {B19} en esos {B9} meses.',
            ],
            'B20' => [
                'what' => 'El impuesto de la escritura del préstamo, cuando le toca pagarlo al promotor. El tipo sale de la hoja «Parámetros legales»; la nota de la plantilla dice quién lo paga hoy.',
                'example' => 'A Nicolás esta línea le sale a cero.',
            ],
            'B21' => [
                'what' => 'La suma de la tasación y las certificaciones más la notaría y el registro del préstamo.',
                'example' => 'A Nicolás, {B21}.',
            ],
            'B22' => [
                'what' => 'Todo lo que te cuesta el préstamo: la comisión de apertura, los intereses de la obra y los de la espera hasta las escrituras, el AJD si lo hay, y la tasación, la notaría y el registro.',
                'example' => 'A Nicolás, {B22}: algo menos de los 165.407,45 € que había puesto en la Plantilla 2.',
            ],
            'B23' => [
                'what' => 'El coste financiero como porcentaje del coste total: cuánto encarece la promoción financiarla. Compáralo con lo que estimaste en la Plantilla 2.',
                'example' => 'A Nicolás, alrededor del {B23} del coste.',
            ],
            'B24' => [
                'what' => 'El IVA de esas facturas. No es un coste: tu sociedad lo paga y lo recupera después en sus declaraciones de IVA.',
                'example' => 'Nicolás lo paga con las facturas de la tasación, la notaría y el registro, y después lo recupera.',
            ],
        ],

        // Plantilla 4 · Control de costes de obra (Module 7).
        '4' => [
            'A4' => [
                'what' => 'Las partes en que se divide el presupuesto de la obra: movimiento de tierras, cimentación, estructura… Llevar el coste por capítulos te dice dónde se desvía. Los doce que trae la plantilla son un ejemplo: cámbialos por los de tu contrato.',
                'example' => 'Nicolás usa los capítulos del presupuesto de su contrato llave en mano.',
            ],
            'B4' => [
                'what' => 'Lo que has firmado con la constructora para cada capítulo. Es la referencia: todo lo demás se compara con esta columna.',
                'example' => 'El presupuesto de Nicolás suma {B17}.',
            ],
            'C4' => [
                'what' => 'Lo que ya se ha hecho y certificado de cada capítulo desde que empezó la obra. Cada mes el director de ejecución mide la obra hecha y la certifica; «a origen» significa que sumas todas las certificaciones, no solo la del mes.',
                'example' => 'A mitad de obra, Nicolás lleva certificados a origen {C17}.',
            ],
            'D4' => [
                'what' => 'Lo que crees hoy que acabará costando cada capítulo cuando termine la obra: el presupuesto más los modificados y los sobrecostes que ya conoces. Actualiza esta previsión cada mes.',
                'example' => 'La previsión de coste final de Nicolás sale en {D17}.',
            ],
            'E4' => [
                'what' => 'Lo que falta por certificar de cada capítulo: la previsión final menos lo certificado a origen. Es la obra que todavía tienes que pagar.',
                'example' => 'Para Nicolás: los {D17} de su previsión final menos los {C17} ya certificados.',
            ],
            'F4' => [
                'what' => 'Cuánto se va cada capítulo de lo contratado: la previsión final menos el presupuesto. En positivo, cuesta más de lo firmado.',
                'example' => 'A Nicolás la obra le sale {F17} más que lo contratado; lo que más pesa, los acabados: {F12} más.',
            ],
            'G4' => [
                'what' => 'La misma desviación como porcentaje del presupuesto del capítulo: te dice si es grande o pequeña para lo que pesa ese capítulo.',
                'example' => 'En toda la obra, a Nicolás le sale un {G17}.',
            ],
            'B17' => [
                'what' => 'La suma de los capítulos en cada columna: el presupuesto de toda la obra, lo certificado hasta hoy, la previsión final, lo pendiente y la desviación total.',
                'example' => 'Nicolás: presupuesto, {B17}; certificado a origen, {C17}; previsión final, {D17}.',
            ],
            'B19' => [
                'what' => 'La parte de cada certificación que no pagas todavía a la constructora: la guardas como garantía de que corregirá los defectos, y se la devuelves cuando pasa el plazo que fija el contrato.',
                'example' => 'El contrato de Nicolás retiene el {B19}, que no devolverá hasta un año después de la recepción.',
            ],
            'B20' => [
                'what' => 'Lo que llevas retenido a la constructora: lo certificado a origen por el porcentaje de retención.',
                'example' => 'Nicolás lleva retenidos {B20}.',
            ],
            'B21' => [
                'what' => 'El IVA de las certificaciones de obra. Lo pagas a la constructora con cada certificación y tu sociedad lo recupera después: no es coste de la obra.',
                'example' => 'Nicolás lo paga con cada certificación: va dentro de los {B24} que tiene que pagar hasta hoy.',
            ],
            'B22' => [
                'what' => 'Cuánta obra llevas hecha: lo certificado a origen entre la previsión final.',
                'example' => 'Nicolás lleva el {B22} de la obra ejecutada.',
            ],
            'B23' => [
                'what' => 'La desviación de toda la obra en porcentaje: cuánto se va la previsión final del presupuesto contratado. Si no cabe en tu reserva de imprevistos, hay que actuar.',
                'example' => 'A Nicolás le sale un {G17}: cabe en su reserva de imprevistos, pero no lo deja correr.',
            ],
            'B24' => [
                'what' => 'Lo que tienes que pagar a la constructora por lo certificado hasta hoy: lo certificado más su IVA, menos lo que retienes como garantía.',
                'example' => 'A Nicolás, {B24}.',
            ],
        ],

        // Plantilla 5 · Plan de ventas y cobros (Module 8).
        '5' => [
            'B4' => [
                'what' => 'Cuántas viviendas vendes en la promoción.',
                'example' => 'Nicolás vende {B4} viviendas.',
            ],
            'B5' => [
                'what' => 'Lo que vale de media cada vivienda, sin IVA. Lo traes de tu estudio de viabilidad (Plantilla 2).',
                'example' => 'Las de Nicolás salen a {B5} € de media, sin IVA.',
            ],
            'B6' => [
                'what' => 'El primer dinero que te entrega el comprador, para que le guardes la vivienda hasta firmar el contrato privado. Después se descuenta de lo que paga en el contrato.',
                'example' => 'Nicolás pide {B6} € de reserva.',
            ],
            'B7' => [
                'what' => 'La parte del precio que el comprador paga al firmar el contrato privado de compraventa, cuando la vivienda todavía está en obra.',
                'example' => 'Nicolás cobra el {B7} del precio en el contrato privado.',
            ],
            'B8' => [
                'what' => 'La parte del precio que el comprador paga en cuotas mensuales mientras dura la obra.',
                'example' => 'Nicolás aplaza otro {B8} durante la obra.',
            ],
            'B9' => [
                'what' => 'En cuántas cuotas mensuales se reparte la parte aplazada.',
                'example' => 'Nicolás lo reparte en {B9} cuotas.',
            ],
            'B10' => [
                'what' => 'Tu ritmo de ventas: cuántas viviendas esperas vender cada mes. Depende de lo que absorbe el mercado de tu zona.',
                'example' => 'Nicolás cuenta con un ritmo de {B10} viviendas al mes.',
            ],
            'B13' => [
                'what' => 'Lo que paga de verdad el comprador por una vivienda: el precio medio más el IVA de la vivienda nueva.',
                'example' => 'Las de Nicolás, {B13} con IVA.',
            ],
            'B14' => [
                'what' => 'La reserva que has puesto arriba: lo primero que cobras de cada vivienda.',
                'example' => 'Nicolás cobra {B6} € de reserva.',
            ],
            'B15' => [
                'what' => 'Lo que paga el comprador al firmar el contrato privado: su porcentaje del precio, con IVA, menos la reserva que ya entregó.',
                'example' => 'A Nicolás, {B15} con IVA, descontada la reserva.',
            ],
            'B16' => [
                'what' => 'Lo que paga el comprador cada mes mientras se construye: la parte aplazada, con IVA, repartida en los meses que has puesto.',
                'example' => 'A Nicolás le salen {B9} cuotas de {B16}.',
            ],
            'B17' => [
                'what' => 'Lo que queda por pagar el día de la escritura, cuando entregas la vivienda: el precio con IVA menos todo lo cobrado antes.',
                'example' => 'A Nicolás, {B17}: el 80 % restante.',
            ],
            'B18' => [
                'what' => 'Todo lo que el comprador te adelanta antes de recibir la vivienda: la reserva, el contrato y las cuotas. Son las cantidades a cuenta, y tienes que garantizarlas con un aval o un seguro.',
                'example' => 'Nicolás cobra {B18} por vivienda antes de la entrega.',
            ],
            'B21' => [
                'what' => 'Lo que ingresas por todas las viviendas, sin IVA: el número de viviendas por el precio medio.',
                'example' => 'Para Nicolás: {B4} viviendas a {B5} € de media.',
            ],
            'B22' => [
                'what' => 'El IVA que cobras a los compradores con cada pago. No es tuyo: lo declaras y lo ingresas en Hacienda, después de restarle el IVA que tú has pagado.',
                'example' => 'El de toda la promoción de Nicolás: {B22}.',
            ],
            'B23' => [
                'what' => 'Lo que pagan en total los compradores: las ventas más su IVA.',
                'example' => 'Para Nicolás: {B4} viviendas a {B13} cada una, con IVA.',
            ],
            'B24' => [
                'what' => 'Lo que habrás cobrado de todos los compradores antes de entregar: es el importe que tu aval o tu seguro tiene que cubrir.',
                'example' => 'Nicolás tiene que garantizar {B24} de cantidades a cuenta; lo hace con los avales de su banco.',
            ],
            'B25' => [
                'what' => 'Cuánto tardas en venderlo todo a tu ritmo: el número de viviendas entre las que vendes al mes.',
                'example' => 'A Nicolás le salen {B25} meses para venderlo todo.',
            ],
            'B26' => [
                'what' => 'Qué parte del precio total cobras antes de entregar: las cantidades a cuenta entre las ventas con IVA.',
                'example' => 'A Nicolás le queda el 80 % para la escritura: lo demás lo cobra antes.',
            ],
        ],
    ],

    // The professional template (PLANTILLA_LIBRE_corregida): Financials, the extra.
    'professional' => [
        // What the package's 24-home example does with a cell.
        'example' => [
            'set' => 'El ejemplo pone aquí {valor}.',
            'default' => 'El ejemplo no la toca: se queda con el valor de la plantilla, {valor}.',
            'formula' => 'El ejemplo la deja vacía: la calcula la plantilla con su fórmula.',
            'empty' => 'El ejemplo no la usa: la deja vacía.',
        ],

        'inputs' => [
            // General.
            'name' => 'El nombre de tu promoción. Sale en los encabezados de las hojas y no cambia ningún cálculo.',
            'kind' => 'Una descripción del tipo de promoción. Sale en los encabezados de las hojas y no cambia ningún cálculo.',

            // Superficies por elemento: the element of the row, then what its column asks.
            'el_home' => 'Las viviendas de la promoción.',
            'el_linked_garage' => 'Las plazas de garaje que van unidas a una vivienda y se entregan con ella.',
            'el_free_garage' => 'Las plazas de garaje que no van unidas a ninguna vivienda.',
            'el_storage' => 'Los trasteros que van unidos a una vivienda.',
            'el_terrace' => 'Las terrazas de las viviendas.',
            'el_unlinked' => 'Otros elementos que no van unidos a ninguna vivienda, como un almacén.',
            'el_premises' => 'Los locales de la promoción, si los tiene.',
            'el_other' => 'Lo que se construya para otros usos, si lo hay.',
            'el_units' => 'En esta casilla va cuántas unidades hay en toda la promoción.',
            'el_area' => 'En esta casilla van los metros cuadrados construidos de una unidad, de media. Construidos quiere decir contando los muros: son más que los útiles, los que se pisan.',
            'el_cost' => 'En esta casilla va lo que cuesta construir cada metro cuadrado, sin IVA. Es coste de obra, no precio de venta: los metros construidos por este coste dan el importe de construcción.',
            'homes_models' => 'Tiene que ser igual a la suma de las viviendas de «Modelos de vivienda».',
            'homes_area' => 'Con esta media y el número de viviendas la plantilla obtiene la superficie construida de todas las viviendas, y la reparte entre los modelos según sus metros útiles.',
            'linked_check' => 'Cuidado: la plantilla no calcula con esta casilla. Los metros de garaje, trastero y terraza los toma de «Elementos vinculados por modelo». Aquí sirven de comprobación: las unidades por su superficie tienen que dar lo mismo que la suma de los modelos.',

            // Modelos de vivienda.
            'model_count' => 'Cuántas viviendas hay de este modelo. Un modelo es un tipo de vivienda: las que tienen la misma superficie. La suma de todos los modelos tiene que ser igual al número de viviendas de «Superficies por elemento».',
            'model_area' => 'Los metros cuadrados útiles de una vivienda de este modelo: los que se pisan, sin contar los muros. Los construidos no los escribes: la plantilla los calcula repartiendo entre los modelos la superficie construida de todas las viviendas.',

            // Elementos vinculados por modelo.
            'linked_garage' => 'Los metros cuadrados construidos de garaje que lleva cada vivienda de este modelo.',
            'linked_storage' => 'Los metros cuadrados construidos de trastero que lleva cada vivienda de este modelo.',
            'linked_terrace' => 'Los metros cuadrados construidos de terraza que lleva cada vivienda de este modelo.',
            'linked_use' => 'Con estos metros, y con el coste por metro cuadrado de «Superficies por elemento», la plantilla calcula lo que cuesta construirlos. Cuentan también para el tramo de honorarios de los proyectos, que va por superficie.',

            // Suelo.
            'month_zero' => 'El mes en que arranca la promoción. El cash-flow, la hoja de cobros y pagos mes a mes, empieza el mes siguiente y dura 48 meses: si un pago cae fuera, la plantilla lo avisa junto a esta casilla después de calcular.',
            'land_vat' => 'Depende de quién te vende el suelo. Si vende una empresa o un profesional, la compra lleva IVA y, además, el AJD de tu comunidad: elige SI. Si vende un particular, no hay IVA y pagas el ITP: elige NO. Los tipos están en la hoja «Parámetros legales».',
            'community' => 'La comunidad autónoma donde está el solar. Cada comunidad fija su ITP y su AJD, los impuestos de la compra, así que de ella depende cuánto pagas. Los tipos están en la hoja «Parámetros legales».',
            'land_interest' => 'Si pagas parte del suelo más adelante, el vendedor puede cobrarte un interés por esperar. Aquí va ese interés, al año. La plantilla lo cuenta por días, desde el primer pago hasta la fecha de cada pago aplazado; si pagas todo de una vez, no tiene efecto.',
            'land_price' => 'Lo que acuerdas pagar al vendedor por el suelo, sin impuestos ni gastos. Sobre este precio la plantilla calcula la notaría, el registro, el impuesto de la compra y el API.',
            'land_agent' => 'La comisión del API, el agente inmobiliario, y otros gastos de la compra. Se escribe como porcentaje del precio del suelo, no como importe.',

            // Forma de pago del suelo.
            'land_first_date' => 'La fecha del primer pago del suelo, que la plantilla llama «Opción de compra». La toma también como fecha de la escritura: ese día cuenta la notaría, el registro y el impuesto de la compra. En esta calculadora el primer pago es siempre el precio total del suelo.',
            'land_guaranteed' => 'Si este pago se documenta con efectos avalados: letras que un banco avala, es decir, de las que responde si tú no pagas. Con SI, la plantilla añade al coste del suelo lo que cuestan ese aval y los timbres de las letras; con NO, nada.',
            'land_next_date' => 'La fecha de este pago aplazado del suelo. Si no hay más pagos que el primero, déjala vacía.',
            'land_next_amount' => 'El importe de este pago aplazado. Cuidado: en esta calculadora el primer pago es siempre el precio total del suelo, así que lo que escribas aquí se suma a ese precio. Si no hay más pagos que el primero, déjala vacía.',
            'guarantee_date' => 'La fecha en que se firma el aval de los pagos avalados. Desde ese día la plantilla cuenta lo que cuesta el aval hasta el vencimiento de cada pago, y ese día anota el pago de avales y timbres. Si ningún pago va avalado, no tiene efecto.',

            // Construcción.
            'works_start' => 'La fecha en que empieza la obra. Desde ella la plantilla reparte las certificaciones mes a mes: cada mes la constructora certifica la obra hecha y te la cobra.',
            'works_pay_days' => 'A cuántos días pagas cada certificación de obra a la constructora. La plantilla retrasa esos días el pago en el cash-flow.',
            'works_interest' => 'El interés anual que te cobra la constructora por esperar esos días a cobrar. La plantilla lo calcula sobre cada certificación y lo suma al coste de la obra. Si no te cobra nada, pon cero.',
            'works_retention' => 'La parte de cada certificación que no pagas en el momento: la retienes como garantía de que la obra queda bien hecha. La plantilla la paga al terminar la obra. No cambia el importe de la obra, solo cuándo se paga.',
            'works_guarantee' => 'Un aval sobre la obra, como porcentaje de su importe. La plantilla solo calcula cuánto es y lo enseña en la hoja «Estudio Económico»: no añade ningún coste.',
            'works_months' => 'Cuántos meses dura la obra, de 1 a 24. Con este número la plantilla elige la curva de obra: qué parte del total se certifica cada mes.',
            'works_quality' => 'Lo que cuesta el control de calidad de la obra, el laboratorio que ensaya los materiales, como porcentaje del importe de construcción. La plantilla lo suma al capítulo «Proyectos».',

            // Urbanización.
            'urb_amount' => 'Lo que cuestan las obras de urbanización, si el suelo las necesita: dotarlo de servicios como el acceso rodado, el agua, el saneamiento y la electricidad. Si el solar ya los tiene, pon cero.',
            'urb_start' => 'La fecha en que empiezan las obras de urbanización. Desde ella la plantilla reparte sus certificaciones mes a mes.',
            'urb_pay_days' => 'A cuántos días pagas cada certificación de la urbanización. La plantilla retrasa esos días el pago en el cash-flow.',
            'urb_interest' => 'El interés anual que te cobran por esperar esos días a cobrar la urbanización. La plantilla lo suma al coste de la urbanización. Si no te cobran nada, pon cero.',
            'urb_retention' => 'La parte de cada certificación de la urbanización que retienes como garantía y pagas al terminarla. No cambia su importe, solo cuándo se paga.',
            'urb_guarantee' => 'Un aval sobre la urbanización, como porcentaje de su importe. La plantilla solo calcula cuánto es: no añade ningún coste.',
            'urb_months' => 'Cuántos meses duran las obras de urbanización, de 1 a 24. Con este número la plantilla elige su curva de certificaciones.',
            'urb_quality' => 'La certificación del control de calidad de la urbanización, como porcentaje de su importe. La plantilla la suma al coste de la urbanización.',
            'urb_safety' => 'La certificación de seguridad de la urbanización, como porcentaje de su importe. La plantilla la suma al coste de la urbanización.',

            // Proyectos.
            'typology' => 'Si construyes un bloque de pisos o chalets. Con la tipología cambian las tarifas del OCT y del seguro decenal. El OCT es el organismo de control técnico que revisa el proyecto y la obra: lo exige la aseguradora del decenal. El seguro decenal es el seguro obligatorio que cubre durante diez años los daños estructurales del edificio.',

            // Licencias y tributos.
            'lic_cedula' => 'La tasa del ayuntamiento por la cédula urbanística, el documento que dice qué se puede construir en el solar, o por la alineación oficial, la línea que separa el solar de la calle.',
            'lic_calas' => 'Lo que cobra el ayuntamiento por las calas, las zanjas que se abren en la calle para conectar los servicios, y por el vallado de la obra.',
            'lic_request' => 'La tasa que pagas al ayuntamiento al pedir la licencia de obras.',
            'lic_icio' => 'El Impuesto sobre Construcciones, Instalaciones y Obras: lo cobra el ayuntamiento por hacer la obra.',
            'lic_occupation' => 'La tasa de la licencia de primera ocupación, la que acredita que la obra terminada cumple la normativa y es apta para ser habitada.',
            'lic_iae' => 'El IAE, el Impuesto sobre Actividades Económicas, y otros tributos que quieras prever.',
            'lic_base' => 'Se escribe como porcentaje del importe de construcción.',
            'lic_town' => 'Lo fija cada ayuntamiento en su ordenanza fiscal: mira la del tuyo.',

            // Acometidas.
            'conn_water' => 'La acometida de agua: conectar el edificio a la red de la empresa de aguas.',
            'conn_power' => 'La acometida de electricidad: conectar el edificio a la red de la distribuidora eléctrica.',
            'conn_gas' => 'La acometida de gas: conectar el edificio a la red de gas.',
            'conn_phone' => 'La acometida de teléfono: conectar el edificio a la red de telecomunicaciones.',
            'conn_waste' => 'El gasto de basuras, que la plantilla cuenta con las acometidas.',
            'conn_net' => 'Va en euros y sin IVA, para toda la promoción.',
            'default_2002' => 'Si la dejas vacía, la plantilla pone un importe por vivienda con precios de 2002: pide presupuesto actual y escríbelo encima.',

            // Varios.
            'board' => 'Lo que cobra al mes cada miembro del consejo rector, el órgano que dirige la cooperativa. La plantilla lo multiplica por 5 consejeros y 24 meses. Si la dejas vacía, pone un importe con precios de 2002; si promueves tú y no hay cooperativa, pon cero.',

            // Préstamo hipotecario.
            'loan_share' => 'Qué parte del coste total de la promoción pides prestada al banco. De este porcentaje sale el importe del préstamo hipotecario.',
            'loan_rate' => 'El interés anual del préstamo. La plantilla calcula los intereses por días sobre lo que llevas dispuesto y los paga cada trimestre.',
            'loan_retention' => 'La parte del préstamo que el banco retiene hasta el final de la obra, como porcentaje del préstamo.',
            'loan_first' => 'El primer dinero que sacas del préstamo, en euros. Si la dejas vacía, la plantilla lo calcula como una parte del precio del suelo. El resto del préstamo se dispone con las certificaciones de obra.',
            'loan_first_date' => 'La fecha en que pides al banco esa primera disposición del préstamo.',
            'loan_works_date' => 'La fecha desde la que el banco te entrega el resto del préstamo, mes a mes, al ritmo de las certificaciones de obra.',
            'loan_retention_date' => 'La fecha en que el banco entrega la parte del préstamo que tenía retenida. Hasta ese día la plantilla cuenta los intereses del préstamo como coste de la promoción.',
            'loan_fee' => 'Lo que cobra el banco por abrir el préstamo, como porcentaje de su importe. Se paga una sola vez.',

            // Gestión.
            'mgmt_share' => 'Lo que cobra la gestora, la empresa que lleva la promoción por cuenta de la cooperativa. Es un porcentaje que la plantilla aplica al coste de todo lo demás: suelo, urbanización, proyectos, obra, varios y gastos financieros.',
            'mgmt_months' => 'En cuántos meses se reparte el pago de la gestión.',
            'mgmt_start' => 'La fecha en que empieza a pagarse la gestión.',

            // Ritmo de captación de socios.
            'members' => 'Cuántos socios entran en la cooperativa ese mes: son quienes se quedan con las viviendas. De este ritmo sale cuándo entra su dinero, las entradas y las mensualidades, y cuándo se paga la captación.',

            // Entradas y mensualidades.
            'entry_percent' => 'La entrada que paga cada socio al apuntarse, como porcentaje de su aportación: lo que le cuesta su vivienda sin contar la hipoteca.',
            'entry_fixed' => 'La entrada que paga cada socio al apuntarse, como importe fijo en euros.',
            'entry_one' => 'Rellena la entrada en porcentaje o en cuantía fija, nunca las dos: con las dos rellenas, la plantilla no cuenta ninguna entrada.',
            'instalments' => 'En cuántas mensualidades paga cada socio el resto de su aportación, lo que queda después de la entrada. La hipoteca llega al final, con la escritura.',

            // Reparto del coste por elemento.
            'share' => 'En esta casilla va qué parte del coste total de la promoción quieres cargar a este elemento. Con este reparto la plantilla calcula lo que cuesta cada vivienda con sus elementos vinculados. «Locales» no se escribe: se queda con lo que falte hasta el total.',
            'share_auto' => 'Si la dejas vacía, la plantilla pone el porcentaje inicial que ella misma calcula para este elemento.',

            // Proyectos (importes manuales).
            'mp_parcelling' => 'Los honorarios del proyecto de parcelación o de delimitación y del estudio de detalle: documentos urbanísticos que algunos suelos necesitan antes de poder edificar.',
            'mp_compensation' => 'Los honorarios del proyecto de compensación, el que reparte entre los propietarios de un ámbito las cargas y los derechos de urbanizarlo.',
            'mp_board' => 'Otros gastos de la junta de compensación, la agrupación de propietarios que urbaniza un ámbito.',
            'mp_urbanisation' => 'Los honorarios del proyecto de urbanización: el proyecto técnico de las obras de urbanización.',
            'mp_safety' => 'Los honorarios del proyecto de seguridad e higiene de las obras de urbanización.',
            'mp_direction' => 'Los honorarios de la dirección facultativa superior de la urbanización: el técnico que dirige esas obras.',
            'mp_surveyor' => 'Los honorarios del aparejador, el arquitecto técnico, que dirige la ejecución de la urbanización.',
            'manual' => 'Es un importe que escribes a mano, en euros y sin IVA, solo si tu promoción lo necesita: la plantilla no lo calcula. Se suma al capítulo «Proyectos».',

            // Pólizas de crédito.
            'credit' => 'Una póliza de crédito es dinero que el banco te deja a disposición hasta un límite, para cubrir los huecos de caja. La plantilla admite hasta tres; si no la necesitas, déjala vacía.',
            'credit_rate' => 'En esta casilla va el interés anual de la póliza. La plantilla lo cuenta por días sobre lo dispuesto.',
            'credit_start' => 'En esta casilla va la fecha en que sacas el dinero de la póliza.',
            'credit_end' => 'En esta casilla va la fecha en que devuelves lo dispuesto. Tiene que caer el mismo día del mes que la fecha de petición: si no, la plantilla no anota la devolución.',
            'credit_amount' => 'En esta casilla va el dinero que sacas de la póliza en la fecha de petición. En esta calculadora solo se escribe esta primera disposición, y el límite de la póliza es lo dispuesto.',
            'credit_fee' => 'En esta casilla va lo que cobra el banco por abrir la póliza, como porcentaje de su límite.',
        ],

        // The rows of the cost summary. The examples are the professional's real one, as Lesson F.3 reads it.
        'results' => [
            'note' => 'Es el ejemplo real del profesional, 1 vivienda de 200 m², con los impuestos de 2002: tus cifras salen con los vigentes.',
            'land' => [
                'what' => 'Todo lo que cuesta hacerte con el suelo: el precio, la notaría y el registro, el impuesto de la compra, los intereses, avales y timbres de los pagos aplazados, y el API.',
                'example' => '53.100 € = 50.000 € de suelo + 50 € de notaría + 50 € de registro + 500 € de AJD (1 %) + 2.500 € de API y varios (5 %).',
            ],
            'works' => [
                'what' => 'Lo que cuesta la obra: lo que pagas a la constructora, cada mes una certificación y al final la retención, más el OCT y el seguro decenal. Si le pagas con interés de aplazamiento, también ese interés.',
                'example' => '180.935,33 € = 163.400 € de importe + 8.600 € de retención + 3.606,07 € de OCT + 5.329,26 € de seguro decenal.',
            ],
            'urbanisation' => [
                'what' => 'Lo que cuestan las obras de urbanización, si las hay: su importe, certificado mes a mes como la obra, más sus certificaciones de control de calidad y de seguridad.',
                'example' => '0,00 €: en ese ejemplo no hay urbanización.',
            ],
            'projects' => [
                'what' => 'Los honorarios de los técnicos: los estudios del terreno, los proyectos básico y de ejecución, las direcciones de obra, los proyectos de instalaciones, la seguridad, los informes y el control de calidad.',
                'example' => '38.754,09 € = 9.015,18 € de estudios topográfico y geotécnico + 6.536 € de proyecto básico + 4.902 € de ejecución + 4.902 € + 4.902 € de direcciones + 4.597,74 € de informes técnicos + 2.580 € de control de calidad + 193,60 € de proyectos de instalaciones + 193,60 € de dirección del ingeniero de instalaciones + 865,85 € de seguridad e higiene + 66,11 € de manual de mantenimiento.',
            ],
            'licences' => [
                'what' => 'Las tasas y los impuestos municipales de la obra: la cédula, las calas y vallas, la tasa de la licencia, el ICIO, la primera ocupación y otros tributos. La plantilla los calcula como porcentaje del importe de construcción.',
                'example' => '7.740,00 €, el 2,4 % del coste total.',
            ],
            'sundries' => [
                'what' => 'Los demás gastos: los jurídicos (notaría, registro y AJD de la obra nueva y la división horizontal), las acometidas, los suministros, los alquileres, las auditorías y los seguros, entre ellos el de las cantidades a cuenta de los socios. En una cooperativa, también los gastos del consejo rector.',
                'example' => '18.484,05 € = 6.696,75 € de gastos jurídicos + 240,40 € de acometidas + 48,08 € de suministros + 2.524,25 € de local de asambleas + 7.212,15 € de auditorías + 1.762,42 € de seguros.',
            ],
            'management' => [
                'what' => 'Los honorarios de la gestora: la gestión de la promoción y la captación de socios.',
                'example' => '15.358,89 € = 13.853,89 € de gestión de la promoción + 1.505 € de captación de socios.',
            ],
            'loan_costs' => [
                'what' => 'Lo que cuesta el préstamo hipotecario mientras se construye: los gastos de formalizarlo (notaría, registro, comisión de apertura, AJD y tasaciones) y los intereses de carencia, los que pagas durante la obra.',
                'example' => '8.164,29 € = 6.969,71 € de formalización + 1.194,58 € de intereses de carencia.',
            ],
            'credit_costs' => [
                'what' => 'Lo que cuestan las pólizas de crédito, si las usas: sus intereses y sus gastos de formalización. Sin pólizas, cero.',
                'example' => '',
            ],
            'total' => [
                'what' => 'El coste de toda la promoción: la suma de los capítulos de arriba.',
                'example' => '322.536,66 € netos y 354.781,50 € con IVA.',
            ],
            'loan' => [
                'what' => 'El importe del préstamo hipotecario: el porcentaje que has puesto en «Porcentaje del préstamo», aplicado al coste total.',
                'example' => '258.029,33 €, el 80 % del coste total.',
            ],
            'ratio' => [
                'what' => 'El coste total dividido entre lo que cuestan el suelo, la obra y la urbanización sin sus gastos. Dice cuánto cuesta la promoción entera por cada euro de suelo y de obra: lo que pasa de uno son costes indirectos, gestión y financieros.',
                'example' => '322.536,66 ÷ 222.000 = 1,4529: por cada euro de suelo y obra hay 0,45 € de costes indirectos, gestión y financieros.',
            ],
        ],
    ],
];
