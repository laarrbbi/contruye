<?php

use App\Support\Health;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;

/**
 * `/up` is the deploy's last check and what an uptime monitor watches: it
 * answers 200 only when the app can serve and work, and never says why not.
 */
beforeEach(function () {
    config(['app.debug' => false]);
    Exceptions::fake();
});

function healthJob(int $availableMinutesAgo, ?int $reservedMinutesAgo = null): void
{
    DB::table('jobs')->insert([
        'queue' => 'default',
        'payload' => '{}',
        'attempts' => 0,
        'reserved_at' => $reservedMinutesAgo === null ? null : now()->subMinutes($reservedMinutesAgo)->getTimestamp(),
        'available_at' => now()->subMinutes($availableMinutesAgo)->getTimestamp(),
        'created_at' => now()->subMinutes(max($availableMinutesAgo, 0))->getTimestamp(),
    ]);
}

it('answers 200 when the database, the cache, the directories and the queue work', function () {
    $this->get('/up')->assertOk()->assertSee('Application up');

    Exceptions::assertNothingReported();
});

it('answers 500 when the database does not answer, and logs why without showing it', function () {
    $default = config('database.default');
    config([
        'database.connections.unreachable' => ['host' => '127.0.0.1', 'port' => 1] + config("database.connections.{$default}"),
        'database.default' => 'unreachable',
    ]);

    try {
        $response = $this->get('/up');
    } finally {
        config(['database.default' => $default]);
    }

    $response->assertStatus(500)->assertSee('Application experiencing problems')->assertDontSee('database');
    Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'Health: the database does not answer.');
});

it('answers 500 when the cache keeps nothing: every request limit would be off', function () {
    config(['cache.stores.forgetful' => ['driver' => 'null'], 'cache.default' => 'forgetful']);

    $this->get('/up')->assertStatus(500);

    Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'Health: the cache does not keep what is put in it.');
});

it('answers 500 when the app cannot write where it keeps the buyers\' receipts', function () {
    $missing = storage_path('app/missing-'.Str::random(8));
    config(['filesystems.disks.local.root' => $missing]);

    $this->get('/up')->assertStatus(500)->assertDontSee($missing);

    Exceptions::assertReported(fn (RuntimeException $e) => str_contains($e->getMessage(), 'cannot write to'));
});

it('answers 500 when the cache does not answer or the compiled pages have nowhere to go', function (array $broken, string $said) {
    config(['cache.stores.broken' => ['driver' => 'database', 'table' => 'no_such_table']] + $broken);

    $this->get('/up')->assertStatus(500)->assertDontSee('no_such_table');
    Exceptions::assertReported(fn (RuntimeException $e) => str_starts_with($e->getMessage(), $said));
})->with([
    'the cache' => [['cache.default' => 'broken'], 'Health: the cache does not answer.'],
    // Under a file, where no one can make a directory: the health page would make a missing one when it compiles itself.
    'the compiled pages' => [['view.compiled' => __FILE__.'/views'], 'Health: the app cannot write to '.__FILE__.'/views.'],
]);

it('answers 500 when no queue worker has taken a job that has been due for ten minutes', function () {
    config(['queue.default' => 'database']);

    // Due a minute ago, waiting on a backoff, being worked on: a worker is running.
    healthJob(availableMinutesAgo: 1);
    healthJob(availableMinutesAgo: -30);
    healthJob(availableMinutesAgo: 25, reservedMinutesAgo: 1);
    $this->get('/up')->assertOk();

    healthJob(availableMinutesAgo: Health::QUEUE_MAX_WAIT_MINUTES + 1);
    $this->get('/up')->assertStatus(500);

    Exceptions::assertReported(fn (RuntimeException $e) => str_contains($e->getMessage(), 'no queue worker is running'));
});

it('leaves the queue alone where jobs run in the request', function () {
    config(['queue.default' => 'sync']);
    healthJob(availableMinutesAgo: 60);

    $this->get('/up')->assertOk();
});
