<?php

use App\Support\Markdown;

/*
 * The course's texts are Markdown the server renders (App\Support\Markdown):
 * what reaches the page is the text's own markup, never the HTML or the script
 * someone wrote into it. MarkdownInlineTest holds the short fields.
 */

it('drops raw HTML and every link that would run a script, whatever tag carries it', function () {
    $html = Markdown::toHtml(implode("\n\n", [
        '<img src="x" onerror="alert(1)">',
        '<a href="javascript:alert(2)">enlace</a>',
        '[un enlace](javascript:alert(3)) y [otro](data:text/html;base64,PHNjcmlwdD4=)',
        '<div onmouseover="alert(4)">texto</div>',
        '<iframe src="https://example.com"></iframe>',
        '[el BOE](https://www.boe.es/)',
    ]));

    expect($html)->not->toContain('onerror')->not->toContain('onmouseover')->not->toContain('<img')->not->toContain('<iframe')
        ->not->toContain('javascript:')->not->toContain('data:text/html')
        // What is not markup stays: the words, and a safe link.
        ->toContain('un enlace')->toContain('href="https://www.boe.es/"');
});
