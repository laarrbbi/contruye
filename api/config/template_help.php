<?php

/*
 * The «?» beside each value of a template (App\Support\Financials\TemplateHelp).
 *
 * Here, which values are explained and where Nicolás's figure for each is
 * told: the cell beside whose name the «?» goes (a row's value cell, or the
 * heading of a column of a table) and the lesson its example comes from. The
 * words are in lang/<locale>/template_help.php, one text per cell and language.
 *
 * TemplateHelpTest holds the three together: every input and every result of
 * every calculator has its explanation, in the six languages, and an example
 * quotes only figures its lesson gives.
 *
 * The professional template (Financials, the extra) has 275 inputs, most of
 * them a row of a block that repeats: an input is explained by one or more
 * texts joined in order (`professional.inputs`: sheet → cell → the lesson that
 * explains its block, then the texts' keys), and its example is the value the
 * package's 24-home example gives it, written by TemplateHelp. `notes` are the
 * professional's own, word for word, from the cells of his feasibility guide.
 * The rows of the cost summary are explained with the professional's real
 * example of Lesson F.3 (`results`).
 */

$all = fn (string $lesson, string ...$cells): array => array_fill_keys($cells, $lesson);

/** The same explanation for a run of rows of a column: C163 … C180. */
$rows = fn (string $column, int $from, int $to, string $lesson, string ...$texts): array => array_fill_keys(
    array_map(fn (int $row) => $column.$row, range($from, $to)),
    [$lesson, ...$texts],
);

/**
 * «Superficies por elemento» (C9:E16): a row per element, and for each its
 * units (C), built m² per unit (D) and construction cost per m² (E). The
 * linked elements (garage, storage, terrace) are calculated from the areas
 * given per model: their units and areas here are only a check.
 */
$elements = function (): array {
    $rows = [
        9 => 'el_home', 10 => 'el_linked_garage', 11 => 'el_free_garage', 12 => 'el_storage',
        13 => 'el_terrace', 14 => 'el_unlinked', 15 => 'el_premises', 16 => 'el_other',
    ];
    $linked = [10, 12, 13];
    $cells = [];
    foreach ($rows as $row => $element) {
        $check = in_array($row, $linked, true) ? ['linked_check'] : [];
        $cells["C{$row}"] = ['F.1', $element, 'el_units', ...($row === 9 ? ['homes_models'] : $check)];
        $cells["D{$row}"] = ['F.1', $element, 'el_area', ...($row === 9 ? ['homes_area'] : $check)];
        $cells["E{$row}"] = ['F.1', $element, 'el_cost'];
    }

    return $cells;
};

/** One credit line of «3ª Pólizas de Crédito»: its column, and the five rows that are inputs. */
$credit = fn (string $column): array => [
    "{$column}7" => ['F.4', 'credit', 'credit_rate'],
    "{$column}8" => ['F.4', 'credit', 'credit_start'],
    "{$column}9" => ['F.4', 'credit', 'credit_end'],
    "{$column}14" => ['F.4', 'credit', 'credit_amount'],
    "{$column}57" => ['F.4', 'credit', 'credit_fee'],
];

return [
    'calculators' => [
        // Plantilla 1 · Compra del solar: Nicolás buys his plot in Lesson 1.4.
        '1' => [
            ...$all('1.4', 'B4', 'B5', 'B6', 'B8', 'B9', 'B10', 'B13', 'B14', 'B15', 'B16', 'B17', 'B18', 'B19', 'B20'),
            'B7' => '1.1',
        ],

        // The professional's «Números gordos del solar»: the ten-minute filter of Lesson 1.1.
        'numeros_gordos_solar' => $all(
            '1.1',
            'C4', 'C5', 'C6', 'C7', 'C8', 'C9', 'C10', 'C11', 'C12', 'C13', 'C14', 'C15', 'C16', 'C17', 'C18',
            'C19', 'C20', 'C21', 'C22', 'C23', 'C24', 'C25', 'C26', 'C27',
        ),

        // Plantilla 2 · Viabilidad rápida y método residual: what he knew (2.1), revenue (2.2), costs and the residual method (2.3), the decision (2.4).
        '2' => [
            ...$all('2.1', 'B4', 'B5'),
            ...$all('2.2', 'B6', 'B7', 'B8', 'B21', 'B39', 'B40'),
            ...$all('2.3', 'B9', 'B10', 'B11', 'B12', 'B13', 'B14', 'B15', 'B16', 'B17', 'B18', 'B22', 'B23', 'B24', 'B25', 'B26', 'B27', 'B28', 'B29', 'B30', 'B31', 'B32', 'B33'),
            ...$all('2.4', 'B34', 'B35', 'B36', 'B37', 'B38'),
        ],

        // Plantilla 3 · Préstamo promotor: the bank's offer, Lesson 5.1.
        '3' => $all('5.1', 'B4', 'B5', 'B6', 'B7', 'B8', 'B9', 'B10', 'B11', 'B12', 'B15', 'B16', 'B17', 'B18', 'B19', 'B20', 'B21', 'B22', 'B23', 'B24'),

        // Plantilla 4 · Control de costes de obra: half-way through the works, Lesson 7.3.
        // A4 to G4 are the headings of the table's columns; B17, its row of totals.
        '4' => $all('7.3', 'A4', 'B4', 'C4', 'D4', 'E4', 'F4', 'G4', 'B17', 'B19', 'B20', 'B21', 'B22', 'B23', 'B24'),

        // Plantilla 5 · Plan de ventas y cobros: the sales (8.3), their pace (8.4), the VAT at the close (12.3).
        '5' => [
            ...$all('8.3', 'B4', 'B5', 'B6', 'B7', 'B8', 'B9', 'B13', 'B14', 'B15', 'B16', 'B17', 'B18', 'B21', 'B23', 'B24', 'B26'),
            ...$all('8.4', 'B10', 'B25'),
            'B22' => '12.3',
        ],
    ],

    // The professional template (PLANTILLA_LIBRE_corregida): Financials, the extra.
    'professional' => [
        // Sheet → input cell → [the lesson that explains its block, the texts that explain it…].
        'inputs' => [
            'Datos de Partida' => [
                // General: two headings.
                'D1' => ['F.1', 'name'],
                'D2' => ['F.1', 'kind'],

                // Superficies por elemento.
                ...$elements(),

                // Modelos de vivienda: up to 24, homes (B) and useful m² (C).
                ...$rows('B', 22, 45, 'F.1', 'model_count'),
                ...$rows('C', 22, 45, 'F.1', 'model_area'),

                // Elementos vinculados por modelo: built m² of garage (C), storage (D) and terrace (E).
                ...$rows('C', 51, 74, 'F.1', 'linked_garage', 'linked_use'),
                ...$rows('D', 51, 74, 'F.1', 'linked_storage', 'linked_use'),
                ...$rows('E', 51, 74, 'F.1', 'linked_terrace', 'linked_use'),

                // Suelo: the calendar and the «Parámetros legales» are Lesson F.8's, the land chapter Lesson F.2's.
                'D79' => ['F.8', 'month_zero'],
                'D80' => ['F.2', 'land_vat'],
                'D93' => ['F.8', 'community'],
                'D81' => ['F.2', 'land_interest'],
                'D82' => ['F.2', 'land_price'],
                'D83' => ['F.2', 'land_agent'],

                // Forma de pago del suelo: the first payment (row 86) and up to four deferred ones.
                'C86' => ['F.2', 'land_first_date'],
                'E86' => ['F.2', 'land_guaranteed'],
                ...$rows('C', 87, 90, 'F.2', 'land_next_date'),
                ...$rows('D', 87, 90, 'F.2', 'land_next_amount'),
                ...$rows('E', 87, 90, 'F.2', 'land_guaranteed'),
                'E92' => ['F.2', 'guarantee_date'],

                // Construcción.
                'D96' => ['F.2', 'works_start'],
                'D97' => ['F.2', 'works_pay_days'],
                'D98' => ['F.2', 'works_interest'],
                'D99' => ['F.2', 'works_retention'],
                'D100' => ['F.2', 'works_guarantee'],
                'D101' => ['F.2', 'works_months'],
                'D102' => ['F.2', 'works_quality'],

                // Urbanización.
                'D108' => ['F.2', 'urb_amount'],
                'D109' => ['F.2', 'urb_start'],
                'D110' => ['F.2', 'urb_pay_days'],
                'D111' => ['F.2', 'urb_interest'],
                'D112' => ['F.2', 'urb_retention'],
                'D113' => ['F.2', 'urb_guarantee'],
                'D114' => ['F.2', 'urb_months'],
                'D115' => ['F.2', 'urb_quality'],
                'D116' => ['F.2', 'urb_safety'],

                // Proyectos: the typology.
                'D121' => ['F.1', 'typology'],

                // Licencias y tributos: percentages of the construction amount.
                'D126' => ['F.2', 'lic_cedula', 'lic_base', 'lic_town'],
                'D127' => ['F.2', 'lic_calas', 'lic_base', 'lic_town'],
                'D128' => ['F.2', 'lic_request', 'lic_base', 'lic_town'],
                'D129' => ['F.2', 'lic_icio', 'lic_base', 'lic_town'],
                'D130' => ['F.2', 'lic_occupation', 'lic_base', 'lic_town'],
                'D131' => ['F.2', 'lic_iae', 'lic_base'],

                // Acometidas: four bring an amount per home at 2002 prices (Lesson F.8), the telephone brings none.
                'D135' => ['F.8', 'conn_water', 'conn_net', 'default_2002'],
                'D136' => ['F.8', 'conn_power', 'conn_net', 'default_2002'],
                'D137' => ['F.8', 'conn_gas', 'conn_net', 'default_2002'],
                'D138' => ['F.8', 'conn_phone', 'conn_net'],
                'D139' => ['F.8', 'conn_waste', 'conn_net', 'default_2002'],

                // Varios: the cooperative's board.
                'D142' => ['F.8', 'board'],

                // Préstamo hipotecario.
                'D146' => ['F.4', 'loan_share'],
                'D147' => ['F.4', 'loan_rate'],
                'D148' => ['F.4', 'loan_retention'],
                'D149' => ['F.4', 'loan_first'],
                'D150' => ['F.4', 'loan_first_date'],
                'D151' => ['F.4', 'loan_works_date'],
                'D152' => ['F.4', 'loan_retention_date'],
                'D153' => ['F.4', 'loan_fee'],

                // Gestión.
                'D157' => ['F.5', 'mgmt_share'],
                'D158' => ['F.5', 'mgmt_months'],
                'D159' => ['F.5', 'mgmt_start'],

                // Ritmo de captación de socios: months 1 to 18 (C) and 19 to 36 (F).
                ...$rows('C', 163, 180, 'F.5', 'members'),
                ...$rows('F', 163, 180, 'F.5', 'members'),

                // Entradas y mensualidades.
                'C184' => ['F.5', 'entry_percent', 'entry_one'],
                'D184' => ['F.5', 'entry_fixed', 'entry_one'],
                'D186' => ['F.5', 'instalments'],

                // Reparto del coste por elemento (datos definitivos): «Locales» (C213) is the rest, and no input.
                'C207' => ['F.5', 'el_home', 'share'],
                'C208' => ['F.5', 'el_linked_garage', 'share'],
                'C209' => ['F.5', 'el_free_garage', 'share', 'share_auto'],
                'C210' => ['F.5', 'el_storage', 'share'],
                'C211' => ['F.5', 'el_terrace', 'share', 'share_auto'],
                'C212' => ['F.5', 'el_unlinked', 'share', 'share_auto'],
                'C214' => ['F.5', 'el_other', 'share'],
            ],

            // Proyectos (importes manuales): written by hand if the promotion has them.
            '3ª Proyectos' => [
                'D11' => ['F.2', 'mp_parcelling', 'manual'],
                'D13' => ['F.2', 'mp_compensation', 'manual'],
                'D15' => ['F.2', 'mp_board', 'manual'],
                'D17' => ['F.2', 'mp_urbanisation', 'manual'],
                'D37' => ['F.2', 'mp_safety', 'manual'],
                'D43' => ['F.2', 'mp_direction', 'manual'],
                'D45' => ['F.2', 'mp_surveyor', 'manual'],
            ],

            // Pólizas de crédito: up to three.
            '3ª Pólizas de Crédito' => [...$credit('C'), ...$credit('K'), ...$credit('S')],
        ],

        // The professional's own notes on a cell of his guide (Guia_Analisis_de_Viabilidad_corregida.xlsx),
        // word for word: those that say how he sets a date or a term. TemplateHelpTest reads them in the workbook.
        'notes' => [
            'Datos de Partida' => [
                'D96' => 'Total 10 meses aprox. desde la escritura de compraventa del suelo: + 3 meses proyecto básico, licencias y tasa de licencia de obra; + 5 meses proyecto de ejecución; + 1 mes notaría y división horizontal; + 1 mes comienzo de obra y acta de replanteo.',
                'D150' => 'Fecha de la escritura del suelo.',
                'D151' => 'Fecha de inicio de la construcción, + 2 meses en libre o 3 en VPO.',
                'D152' => 'Al terminar la construcción.',
                'D158' => 'Desde la escritura del suelo hasta el fin de la construcción.',
                'C163' => 'La captación de socios, hasta terminar la promoción.',
                'D186' => 'Desde el mes 2 hasta el fin de la construcción, más julios y diciembres.',
            ],
        ],

        // The rows of the cost summary, as the calculation names them → [the lesson that reads them, their text].
        'results' => [
            'Terreno' => ['F.3', 'land'],
            'Construcción' => ['F.3', 'works'],
            'Urbanización' => ['F.3', 'urbanisation'],
            'Proyectos' => ['F.3', 'projects'],
            'Licencias' => ['F.3', 'licences'],
            'Varios' => ['F.3', 'sundries'],
            'Gestión' => ['F.3', 'management'],
            'Gastos préstamo hipotecario' => ['F.3', 'loan_costs'],
            'Gastos financiación externa' => ['F.4', 'credit_costs'],
            'TOTAL' => ['F.3', 'total'],
            'Préstamo hipotecario' => ['F.3', 'loan'],
            'Coeficiente de paso' => ['F.3', 'ratio'],
        ],
    ],
];
