<?php

use Illuminate\Support\Facades\Schema;

/*
 * The reads the admin's lists, its dashboard and the ten-minute offers run
 * make on every request, each with the index it reads through. Without one,
 * each read the whole table and sorted it (measured on 13 000 orders and
 * 470 000 lesson progress rows: the completion rate took a second a load).
 */

function indexedColumns(string $table): array
{
    return collect(Schema::getIndexes($table))->pluck('columns')->map(fn (array $columns) => implode(',', $columns))->all();
}

it('reads the order list, the revenue and the receipt queue through an index', function () {
    expect(indexedColumns('orders'))->toContain('created_at')
        ->toContain('status,created_at')
        ->toContain('status,paid_at')
        ->toContain('status,receipt_uploaded_at');
});

it('reads the month\'s enrolments, the offers\' students and the reviews to moderate through an index', function () {
    expect(indexedColumns('enrollments'))->toContain('created_at')
        ->and(indexedColumns('lesson_progress'))->toContain('completed_at,user_id')
        ->and(indexedColumns('quiz_attempts'))->toContain('passed,submitted_at')
        ->and(indexedColumns('reviews'))->toContain('status,created_at');
});

it('answers the completion rate from one index, which also serves the foreign key', function () {
    $indexes = indexedColumns('lesson_progress');

    expect($indexes)->toContain('lesson_id,completed_at,user_id')
        // The foreign key's own index on lesson_id alone only cost writes.
        ->and($indexes)->not->toContain('lesson_id');
});
