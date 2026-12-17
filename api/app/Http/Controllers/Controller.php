<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * The size of a list's page, by one rule on every list of the API: `page`
     * is a whole number from 1 and `per_page` one from 1 to the list's
     * maximum, each left out for page 1 and the list's own size. Anything else
     * is refused, 422 by field: it read as page 1, one row or a 500, and
     * differently from one list to the next. Never more than `$max` rows: a
     * large value used to dump a whole table.
     */
    protected function perPage(Request $request, int $default = 20, int $max = 100): int
    {
        $valid = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', "max:{$max}"],
        ]);

        return (int) ($valid['per_page'] ?? $default);
    }
}
