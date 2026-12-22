<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The database as the migrations leave it, on MySQL and on the preview's
 * SQLite: what may be deleted under a payment record, the keys that are
 * unique, the same schema on both, every migration's way back, and money in
 * whole numbers. SchemaRulesTest holds the values a column takes.
 */

/** The tables of a connection's own database: on MySQL, the server lists every database's. */
function schemaTables(string $connection): array
{
    $own = DB::connection($connection)->getDriverName() === 'sqlite' ? null : DB::connection($connection)->getDatabaseName();

    return collect(Schema::connection($connection)->getTables())
        ->filter(fn (array $table) => $own === null || $table['schema'] === $own)
        ->pluck('name')->sort()->values()->all();
}

/** Every foreign key of a connection, as «table.column» => «foreign table, delete rule». */
function schemaForeignKeys(string $connection): array
{
    $keys = [];
    foreach (schemaTables($connection) as $table) {
        foreach (Schema::connection($connection)->getForeignKeys($table) as $key) {
            $rule = strtolower((string) ($key['on_delete'] ?? 'no action'));
            // SQLite checks a key at the end of the statement, InnoDB at once: both refuse the delete.
            $keys[$table.'.'.implode(',', $key['columns'])] = $key['foreign_table'].', '.($rule === 'no action' ? 'restrict' : $rule);
        }
    }
    ksort($keys);

    return $keys;
}

/** Every unique key of a connection but the primary ones, as «table(columns)», columns sorted. */
function schemaUniqueKeys(string $connection): array
{
    return collect(schemaTables($connection))
        ->flatMap(fn (string $table) => collect(Schema::connection($connection)->getIndexes($table))
            ->filter(fn (array $index) => $index['unique'] && ! $index['primary'])
            ->map(fn (array $index) => $table.'('.collect($index['columns'])->sort()->implode(',').')'))
        ->unique()->sort()->values()->all();
}

/** A SQLite database migrated as the preview's build migrates it. */
function previewDatabase(): string
{
    config(['database.connections.preview' => [
        'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
    ]]);
    expect(Artisan::call('migrate', ['--database' => 'preview', '--force' => true]))->toBe(0);

    return 'preview';
}

it('states the delete rule of every key that holds a payment record', function () {
    expect(collect(schemaForeignKeys(DB::getDefaultConnection()))->only([
        'orders.user_id', 'orders.course_id', 'orders.coupon_id',
        'order_modules.order_id', 'order_modules.module_id',
        'enrollments.user_id', 'enrollments.course_id', 'enrollments.module_id', 'enrollments.order_id',
        'invoices.order_id', 'invoices.created_by',
        'audit_logs.user_id', 'assistant_credit_ledger.user_id',
    ])->sortKeys()->all())->toBe([
        'assistant_credit_ledger.user_id' => 'users, restrict',
        'audit_logs.user_id' => 'users, set null',
        'enrollments.course_id' => 'courses, restrict',
        // Reached by no path: a user is held by their orders, a sold module by its lines.
        'enrollments.module_id' => 'modules, cascade',
        'enrollments.order_id' => 'orders, set null',
        'enrollments.user_id' => 'users, cascade',
        'invoices.created_by' => 'users, set null',
        'invoices.order_id' => 'orders, restrict',
        'order_modules.module_id' => 'modules, restrict',
        'order_modules.order_id' => 'orders, cascade',
        'orders.coupon_id' => 'coupons, set null',
        'orders.course_id' => 'courses, restrict',
        'orders.user_id' => 'users, restrict',
    ]);
});

it('keeps one row per real-world key', function () {
    expect(schemaUniqueKeys(DB::getDefaultConnection()))->toContain(
        'lesson_progress(lesson_id,user_id)',
        'reviews(course_id,user_id)',
        'user_offers(stage,user_id)',
        'offers(stage)',
        'settings(key)',
        'province_guides(province_id)',
        'course_documents(course_id,slug)',
        'companies(source,source_ref)',
        'order_modules(module_id,order_id)',
        'coupons(code)',
        'users(email)',
        'newsletter_subscribers(email)',
        'invoices(number)',
        'invoices(order_id)',
        'invoices(sequence,year)',
    );
});

it('builds the same tables, foreign keys, delete rules and unique keys on the preview\'s SQLite as on MySQL', function () {
    $sqlite = previewDatabase();

    $mysql = DB::getDefaultConnection();
    // Unique keys by name: a key on an expression (MySQL) or a partial one (SQLite) reads with different columns.
    $uniqueNames = fn (string $connection) => collect(schemaTables($connection))
        ->flatMap(fn (string $table) => collect(Schema::connection($connection)->getIndexes($table))
            ->filter(fn (array $index) => $index['unique'] && ! $index['primary'])->pluck('name'))
        ->sort()->values()->all();

    try {
        expect(schemaTables($sqlite))->toBe(schemaTables($mysql))
            ->and(schemaForeignKeys($sqlite))->toBe(schemaForeignKeys($mysql))
            ->and($uniqueNames($sqlite))->toBe($uniqueNames($mysql));

        // The two keys that differ in their writing hold on SQLite as on MySQL.
        DB::setDefaultConnection($sqlite);
        $course = Course::factory()->create();
        Quiz::factory()->finalExam($course)->create();
        $student = User::factory()->create();
        Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => null]);

        expect(fn () => Quiz::factory()->finalExam($course)->create())->toThrow(QueryException::class)
            ->and(fn () => Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => null]))->toThrow(QueryException::class);
    } finally {
        DB::setDefaultConnection($mysql);
        DB::purge($sqlite);
    }
});

it('rolls every migration back, and runs them all again, on the preview\'s SQLite', function () {
    $sqlite = previewDatabase();

    try {
        $ran = DB::connection($sqlite)->table('migrations')->count();

        expect(Artisan::call('migrate:reset', ['--database' => $sqlite, '--force' => true]))->toBe(0)
            // Every down() takes away what its up() made.
            ->and(schemaTables($sqlite))->toBe(['migrations'])
            ->and(Artisan::call('migrate', ['--database' => $sqlite, '--force' => true]))->toBe(0)
            ->and(DB::connection($sqlite)->table('migrations')->count())->toBe($ran);
    } finally {
        DB::purge($sqlite);
    }
});

it('keeps money in whole numbers: euros on orders and prices, cents on invoices, never a floating point', function () {
    $connection = DB::getDefaultConnection();
    $type = fn (string $table, string $column) => collect(Schema::getColumns($table))->firstWhere('name', $column)['type'] ?? null;

    $floating = collect(schemaTables($connection))
        ->flatMap(fn (string $table) => collect(Schema::getColumns($table))
            ->filter(fn (array $column) => in_array($column['type_name'], ['float', 'double', 'real'], true))
            ->map(fn (array $column) => "{$table}.{$column['name']}"))
        ->values()->all();
    expect($floating)->toBe([]);

    foreach (['orders.amount', 'courses.price_eur', 'modules.price_eur', 'order_modules.unit_price', 'offers.price_eur'] as $euros) {
        expect($type(...explode('.', $euros)))->toBe('int unsigned', $euros);
    }
    foreach (['subtotal_net_c', 'discount_net_c', 'total_net_c', 'iva_c', 'total_gross_c'] as $cents) {
        expect($type('invoices', $cents))->toBe('bigint unsigned', "invoices.{$cents}");
    }
    expect($type('invoices', 'iva_rate'))->toBe('decimal(5,2)');
});
