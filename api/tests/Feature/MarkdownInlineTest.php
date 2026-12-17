<?php

use App\Support\Markdown;

/*
 * A short field (a legal parameter's basis, a checklist step, a province's
 * planning law) is plain text: rendered as written, its laws and web
 * addresses linked, each of its lines a line, never as Markdown.
 */

it('links a web address whole, wherever it stands, its closing punctuation outside', function () {
    expect(Markdown::inline('Fuente: https://www.boe.es/buscar/act.php?id=BOE-A-1993-25359.'))
        ->toBe('Fuente: <a href="https://www.boe.es/buscar/act.php?id=BOE-A-1993-25359">https://www.boe.es/buscar/act.php?id=BOE-A-1993-25359</a>.')
        ->and(Markdown::inline('(véase www.boe.es).'))
        ->toBe('(véase <a href="http://www.boe.es">www.boe.es</a>).')
        ->and(Markdown::inline('Tabla: https://example.es/tarifas?anio=2027&zona=b, en vigor'))
        ->toBe('Tabla: <a href="https://example.es/tarifas?anio=2027&amp;zona=b">https://example.es/tarifas?anio=2027&amp;zona=b</a>, en vigor')
        // Between quotes, where GitHub's autolinker sees no address at all.
        ->and(Markdown::inline('Consulte «https://www.boe.es/eli/es/l/1999/11/05/38»; o la sede.'))
        ->toBe('Consulte «<a href="https://www.boe.es/eli/es/l/1999/11/05/38">https://www.boe.es/eli/es/l/1999/11/05/38</a>»; o la sede.')
        // A parenthesis the address opened is its own; the sentence's is not.
        ->and(Markdown::inline('Ver https://x.es/Ley_(2015) y [https://x.es/a_(b)].'))
        ->toBe('Ver <a href="https://x.es/Ley_(2015)">https://x.es/Ley_(2015)</a> y [<a href="https://x.es/a_(b)">https://x.es/a_(b)</a>].');
});

it('links nothing that is not an address, nor half of one', function () {
    expect(Markdown::inline('Escriba a info@www.example.es o vea https://. Ni la clave_https://ejemplo.es'))
        ->toBe('Escriba a info@www.example.es o vea https://. Ni la clave_https://ejemplo.es');
});

it('keeps the text as it was written: no Markdown, no entities, no blocks', function () {
    expect(Markdown::inline('**no** es negrita; 1. no abre una lista; _ni_ cursiva'))
        ->toBe('**no** es negrita; 1. no abre una lista; _ni_ cursiva')
        ->and(Markdown::inline('&copy; 2026 & más'))->toBe('&amp;copy; 2026 &amp; más')
        ->and(Markdown::inline('    con sangría'))->toBe('con sangría')
        ->and(Markdown::inline("Título\n===="))->toBe('Título<br />====')
        ->and(Markdown::inline('<b>sin</b> HTML, \* y ~~sin tachar~~'))->toBe('&lt;b&gt;sin&lt;/b&gt; HTML, \* y ~~sin tachar~~')
        ->and(Markdown::inline('ITP | AJD [ ] `código`'))->toBe('ITP | AJD [ ] `código`');
});

it('gives each line of the field as a line, never a broken paragraph', function () {
    expect(Markdown::inline("Primera línea\n\nSegunda línea"))->toBe('Primera línea<br />Segunda línea')
        ->and(Markdown::inline("Una\nDos\n\n\n    Tres"))->toBe('Una<br />Dos<br />Tres');
});
