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
 */

$all = fn (string $lesson, string ...$cells): array => array_fill_keys($cells, $lesson);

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
];
