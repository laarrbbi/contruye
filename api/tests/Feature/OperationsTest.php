<?php

use App\Mail\InvoiceIssuedMail;
use App\Mail\PaymentConfirmedMail;
use App\Mail\ReceiptRejectedMail;
use App\Mail\WelcomeMail;
use App\Models\Invoice;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/*
 * How the platform runs on its server: the scheduler, the backups, the
 * private files, the switches read from .env, the languages nothing names,
 * the database session.
 */

function scheduledCommand(string $command): Event
{
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event) => Str::endsWith((string) $event->command, " {$command}"));
    expect($event)->not->toBeNull("{$command} is not scheduled");

    return $event;
}

it('runs each scheduled command alone, and a run killed holds the next ones back only as long as one can take', function (string $command, int $minutes) {
    $event = scheduledCommand($command);

    expect($event->withoutOverlapping)->toBeTrue()
        ->and($event->expiresAt)->toBe($minutes);
})->with([
    ['offers:send', 15],
    ['orders:expire-unpaid', 60],
    ['assistant:prune', 60],
]);

it('logs a scheduled command that fails, and only one that fails', function (string $command) {
    $event = scheduledCommand($command);
    Log::spy();

    $event->exitCode = 0;
    $event->callAfterCallbacks(app());
    Log::shouldNotHaveReceived('error');

    $event->exitCode = 1;
    $event->callAfterCallbacks(app());
    Log::shouldHaveReceived('error')->once()->with("Scheduled command failed: {$command}", ['command' => $command]);
})->with(['offers:send', 'orders:expire-unpaid', 'assistant:prune']);

it('serves no private file by a route of its own: only the controllers behind the gate do', function () {
    $storage = collect(Route::getRoutes()->getRoutes())->map->uri()->filter(fn (string $uri) => Str::startsWith($uri, 'storage/'));

    expect($storage->values()->all())->toBe([])
        ->and(Route::has('storage.local'))->toBeFalse();
});

it('refuses to time the endpoints on a database without the curriculum', function () {
    $this->artisan('bench:endpoints')->expectsOutputToContain('Seed the curriculum first.')->assertFailed();
});

/*
 * deploy/backup.sh, run on a copy of the deploy tree with mysqldump and rsync
 * replaced by stand-ins: the dump says whether it finished, rsync writes down
 * what it was asked to copy.
 */
function backupTree(): string
{
    $root = sys_get_temp_dir().'/construye-backup-'.Str::random(10);
    File::ensureDirectoryExists("{$root}/deploy");
    File::copy(base_path('../deploy/backup.sh'), "{$root}/deploy/backup.sh");
    File::ensureDirectoryExists("{$root}/api/storage/app/private/receipts");
    File::put("{$root}/api/storage/app/private/receipts/transfer.pdf", 'a receipt');
    File::put("{$root}/api/.env", "DB_HOST=127.0.0.1\nDB_PORT=3306\nDB_DATABASE=construye\nDB_USERNAME=construye\nDB_PASSWORD=\"not-a-real-one\"\n");
    File::ensureDirectoryExists("{$root}/bin");
    File::put("{$root}/bin/mysqldump", <<<'SH'
        #!/bin/sh
        echo '-- MySQL dump'
        echo 'CREATE TABLE `orders` (`id` int);'
        if [ "$STUB_DUMP" = complete ]; then echo '-- Dump completed on 2026-12-17  2:30:00'; fi
        exit 0
        SH);
    File::put("{$root}/bin/rsync", <<<'SH'
        #!/bin/sh
        echo "$@" > "$STUB_ROOT/rsync.args"
        SH);
    chmod("{$root}/bin/mysqldump", 0755);
    chmod("{$root}/bin/rsync", 0755);

    return $root;
}

function runBackup(string $root, string $dump = 'complete', array $env = [], array $args = []): ProcessResult
{
    return Process::env([
        'PATH' => "{$root}/bin:".getenv('PATH'),
        'BACKUP_DIR' => "{$root}/backups",
        'BACKUP_RSYNC_TARGET' => false,
        'STUB_DUMP' => $dump,
        'STUB_ROOT' => $root,
        ...$env,
    ])->run(['bash', "{$root}/deploy/backup.sh", ...$args]);
}

afterEach(function () {
    if (isset($this->backupRoot)) {
        File::deleteDirectory($this->backupRoot);
    }
});

it('keeps no dump that did not finish, under any name the restore drill could pick', function () {
    $root = $this->backupRoot = backupTree();

    $run = runBackup($root, dump: 'cut-short');

    expect($run->exitCode())->toBe(1)
        ->and($run->errorOutput())->toContain('the database dump is incomplete; nothing was kept')
        ->and(glob("{$root}/backups/*"))->toBe([]);
});

it('writes the backups readable by their owner only, from the directory down, and warns when nothing leaves the server', function () {
    $root = $this->backupRoot = backupTree();

    $run = runBackup($root);

    $dumps = glob("{$root}/backups/db-*.sql.gz");
    $files = glob("{$root}/backups/files-*.tar.gz");
    expect($run->exitCode())->toBe(0)
        ->and($dumps)->toHaveCount(1)
        ->and($files)->toHaveCount(1)
        ->and(gzdecode(file_get_contents($dumps[0])))->toContain('-- Dump completed')
        ->and(fileperms("{$root}/backups") & 0777)->toBe(0700)
        ->and(fileperms($dumps[0]) & 0777)->toBe(0600)
        ->and(fileperms($files[0]) & 0777)->toBe(0600)
        ->and(glob("{$root}/backups/*.part"))->toBe([])
        ->and($run->output())->toContain(' OK ')
        ->and($run->errorOutput())->toContain('WARNING no off-site copy')
        ->and(file_exists("{$root}/rsync.args"))->toBeFalse();
});

it('copies every archive off the server when a target is set, and says so', function () {
    $root = $this->backupRoot = backupTree();

    $run = runBackup($root, env: ['BACKUP_RSYNC_TARGET' => 'backups@offsite.example:/srv/construye']);

    expect($run->exitCode())->toBe(0)
        ->and(trim(file_get_contents("{$root}/rsync.args")))->toBe("-a {$root}/backups/ backups@offsite.example:/srv/construye/")
        ->and($run->output())->toContain('copied off-site')
        ->and($run->errorOutput())->not->toContain('WARNING');
});

it('clears what a run killed outright left half-written, never the file a run going on is writing', function () {
    $root = $this->backupRoot = backupTree();
    File::ensureDirectoryExists("{$root}/backups");
    File::put("{$root}/backups/db-20261201T023000Z.sql.gz.part", 'killed');
    touch("{$root}/backups/db-20261201T023000Z.sql.gz.part", time() - 2 * 86400);
    File::put("{$root}/backups/files-20261217T023000Z.tar.gz.part", 'being written');

    expect(runBackup($root)->exitCode())->toBe(0)
        ->and(file_exists("{$root}/backups/db-20261201T023000Z.sql.gz.part"))->toBeFalse()
        ->and(file_exists("{$root}/backups/files-20261217T023000Z.tar.gz.part"))->toBeTrue();
});

it('takes the copy before a deploy under the release it belongs to, the database only', function () {
    $root = $this->backupRoot = backupTree();

    $run = runBackup($root, args: ['--database', 'a1b2c3d']);

    expect($run->exitCode())->toBe(0)
        ->and(glob("{$root}/backups/predeploy-a1b2c3d-*.sql.gz"))->toHaveCount(1)
        ->and(glob("{$root}/backups/files-*"))->toBe([]);
});

/*
 * A switch in .env is a yes or a no: «off» or «no» is off, as deploy.sh reads
 * it, never on because it is not empty.
 */
function configReadWith(string $file, string $variable, string $value): array
{
    $before = [$_SERVER[$variable] ?? null, $_ENV[$variable] ?? null, getenv($variable)];
    $_SERVER[$variable] = $_ENV[$variable] = $value;
    putenv("{$variable}={$value}");

    try {
        return require config_path($file);
    } finally {
        [$server, $env, $put] = $before;
        if ($server === null) {
            unset($_SERVER[$variable]);
        } else {
            $_SERVER[$variable] = $server;
        }
        if ($env === null) {
            unset($_ENV[$variable]);
        } else {
            $_ENV[$variable] = $env;
        }
        putenv($put === false ? $variable : "{$variable}={$put}");
    }
}

it('reads every switch of .env as a yes or a no', function (string $file, string $key, string $variable) {
    foreach (['true', 'TRUE', '(true)', '1', 'on', 'yes', 'On'] as $yes) {
        expect(data_get(configReadWith($file, $variable, $yes), $key))->toBeTrue("{$variable}={$yes}");
    }
    foreach (['false', '(false)', '0', 'off', 'no', 'Off', ''] as $no) {
        expect(data_get(configReadWith($file, $variable, $no), $key))->toBeFalse("{$variable}={$no}");
    }
})->with([
    'the assistant' => ['assistant.php', 'enabled', 'ASSISTANT_ENABLED'],
    'debug' => ['app.php', 'debug', 'APP_DEBUG'],
    'card payments' => ['services.php', 'stripe.enabled', 'STRIPE_ENABLED'],
    'the fingerprint' => ['protection.php', 'fingerprint', 'CONTENT_FINGERPRINT'],
]);

it('turns the assistant on at the deploy for the same words the app reads as yes', function () {
    $deploy = file_get_contents(base_path('../deploy/deploy.sh'));
    expect(preg_match('/in ([^\n]+?)\) ASSISTANT_ON=1/', $deploy, $match))->toBe(1);
    $words = array_map(fn (string $word) => trim($word, '"'), explode('|', $match[1]));

    expect($words)->toEqualCanonicalizing(['true', '(true)', '1', 'on', 'yes']);
    foreach ($words as $word) {
        expect(configReadWith('assistant.php', 'ASSISTANT_ENABLED', $word)['enabled'])->toBeTrue($word);
    }
});

it('gives a new account, and every mail to one without a language, the default language of the config', function () {
    config(['locales.default' => 'fr']);

    $this->postJson('/api/register', [
        'name' => 'Pablo Ruiz',
        'email' => 'pablo@example.es',
        'phone' => '612 34 56 78',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertCreated();
    expect(User::query()->where('email', 'pablo@example.es')->value('locale'))->toBe('fr');

    $order = paidModulesOrder(User::factory()->create(['locale' => '']));
    $invoice = Invoice::factory()->create(['order_id' => $order->id]);

    expect((new WelcomeMail($order->user))->locale)->toBe('fr')
        ->and((new PaymentConfirmedMail($order))->locale)->toBe('fr')
        ->and((new ReceiptRejectedMail($order, 'Motivo'))->locale)->toBe('fr')
        ->and((new InvoiceIssuedMail($invoice->fresh()))->locale)->toBe('fr');

    Notification::fake();
    $order->user->sendPasswordResetNotification('token');
    Notification::assertSentTo($order->user, ResetPasswordNotification::class, fn ($notification) => $notification->locale === 'fr');
});

it('builds the same schema whatever the config says later: no migration reads it', function () {
    $readers = collect(File::files(database_path('migrations')))
        ->filter(fn ($file) => preg_match('/\bconfig\(/', $file->getContents()))
        ->map->getFilename();

    expect($readers->values()->all())->toBe([]);
});

/*
 * MySQL stores a TIMESTAMP in UTC and reads and writes it in the session's
 * zone. Laravel writes UTC: the session speaks UTC too, so an instant is the
 * same on any server and in a dump restored on another.
 */
it('speaks UTC to the database, whatever the zone of its server', function () {
    expect(DB::selectOne('select @@session.time_zone as zone')->zone)->toBe('+00:00');
})->skip(fn () => DB::getDriverName() !== 'mysql', 'MySQL only');

function speakUtcMigration(): object
{
    return require database_path('migrations/2026_12_17_180000_keep_every_instant_when_the_connection_speaks_utc.php');
}

it('brings every instant written while the connection spoke another zone back to the one the application meant', function () {
    $user = User::factory()->create();
    $order = paidModulesOrder(User::factory()->create());
    // What MySQL held for 2026-12-01 00:30 and 2026-06-30 23:59, written at +01:00.
    DB::table('users')->where('id', $user->id)->update(['created_at' => '2026-11-30 23:30:00', 'updated_at' => '2026-06-30 22:59:00', 'email_verified_at' => null]);
    DB::table('orders')->where('id', $order->id)->update(['created_at' => '2026-11-30 23:30:00']);

    speakUtcMigration()->bringBack('+01:00');

    $row = DB::table('users')->where('id', $user->id)->first();
    expect($row->created_at)->toBe('2026-12-01 00:30:00')
        ->and($row->updated_at)->toBe('2026-06-30 23:59:00')
        ->and($row->email_verified_at)->toBeNull()
        ->and(DB::table('orders')->where('id', $order->id)->value('created_at'))->toBe('2026-12-01 00:30:00');
})->skip(fn () => DB::getDriverName() !== 'mysql', 'MySQL only');

it('changes nothing on a server that already spoke UTC', function () {
    $user = User::factory()->create();
    DB::table('users')->where('id', $user->id)->update(['created_at' => '2026-11-30 23:30:00']);

    speakUtcMigration()->bringBack('+00:00');

    expect(DB::table('users')->where('id', $user->id)->value('created_at'))->toBe('2026-11-30 23:30:00');
})->skip(fn () => DB::getDriverName() !== 'mysql', 'MySQL only');

it('moves every instant or none', function () {
    $order = paidModulesOrder(User::factory()->create());
    DB::table('orders')->where('id', $order->id)->update(['created_at' => '2026-11-30 23:30:00']);
    // The last second a TIMESTAMP holds is 2038-01-19 03:14:07: an hour later is past it.
    DB::table('users')->where('id', $order->user_id)->update(['email_verified_at' => '2038-01-19 03:00:00']);

    expect(fn () => speakUtcMigration()->bringBack('+01:00'))->toThrow(QueryException::class);

    expect(DB::table('orders')->where('id', $order->id)->value('created_at'))->toBe('2026-11-30 23:30:00');
})->skip(fn () => DB::getDriverName() !== 'mysql', 'MySQL only');

it('refuses a zone MySQL cannot convert to, and changes nothing', function () {
    $user = User::factory()->create();
    DB::table('users')->where('id', $user->id)->update(['created_at' => '2026-11-30 23:30:00']);

    expect(fn () => speakUtcMigration()->bringBack('Mars/Olympus'))->toThrow(RuntimeException::class, 'Nothing was changed.');

    expect(DB::table('users')->where('id', $user->id)->value('created_at'))->toBe('2026-11-30 23:30:00');
})->skip(fn () => DB::getDriverName() !== 'mysql', 'MySQL only');
