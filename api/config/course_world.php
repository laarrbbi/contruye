<?php

/*
|--------------------------------------------------------------------------
| The 3D world of the course (Aprendizaje 3D)
|--------------------------------------------------------------------------
|
| An isometric town where the student's promotion is built module after
| module: the plot, the institutions the course sends the promoter to, the
| papers, taxes and people of each step, the module's checklist. The world
| is the course's own example (the professional's «números gordos del
| solar», Module 1): a 344 m² plot, ground floor plus five, 18 homes.
|
| `modules` gives, for each module (by order), what stands on the plot once
| it is done: the pieces of the 3D world (web/src/components/world3d/site.ts
| names them; CourseWorldTest checks every key exists there) and the light.
| The world is cumulative: a module starts where the one before ended, and
| the twelfth ends with the finished building at dusk, its homes lit.
|
| `steps` holds a module's script, step after step, in the lessons' order.
| Every text is the instructor's: `quote` is a line of the lesson copied as
| written, `documents`, `people` and `figures` are names and numbers the
| lesson writes (CourseWorldTest fails if the lesson does not contain them),
| `checklist` points to the module's checklist by order. `place` is where
| the camera flies; `adds`/`removes` change what stands from this step on,
| `show` only during it; `emit` makes papers or taxes rise from the place.
| Taxes are codes of the legal parameters in force (`legal_parameters` and,
| for ITP and AJD, the student's region), never rates written here; a tax's
| `note` is the lesson's own words on it.
|
| What makes a step say more, still in the course's words:
| - `where`: rows of the module's «Dónde ir» table, numbered from 1 as they
|   stand (the institution and, as that module's table has them, what you
|   ask for, what they give you, when or how long), read from the stored
|   module text (App\Support\Course\CourseTables).
| - `offices`: rows of the module's phase in Anexo A, for the student's own
|   province (the same rows, in the same order, in every province).
| - `links`: websites the lesson names, by their name in
|   config/lesson_resources.php.
| - `warning`: the lesson's «Errores típicos» line, as written.
| - `columns`: for a quote that is a row of a table, that table's header.
|
| The works are films: a piece of the building arrives as it is built, part
| after part. `site.facade.2@0.72` in `adds` or `show` stops that film where
| a part of it is done (the fractions are the engine's own: siteWorks.ts and
| siteFitout.ts), and a later plain `site.facade.2` finishes it; a module's
| script leaves no film half-way. `cutaway` shows the step in X-ray (the
| installations through the walls); `plan` opens the second floor from above
| (the homes' interiors).
|
| `terms` gives, by module, the course's words for what the works name
| while they are shown: the stage a film belongs to, what is being done at
| each moment of it and what a part is when it is touched. The keys are the
| engine's (web/src/components/world3d/terms.ts), each with its words in
| some module; the words are that module's own (CourseWorldTest fails if
| its text does not say them). What the course does not name has no key:
| it is drawn and left unnamed.
|
| Served behind the module's gate (CourseWorldController), metered like the
| lesson's text. Everything else — the geometry — is in the web bundle and
| is not course content.
*/

return [

    // Before the course: a plot for sale.
    'start' => ['plot.ground', 'plot.forsale'],

    'modules' => [
        1 => ['end' => ['plot.ground', 'plot.fence']],
        2 => ['end' => ['plot.ground', 'plot.fence', 'site.ghost']],
        3 => ['end' => ['plot.ground', 'plot.fence', 'site.blueprint']],
        4 => ['end' => ['plot.ground', 'plot.fence', 'site.blueprint', 'site.notice', 'site.huts', 'site.setout']],
        5 => ['end' => ['plot.ground', 'plot.fence', 'site.blueprint', 'site.notice', 'site.huts', 'site.setout', 'site.crane']],
        6 => ['end' => ['site.excavation', 'site.foundation', 'site.structure.0', 'site.structure.1', 'site.structure.2', 'site.structure.3', 'site.structure.4', 'site.structure.5', 'site.facade.0', 'site.facade.1', 'site.facade.2', 'site.facade.3', 'site.facade.4', 'site.facade.5', 'site.roof', 'site.mep', 'site.finishes', 'site.street']],
        7 => ['end' => ['site.excavation', 'site.foundation', 'site.structure.0', 'site.structure.1', 'site.structure.2', 'site.structure.3', 'site.structure.4', 'site.structure.5', 'site.facade.0', 'site.facade.1', 'site.facade.2', 'site.facade.3', 'site.facade.4', 'site.facade.5', 'site.roof', 'site.mep', 'site.finishes', 'site.street']],
        8 => ['end' => ['site.excavation', 'site.foundation', 'site.structure.0', 'site.structure.1', 'site.structure.2', 'site.structure.3', 'site.structure.4', 'site.structure.5', 'site.facade.0', 'site.facade.1', 'site.facade.2', 'site.facade.3', 'site.facade.4', 'site.facade.5', 'site.roof', 'site.mep', 'site.finishes', 'site.street', 'place.oficina_ventas', 'site.sold']],
        9 => ['end' => ['site.excavation', 'site.foundation', 'site.structure.0', 'site.structure.1', 'site.structure.2', 'site.structure.3', 'site.structure.4', 'site.structure.5', 'site.facade.0', 'site.facade.1', 'site.facade.2', 'site.facade.3', 'site.facade.4', 'site.facade.5', 'site.roof', 'site.mep', 'site.finishes', 'site.street', 'place.oficina_ventas', 'site.sold']],
        10 => ['end' => ['site.excavation', 'site.foundation', 'site.structure.0', 'site.structure.1', 'site.structure.2', 'site.structure.3', 'site.structure.4', 'site.structure.5', 'site.facade.0', 'site.facade.1', 'site.facade.2', 'site.facade.3', 'site.facade.4', 'site.facade.5', 'site.roof', 'site.mep', 'site.finishes', 'site.street', 'place.oficina_ventas', 'site.sold']],
        11 => ['end' => ['site.excavation', 'site.foundation', 'site.structure.0', 'site.structure.1', 'site.structure.2', 'site.structure.3', 'site.structure.4', 'site.structure.5', 'site.facade.0', 'site.facade.1', 'site.facade.2', 'site.facade.3', 'site.facade.4', 'site.facade.5', 'site.roof', 'site.mep', 'site.finishes', 'site.street'], 'dusk' => 0.6],
        12 => ['end' => ['site.excavation', 'site.foundation', 'site.structure.0', 'site.structure.1', 'site.structure.2', 'site.structure.3', 'site.structure.4', 'site.structure.5', 'site.facade.0', 'site.facade.1', 'site.facade.2', 'site.facade.3', 'site.facade.4', 'site.facade.5', 'site.roof', 'site.mep', 'site.finishes', 'site.street', 'site.keys'], 'dusk' => 1],
    ],

    // Each module's script, by order. Modules 1 and 6 are written; the others
    // follow the plan in docs/aprendizaje-3d.md (their drafts: docs/aprendizaje-3d/).
    'steps' => [
        1 => [
            // ── Lección 1.1 — Define el producto y encuentra el solar ──
            ['lesson' => '1.1', 'place' => 'promotor', 'title' => 'Define qué vas a promover',
                'quote' => '**Antes de buscar, define qué vas a promover.** Es el filtro con el que mirarás cada solar.',
                'documents' => ['ficha de producto'], 'checklist' => [4], 'emit' => ['paper']],
            ['lesson' => '1.1', 'place' => 'site', 'title' => 'Qué buscas: suelo urbano consolidado',
                'quote' => '**Qué buscas:** suelo urbano consolidado, con servicios (acceso rodado, agua, saneamiento, electricidad) y con alineaciones fijadas. Es lo único que permite pedir licencia sin urbanizar antes.',
                'show' => ['plot.services']],
            ['lesson' => '1.1', 'place' => 'promotor', 'title' => 'Los canales para encontrarlo',
                'quote' => 'Red propia: notarios (herencias), abogados, administradores de fincas, agentes de suelo, propietarios de casas viejas en zonas con edificabilidad sin agotar.',
                'people' => ['notarios', 'abogados', 'administradores de fincas', 'agentes de suelo'],
                'where' => [8, 9], 'offices' => [5, 6], 'links' => ['Portal de Subastas del BOE', 'SAREB', 'CASA47']],
            ['lesson' => '1.1', 'place' => 'promotor', 'title' => 'Tu cartera de suelo, en una base de datos',
                'quote' => '**Lleva tu cartera de suelo en una base de datos** desde el primer solar: cada solar con su zona, clasificación, calificación, situación urbanística, superficies, edificabilidad, precio y forma de pago, y quién es su propietario y quién te lo ha traído.',
                'documents' => ['Base de datos de gestión de suelo'], 'checklist' => [1], 'emit' => ['paper']],
            ['lesson' => '1.1', 'place' => 'site', 'title' => 'El filtro de 10 minutos',
                'quote' => 'Edificabilidad × precio de venta de la zona ÷ precio pedido → si el suelo pasa del 30 % de los ingresos, descártalo salvo zona prime.',
                'documents' => ['Números gordos del solar'], 'figures' => ['30 %'], 'checklist' => [2],
                'warning' => '**Errores típicos:** enamorarse de la ubicación sin calcular; comprar suelo "urbanizable" pensando que es edificable; no mirar si el ayuntamiento está modificando el plan.'],

            // ── Lección 1.2 — Análisis urbanístico: qué puedes construir ──
            ['lesson' => '1.2', 'place' => 'ayuntamiento', 'title' => 'Quién manda',
                'quote' => '**Quién manda:** la comunidad autónoma hace la ley de urbanismo y el ayuntamiento aplica su PGOU y sus ordenanzas.',
                'documents' => ['PGOU']],
            ['lesson' => '1.2', 'place' => 'site', 'title' => 'Lo que puedes construir: la edificabilidad',
                'quote' => '**Edificabilidad (m²t/m²s):** m² de techo por m² de suelo. Ejemplo: 1.000 m² × 2 m²t/m²s = 2.000 m² de techo.',
                'figures' => ['1.000 m² × 2 m²t/m²s = 2.000 m² de techo'], 'adds' => ['plot.envelope']],
            ['lesson' => '1.2', 'place' => 'estudio_arquitectura', 'title' => 'El estudio de volumetría',
                'quote' => 'Pide a tu arquitecto un **estudio de volumetría** (1-2 semanas): cuántas viviendas caben de verdad.',
                'documents' => ['estudio de volumetría'], 'people' => ['arquitecto'], 'plazo' => '1-2 semanas', 'checklist' => [8], 'emit' => ['paper']],
            ['lesson' => '1.2', 'place' => 'ayuntamiento', 'title' => 'El informe o cédula urbanística',
                'quote' => 'Pide al ayuntamiento el **informe o cédula urbanística** por escrito. Su valor vinculante depende de la ley autonómica: no lo des por vinculante sin comprobarlo.',
                'documents' => ['Informe o cédula urbanística'], 'checklist' => [7], 'emit' => ['paper'],
                'where' => [4], 'offices' => [3],
                'warning' => '**Errores típicos:** calcular con la superficie catastral en vez de la topográfica; olvidar que los sótanos o áticos computan; no comprobar si hay un plan en tramitación que suspende licencias.'],
            ['lesson' => '1.2', 'place' => 'organismo_sectorial', 'title' => 'El riesgo de inundación',
                'quote' => '**Riesgo de inundación** en el visor del Sistema Nacional de Cartografía de Zonas Inundables (SNCZI, MITECO).',
                'checklist' => [12], 'links' => ['Sistema Nacional de Cartografía de Zonas Inundables (SNCZI, MITECO)']],

            // ── Lección 1.3 — Due diligence: comprar sin sorpresas ──
            ['lesson' => '1.3', 'place' => 'registro_propiedad', 'title' => 'Nota simple y certificación de cargas',
                'quote' => 'Nota simple → titular, cargas (hipotecas, embargos), servidumbres, condiciones resolutorias, afecciones urbanísticas.',
                'documents' => ['Nota simple', 'Certificación de dominio y cargas'], 'checklist' => [5], 'emit' => ['paper', 'paper'],
                'where' => [1, 2], 'offices' => [1], 'links' => ['Registradores de España · nota simple'],
                'warning' => '**Errores típicos:** fiarse solo de la nota simple antigua del vendedor; no pedir el certificado de IBI; comprar con ocupantes sin plan de salida.'],
            ['lesson' => '1.3', 'place' => 'catastro', 'title' => 'Catastro, Registro y realidad',
                'quote' => '**Coincidencia Catastro–Registro–realidad.** Si no coinciden, encarga levantamiento topográfico y regulariza (procedimientos de la Ley 13/2015 de reforma hipotecaria y catastral) antes de comprar o condiciona la compra.',
                'documents' => ['Consulta y certificación catastral'], 'checklist' => [6], 'emit' => ['paper'],
                'where' => [3], 'offices' => [2], 'links' => ['Sede Electrónica del Catastro']],
            ['lesson' => '1.3', 'place' => 'site', 'title' => 'El levantamiento topográfico',
                'quote' => 'Levantamiento **topográfico** (superficie real, cotas, linderos).',
                'checklist' => [6], 'adds' => ['plot.survey']],
            ['lesson' => '1.3', 'place' => 'ayuntamiento', 'title' => 'El IBI y las tasas pendientes',
                'quote' => '**IBI:** la finca responde del IBI impagado (afección real, art. 64 TRLRHL). Pide certificado de deudas.',
                'documents' => ['Certificado de deudas de IBI y tasas'], 'taxes' => [['name' => 'IBI']], 'checklist' => [9], 'emit' => ['tax', 'paper'],
                'where' => [5]],
            ['lesson' => '1.3', 'place' => 'site', 'title' => 'Las servidumbres sectoriales',
                'quote' => 'Servidumbres de cauces, costas, carreteras, ferrocarril y aeropuertos (servidumbres aeronáuticas, AESA).',
                'people' => ['AESA'], 'checklist' => [13], 'show' => ['plot.easement'],
                'offices' => [7], 'links' => ['AESA · servidumbres aeronáuticas']],
            ['lesson' => '1.3', 'place' => 'suministros', 'title' => 'Acometidas y servicios',
                'quote' => '**Acometidas y servicios:** confirma con las compañías (agua, saneamiento, electricidad, telecomunicaciones) que hay capacidad y dónde está el punto de conexión. Si la distribuidora exige un centro de transformación o refuerzo de red, puede suponer decenas de miles de euros y meses de plazo.',
                'people' => ['distribuidora'], 'checklist' => [11], 'show' => ['plot.services']],
            ['lesson' => '1.3', 'place' => 'site', 'title' => 'La geotecnia preliminar',
                'quote' => '**Geotecnia preliminar** si vas a hacer sótanos: el nivel freático cambia la cuenta.',
                'checklist' => [10], 'show' => ['site.geotech']],

            // ── Lección 1.4 — La compra: forma, fiscalidad y sociedad ──
            ['lesson' => '1.4', 'place' => 'notaria', 'title' => 'La opción de compra',
                'quote' => '**Opción de compra:** pagas una prima (3-10 %) por un plazo (6-24 meses). Inscríbela en el Registro para que valga frente a terceros.',
                'documents' => ['Escritura pública'], 'figures' => ['3-10 %', '6-24 meses'], 'emit' => ['paper'],
                'where' => [6], 'offices' => [4]],
            ['lesson' => '1.4', 'place' => 'registro_mercantil', 'title' => 'La SPE: una sociedad por promoción',
                'quote' => 'Una SL por promoción: aísla riesgos, ordena la contabilidad, facilita la entrada de socios y el cierre.',
                'documents' => ['Constitución de la SPE', 'NIF provisional (AEAT, modelo 036)'], 'checklist' => [15], 'emit' => ['stamp'],
                'where' => [7], 'links' => ['Registro Mercantil Central · denominaciones sociales', 'Agencia Tributaria · sede electrónica (modelo 036)', 'CIRCE · crear la sociedad en línea (PAE Electrónico)']],
            ['lesson' => '1.4', 'place' => 'hacienda', 'title' => 'Si vende un empresario: IVA y AJD',
                'quote' => '| Empresario vende **terreno edificable** (solar) | IVA 21 % + AJD de la escritura (Anexo B) | IVA sí, se deduce. AJD no |',
                'columns' => ['Vendedor y tipo de suelo', 'Impuesto', '¿Recuperable?'],
                'taxes' => [['code' => 'iva_general', 'name' => 'IVA'], ['code' => 'ajd', 'name' => 'AJD']], 'checklist' => [3], 'emit' => ['tax', 'tax']],
            ['lesson' => '1.4', 'place' => 'hacienda', 'title' => 'Si vende un particular: ITP',
                'quote' => '| **Particular** vende | ITP de la comunidad (Anexo B). Sin AJD | No |',
                'columns' => ['Vendedor y tipo de suelo', 'Impuesto', '¿Recuperable?'],
                'taxes' => [['code' => 'itp', 'name' => 'ITP']], 'checklist' => [3], 'emit' => ['tax']],
            ['lesson' => '1.4', 'place' => 'notaria', 'title' => 'La firma ante notario',
                'quote' => 'Notaría: por ley la escritura matriz la paga el vendedor y la copia el comprador (art. 1455 CC), salvo pacto. Entre empresarios se pacta.',
                'documents' => ['Escritura pública'], 'taxes' => [['name' => 'Plusvalía municipal (IIVTNU)', 'note' => 'la paga el vendedor']], 'checklist' => [16], 'emit' => ['stamp'],
                'where' => [6], 'offices' => [4],
                'warning' => '**Errores típicos:** comprar a nombre personal y luego aportar a la sociedad (doble tributación); pagar ITP cuando el vendedor podía renunciar a la exención y repercutir IVA deducible.'],
            ['lesson' => '1.4', 'place' => 'site', 'title' => 'Solar escriturado',
                'quote' => '**Resultado:** solar escriturado a nombre de la SPE o con opción de compra firmada.',
                'adds' => ['plot.fence'], 'removes' => ['plot.forsale', 'plot.survey', 'plot.envelope'], 'emit' => ['stamp']],
        ],

        // Módulo 6 — Construcción: the works, from the hoarding to the acta de
        // recepción. The plot starts as Module 5 left it (fenced, the huts, the
        // setting-out, the crane) and ends on the finished building.
        6 => [
            // ── Lección 6.1 — Movimiento de tierras, cimentación y estructura ──
            ['lesson' => '6.1', 'place' => 'site', 'title' => 'Trabajos previos',
                'quote' => '**Trabajos previos:** vallado, casetas, acometidas de obra, replanteo topográfico, protección de medianeras, desvío de servicios, derribo (con retirada de amianto por empresa inscrita en el RERA si lo hay).',
                'documents' => ['punto de conexión', 'suministro de obra', 'Tarjeta Profesional de la Construcción'], 'people' => ['empresa inscrita en el RERA'], 'checklist' => [1],
                'where' => [1, 2, 5], 'offices' => [2, 3],
                'adds' => ['site.supplies', 'site.protection']],
            ['lesson' => '6.1', 'place' => 'site', 'title' => 'Movimiento de tierras y agua freática',
                'quote' => 'Agua freática: bombeo o drenaje. Es la gran fuente de sobrecostes.',
                'adds' => ['site.excavation'], 'removes' => ['plot.ground', 'site.setout'], 'show' => ['site.dewatering']],
            ['lesson' => '6.1', 'place' => 'site', 'title' => 'Tierras: reutilizar o gestor autorizado',
                'quote' => 'Tierras: reutilízalas si están limpias (Orden APM/1007/2017) o llévalas a gestor autorizado. Guarda los certificados.',
                'documents' => ['certificados de gestión'], 'people' => ['gestor autorizado'], 'checklist' => [5], 'emit' => ['paper'],
                'where' => [4], 'offices' => [4],
                'show' => ['site.haul']],
            ['lesson' => '6.1', 'place' => 'site', 'title' => 'Cimentación',
                'quote' => '**Cimentación** (la define el geotécnico y la calcula el estructurista):',
                'people' => ['geotécnico', 'estructurista'],
                'adds' => ['site.foundation']],
            ['lesson' => '6.1', 'place' => 'site', 'title' => 'Estructura',
                'quote' => '**Estructura:** hormigón armado in situ (lo habitual), con forjados reticulares, unidireccionales o losas. Mixta con acero o prefabricados para ganar plazo.',
                'adds' => ['site.structure.0', 'site.structure.1', 'site.structure.2', 'site.structure.3', 'site.structure.4', 'site.structure.5@0.72'], 'removes' => ['site.blueprint']],
            // The last slab waits with its armaduras in place (0.72): it is poured once they are checked.
            ['lesson' => '6.1', 'place' => 'site', 'title' => 'Armaduras y hormigonado',
                'quote' => '**Control:** el director de ejecución controla armaduras y hormigonado.',
                'people' => ['director de ejecución'],
                'adds' => ['site.structure.5'],
                'warning' => '**Errores típicos:** no tener geotecnia suficiente antes de excavar; hormigonar sin la revisión de armaduras; perder los albaranes y certificados del hormigón (los pide el OCT).'],
            ['lesson' => '6.1', 'place' => 'laboratorio_oct', 'title' => 'Control de armaduras, hormigón y acero',
                'quote' => 'Un laboratorio acreditado ensaya el hormigón (probetas, resistencia a 28 días) y el acero según el Código Estructural. El OCT inspecciona para la aseguradora.',
                'documents' => ['albaranes y certificados del hormigón'], 'people' => ['laboratorio acreditado', 'OCT', 'aseguradora'], 'figures' => ['28 días'], 'checklist' => [2], 'emit' => ['paper', 'paper']],

            // ── Lección 6.2 — Fachadas, carpinterías y cubiertas ──
            // The façade stops with its three layers up (0.72) and the joinery closes it; the roof is
            // waterproofed (0.38), flooded for the test (0.52), then insulated and protected.
            ['lesson' => '6.2', 'place' => 'site', 'title' => 'Fachada',
                'quote' => 'Ladrillo + aislamiento + trasdosado.',
                'adds' => ['site.facade.0@0.72', 'site.facade.1@0.72', 'site.facade.2@0.72', 'site.facade.3@0.72', 'site.facade.4@0.72', 'site.facade.5@0.72']],
            ['lesson' => '6.2', 'place' => 'site', 'title' => 'Carpinterías',
                'quote' => '**Carpinterías:** PVC o aluminio con rotura de puente térmico, doble o triple vidrio bajo emisivo. Revisa los valores exigidos para tu zona climática.',
                'adds' => ['site.facade.0', 'site.facade.1', 'site.facade.2', 'site.facade.3', 'site.facade.4', 'site.facade.5']],
            ['lesson' => '6.2', 'place' => 'site', 'title' => 'Cubierta',
                'quote' => '**Cubierta:** plana (impermeabilización + aislamiento + protección) o inclinada.',
                'adds' => ['site.roof@0.38']],
            ['lesson' => '6.2', 'place' => 'site', 'title' => 'Prueba de estanqueidad',
                'quote' => '**Prueba de estanqueidad** antes de acabar: inundación o riego, con acta.',
                'documents' => ['acta de la prueba'], 'people' => ['Laboratorio acreditado'], 'checklist' => [3], 'emit' => ['paper'],
                'adds' => ['site.roof@0.52']],
            ['lesson' => '6.2', 'place' => 'site', 'title' => 'Impermeabilización revisada por el OCT',
                'quote' => '**Impermeabilización de sótanos y cubiertas:** la revisa el OCT. Es la incidencia más frecuente en postventa.',
                'people' => ['OCT'],
                'adds' => ['site.roof']],
            ['lesson' => '6.2', 'place' => 'site', 'title' => 'Puentes térmicos y estanqueidad de fachadas',
                'quote' => '**Pruebas de estanqueidad** de fachadas y carpinterías además de cubiertas y terrazas, y comprobación del aislamiento.',
                'removes' => ['site.crane']],

            // ── Lección 6.3 — Instalaciones ──
            // One network a step, seen through the walls: water and aerotermia (0.45), electricity
            // (0.62), telecommunications (0.76), fire protection (0.86), and the lift ends the film.
            ['lesson' => '6.3', 'place' => 'estudio_arquitectura', 'title' => 'Coordinar las instalaciones',
                'quote' => 'Pesan el 20–30 % del PEM. Coordínalas desde el proyecto (BIM ayuda).',
                'figures' => ['20–30 %']],
            ['lesson' => '6.3', 'place' => 'site', 'title' => 'Agua, saneamiento, ACS y climatización',
                'quote' => 'Hoy lo habitual es **aerotermia** para ACS, calefacción y refrigeración, sin gas.',
                'documents' => ['proyecto o memoria técnica', 'certificado del instalador'], 'people' => ['instalador'], 'figures' => ['60 %', '70 %'], 'emit' => ['paper', 'paper'],
                'adds' => ['site.mep@0.45'], 'cutaway' => true],
            ['lesson' => '6.3', 'place' => 'site', 'title' => 'Electricidad y recarga de vehículo eléctrico',
                'quote' => 'Centralización de contadores, línea general, derivaciones individuales.',
                'documents' => ['Certificado de instalación eléctrica (CIE)'], 'people' => ['instalador autorizado'], 'figures' => ['5.750 W', '9.200 W'], 'emit' => ['paper'],
                'adds' => ['site.mep@0.62'], 'cutaway' => true],
            ['lesson' => '6.3', 'place' => 'site', 'title' => 'Telecomunicaciones (ICT)',
                'quote' => '**Telecomunicaciones (ICT):** RITI y RITS, red de fibra óptica, coaxial y pares hasta cada vivienda.',
                'documents' => ['Certificado de fin de obra de la ICT', 'boletín del instalador'], 'people' => ['instalador'], 'emit' => ['paper', 'paper'],
                'adds' => ['site.mep@0.76'], 'cutaway' => true],
            ['lesson' => '6.3', 'place' => 'site', 'title' => 'Protección contra incendios',
                'quote' => 'Detección de CO y ventilación en garaje, extintores, BIE según superficie.',
                'people' => ['Instalador habilitado'],
                'adds' => ['site.mep@0.86'], 'cutaway' => true],
            ['lesson' => '6.3', 'place' => 'site', 'title' => 'Ascensores y registro en Industria',
                'quote' => '**Ascensores:** marcado CE, empresa conservadora autorizada, registro en Industria.',
                'documents' => ['Registro de las instalaciones'], 'people' => ['empresa conservadora autorizada'], 'checklist' => [4], 'emit' => ['stamp'],
                'where' => [3], 'offices' => [1],
                'adds' => ['site.mep'], 'cutaway' => true],
            ['lesson' => '6.3', 'place' => 'site', 'title' => 'Renovables, extracción de garajes y puesta a tierra',
                'quote' => '**Energías renovables:** fotovoltaica u otros sistemas cuando lo exija el CTE HE5 o lo prevea el proyecto.',
                'show' => ['site.solar']],

            // ── Lección 6.4 — Acabados y urbanización ──
            // The homes' interiors from above (0.74), then the common areas and the garage; the street
            // gets its pavement and trees (0.5) and is finished with the definitive connections.
            ['lesson' => '6.4', 'place' => 'site', 'title' => 'Acabados interiores',
                'quote' => 'Tabiquería (cerámica o placa de yeso laminado), solados (gres porcelánico, parquet), alicatados, pintura, carpintería interior, armarios, cocina (muebles y, según segmento, electrodomésticos).',
                'adds' => ['site.finishes@0.74'], 'plan' => true],
            ['lesson' => '6.4', 'place' => 'site', 'title' => 'Zonas comunes y garaje',
                'quote' => 'Garaje: pavimento, señalización, ventilación, detección de CO, puerta automática.',
                'adds' => ['site.finishes']],
            ['lesson' => '6.4', 'place' => 'site', 'title' => 'Urbanización exterior y entrega al ayuntamiento',
                'quote' => 'Urbanización exterior y entrega al ayuntamiento de lo que sea dominio público, si la licencia lo exige.',
                'people' => ['ayuntamiento'],
                'adds' => ['site.street@0.5'], 'removes' => ['plot.fence', 'site.huts', 'site.notice']],
            ['lesson' => '6.4', 'place' => 'oficina_ventas', 'title' => 'Congela la memoria de calidades',
                'quote' => '**Consejo:** congela la memoria de calidades del contrato con los compradores. Cada cambio comercial a mitad de obra es un modificado.',
                'documents' => ['memoria de calidades', 'contrato con los compradores'], 'people' => ['compradores'],
                'show' => ['place.oficina_ventas']],
            ['lesson' => '6.4', 'place' => 'site', 'title' => 'Zonas comunes y urbanización interior',
                'quote' => 'Cerramientos de parcela, alumbrado exterior, conexiones definitivas y obras de urbanización asociadas.',
                'where' => [1, 2], 'offices' => [2],
                'adds' => ['site.street'], 'removes' => ['site.supplies', 'site.protection']],

            // ── Lección 6.5 — Final de obra y recepción ──
            ['lesson' => '6.5', 'place' => 'site', 'title' => 'Certificado final de obra (CFO)',
                'quote' => '**Certificado final de obra (CFO):** lo firman el director de obra y el director de ejecución; acredita que la obra se ha ejecutado según el proyecto.',
                'documents' => ['Certificado final de obra (CFO)'], 'people' => ['director de obra', 'director de ejecución'], 'emit' => ['paper']],
            ['lesson' => '6.5', 'place' => 'colegio_profesional', 'title' => 'Visado del CFO',
                'quote' => '**Visado obligatorio** (RD 1000/2010).',
                'documents' => ['certificado final de obra visado'], 'checklist' => [6], 'emit' => ['stamp'],
                'where' => [6]],
            ['lesson' => '6.5', 'place' => 'site', 'title' => 'Acta de recepción',
                'quote' => 'Dentro de los 30 días siguientes a la fecha de terminación del CFO. Si no hay acta ni rechazo motivado en ese plazo, la recepción se entiende tácita.',
                'documents' => ['Acta de recepción', 'lista de repasos'], 'people' => ['promotor', 'constructor', 'dirección facultativa'], 'figures' => ['30 días'], 'checklist' => [7], 'emit' => ['paper']],
            ['lesson' => '6.5', 'place' => 'site', 'title' => 'Las garantías empiezan a correr',
                'quote' => '**Las garantías de 1, 3 y 10 años corren desde la recepción sin reservas, o desde que se subsanan las reservas** (art. 17.1 LOE).',
                'figures' => ['1, 3 y 10 años']],
            ['lesson' => '6.5', 'place' => 'promotor', 'title' => 'Documentación de la obra ejecutada',
                'quote' => '**Documentación de la obra ejecutada (art. 7 LOE):** el director de obra se la entrega al promotor (proyecto con modificaciones, relación de agentes, instrucciones de uso y mantenimiento, certificados). Es la base del Libro del Edificio (Módulo 9).',
                'documents' => ['proyecto con modificaciones', 'relación de agentes', 'instrucciones de uso y mantenimiento', 'certificados', 'Libro del Edificio'], 'people' => ['director de obra', 'promotor'], 'emit' => ['paper', 'paper']],
            ['lesson' => '6.5', 'place' => 'promotor', 'title' => 'Documentación final del constructor',
                'quote' => '**Pide al constructor:** planos de lo construido, garantías de equipos, certificados de instaladores, certificados de gestión de residuos, manuales.',
                'documents' => ['planos de lo construido', 'garantías de equipos', 'certificados de instaladores', 'certificados de gestión de residuos', 'manuales'], 'people' => ['constructor'], 'checklist' => [8], 'emit' => ['paper', 'paper']],
        ],
    ],

    // What the works name while they are shown, in the course's own words:
    // by module, the engine's key (terms.ts) and what that module calls it.
    'terms' => [
        6 => [
            // The stages of the works.
            'previos' => 'Trabajos previos',
            'earthworks' => 'Movimiento de tierras',
            'foundation' => 'Cimentación',
            'structure' => 'Estructura',
            'facade' => 'Fachada',
            'roof' => 'Cubierta',
            'installations' => 'Instalaciones',
            'finishes' => 'Acabados',
            'urbanisation' => 'Urbanización exterior',
            // Opening the works.
            'fence' => 'Vallado',
            'huts' => 'Casetas',
            'supplies' => 'Acometidas de obra',
            'setout' => 'Replanteo topográfico',
            'protection' => 'Protección de medianeras',
            // Earthworks.
            'clearing' => 'Desbroce y limpieza del solar',
            'earth' => 'Tierras',
            'pit_bottom' => 'Fondo de excavación',
            'groundwater' => 'Agua freática',
            // Foundations and structure.
            'rebar' => 'Armaduras',
            'footings' => 'Zapatas',
            'tie_beams' => 'Vigas de atado',
            'pour' => 'Hormigonado',
            'slabs' => 'Forjados',
            'probes' => 'Probetas',
            // The envelope.
            'brick' => 'Ladrillo',
            'insulation' => 'Aislamiento',
            'lining' => 'Trasdosado',
            'joinery' => 'Carpinterías',
            'glazing' => 'Vidrio bajo emisivo',
            // The roof.
            'waterproofing' => 'Impermeabilización',
            'flood_test' => 'Prueba de estanqueidad',
            'roof_protection' => 'Protección',
            'terraces' => 'Terrazas',
            // Installations.
            'water' => 'Agua y saneamiento',
            'aerothermal' => 'Aerotermia',
            'electricity' => 'Electricidad',
            'meters' => 'Centralización de contadores',
            'main_line' => 'Línea general',
            'branches' => 'Derivaciones individuales',
            'ict' => 'Telecomunicaciones (ICT)',
            'riti' => 'RITI',
            'rits' => 'RITS',
            'fire' => 'Protección contra incendios',
            'extinguishers' => 'Extintores',
            'lift' => 'Ascensor',
            'photovoltaic' => 'Fotovoltaica',
            // Finishes.
            'partitions' => 'Tabiquería',
            'flooring' => 'Solados',
            'tiling' => 'Alicatados',
            'paint' => 'Pintura',
            'doors' => 'Carpintería interior',
            'wardrobes' => 'Armarios',
            'kitchen' => 'Cocina',
            'common' => 'Zonas comunes',
            'garage' => 'Garaje',
            'portal' => 'Portal',
            'stairs' => 'Escaleras',
            // The street.
            'connections' => 'Conexiones definitivas',
            'enclosure' => 'Cerramientos de parcela',
            'lighting' => 'Alumbrado exterior',
        ],
    ],
];
