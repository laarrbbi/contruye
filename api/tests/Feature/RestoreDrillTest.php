<?php

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/*
 * deploy/restore-drill.sh, the check that a backup can be restored, run on a
 * copy of the deploy tree with the mysql client replaced by a stand-in that
 * answers the counts it is asked for.
 */

function drillTree(): string
{
    $root = sys_get_temp_dir().'/construye-drill-'.Str::random(10);
    File::ensureDirectoryExists("{$root}/deploy");
    File::copy(base_path('../deploy/restore-drill.sh'), "{$root}/deploy/restore-drill.sh");
    File::ensureDirectoryExists("{$root}/api/storage/app/private/receipts");
    File::put("{$root}/api/.env", "DB_HOST=127.0.0.1\nDB_PORT=3306\nDB_DATABASE=construye\nDB_USERNAME=construye\nDB_PASSWORD=\"not-a-real-one\"\n");
    foreach (['receipts/order-1.pdf' => 'the first receipt', 'receipts/order-2.pdf' => 'the second receipt'] as $file => $bytes) {
        File::put("{$root}/api/storage/app/private/{$file}", $bytes);
        touch("{$root}/api/storage/app/private/{$file}", time() - 3600);
    }
    File::ensureDirectoryExists("{$root}/bin");
    File::put("{$root}/bin/mysql", <<<'SH'
        #!/bin/sh
        query=""
        while [ $# -gt 0 ]; do
          if [ "$1" = "-e" ]; then query="$2"; shift; fi
          shift
        done
        case "$query" in
          "") cat > /dev/null ;;
          *DROP*) ;;
          *restore_drill*migrations*) echo "${STUB_MIGRATIONS:-12}" ;;
          *restore_drill*) echo "${STUB_RESTORED:-5}" ;;
          *COUNT*) echo "${STUB_LIVE:-5}" ;;
        esac
        SH);
    chmod("{$root}/bin/mysql", 0755);
    File::ensureDirectoryExists("{$root}/backups");
    file_put_contents("{$root}/backups/db-20261217T023000Z.sql.gz", gzencode("-- MySQL dump\n-- Dump completed\n"));

    return $root;
}

/** The files archive of that night, as backup.sh writes it: storage's private/ folder. */
function filesArchive(string $root): string
{
    $archive = "{$root}/backups/files-20261217T023000Z.tar.gz";
    Process::run(['tar', '-C', "{$root}/api/storage/app", '-czf', $archive, 'private'])->throw();

    return $archive;
}

function runDrill(string $root, array $env = []): ProcessResult
{
    return Process::env([
        'PATH' => "{$root}/bin:".getenv('PATH'),
        'BACKUP_DIR' => "{$root}/backups",
        ...$env,
    ])->run(['bash', "{$root}/deploy/restore-drill.sh"]);
}

afterEach(function () {
    if (isset($this->drillRoot)) {
        File::deleteDirectory($this->drillRoot);
    }
});

it('passes the restore drill on a whole backup, a file added since being the expected difference', function () {
    $root = $this->drillRoot = drillTree();
    filesArchive($root);
    // A receipt uploaded after the night's archive.
    File::put("{$root}/api/storage/app/private/receipts/order-3.pdf", 'a receipt sent this morning');
    touch("{$root}/api/storage/app/private/receipts/order-3.pdf", time() + 60);

    $run = runDrill($root);

    expect($run->exitCode())->toBe(0)
        ->and($run->output())->toContain('Restore drill passed: db-20261217T023000Z.sql.gz');
});

it('fails the restore drill on a files archive that is cut short, lacks a file or holds other bytes', function (string $broken, string $said) {
    $root = $this->drillRoot = drillTree();
    $archive = filesArchive($root);
    $private = "{$root}/api/storage/app/private/receipts";

    match ($broken) {
        'cut short' => file_put_contents($archive, substr(file_get_contents($archive), 0, intdiv(filesize($archive), 2))),
        // A receipt storage held before the archive was written, which the archive lacks.
        'lacks a file' => touch(tap("{$private}/order-0.pdf", fn ($file) => File::put($file, 'an older receipt')), time() - 7200),
        // The archive's copy is not what is on disk.
        'other bytes' => touch(tap("{$private}/order-1.pdf", fn ($file) => File::put($file, 'not the bytes archived')), time() - 3600),
    };
    touch($archive, time());

    $run = runDrill($root);

    expect($run->exitCode())->toBe(1)
        ->and($run->errorOutput().$run->output())->toContain($said)
        ->and($run->errorOutput())->toContain('Restore drill FAILED');
})->with([
    'cut short' => ['cut short', 'does not open: it is truncated or not a .tar.gz'],
    'lacks a file' => ['lacks a file', 'the archive holds FEWER files than storage did'],
    'other bytes' => ['other bytes', 'does not read back from files-20261217T023000Z.tar.gz as it is on disk'],
]);

it('fails the restore drill when the live database has fewer rows than the backup, the dump has no migrations or no files archive is beside it', function (array $env, bool $archived, string $said) {
    $root = $this->drillRoot = drillTree();
    if ($archived) {
        filesArchive($root);
    }

    $run = runDrill($root, $env);

    expect($run->exitCode())->toBe(1)
        ->and($run->errorOutput().$run->output())->toContain($said);
})->with([
    'rows lost' => [['STUB_RESTORED' => '5', 'STUB_LIVE' => '4'], true, 'live has FEWER rows than the backup'],
    'no migrations' => [['STUB_MIGRATIONS' => '0'], true, 'The restored database has no migrations'],
    'no files archive' => [[], false, 'No files archive next to the dump'],
]);
