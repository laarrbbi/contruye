<?php

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/*
 * deploy/deploy.sh and the order of its steps, run on a git checkout made for
 * the test, its origin a local repository, with php, composer, npm, curl and
 * the backup replaced by stand-ins that write down what they were asked to
 * do, and where.
 */

function gitIn(string $dir, array $args): string
{
    return trim(Process::path($dir)->env([
        'GIT_AUTHOR_NAME' => 'Test', 'GIT_AUTHOR_EMAIL' => 'test@example.es',
        'GIT_COMMITTER_NAME' => 'Test', 'GIT_COMMITTER_EMAIL' => 'test@example.es',
    ])->run(['git', ...$args])->throw()->output());
}

/** @return array{0: string, 1: string, 2: string} the tree, the running release, the new one */
function deployTree(): array
{
    $root = sys_get_temp_dir().'/construye-deploy-'.Str::random(10);
    File::ensureDirectoryExists("{$root}/origin.git");
    gitIn("{$root}/origin.git", ['init', '--quiet', '--bare', '-b', 'main']);
    File::ensureDirectoryExists("{$root}/live");
    $live = "{$root}/live";
    gitIn($live, ['init', '--quiet', '-b', 'main']);
    gitIn($live, ['remote', 'add', 'origin', "{$root}/origin.git"]);

    File::ensureDirectoryExists("{$live}/deploy");
    File::copy(base_path('../deploy/deploy.sh'), "{$live}/deploy/deploy.sh");
    File::put("{$live}/deploy/backup.sh", "#!/bin/sh\necho \"backup \$* in \$(pwd)\" >> \"\$STUB_LOG\"\n");
    chmod("{$live}/deploy/backup.sh", 0755);
    File::ensureDirectoryExists("{$live}/api");
    File::put("{$live}/api/artisan", "the release's artisan\n");
    File::put("{$live}/.gitignore", "api/.env\n.release/\n");
    gitIn($live, ['add', '-A']);
    gitIn($live, ['commit', '--quiet', '-m', 'Release 1']);
    gitIn($live, ['push', '--quiet', '-u', 'origin', 'main']);
    $running = gitIn($live, ['rev-parse', '--short', 'HEAD']);
    File::put("{$live}/api/.env", "APP_URL=https://academia-construye.es\n");

    // The next release, pushed from elsewhere.
    gitIn($root, ['clone', '--quiet', "{$root}/origin.git", 'elsewhere']);
    File::put("{$root}/elsewhere/api/artisan", "the next release's artisan\n");
    File::put("{$root}/elsewhere/api/added-by-the-release.php", "<?php\n");
    gitIn("{$root}/elsewhere", ['add', '-A']);
    gitIn("{$root}/elsewhere", ['commit', '--quiet', '-m', 'Release 2']);
    gitIn("{$root}/elsewhere", ['push', '--quiet', 'origin', 'main']);
    $next = gitIn("{$root}/elsewhere", ['rev-parse', 'HEAD']);

    File::ensureDirectoryExists("{$root}/bin");
    $stub = "#!/bin/sh\necho \"%s \$* in \$(pwd)\" >> \"\$STUB_LOG\"\ncase \"%s \$*\" in *\${STUB_FAIL:-no-such-step}*) exit 1 ;; esac\n%s\n";
    foreach (['php' => '', 'composer' => '', 'npm' => '', 'npx' => '', 'sudo' => '', 'curl' => "echo '<link rel=\"canonical\" href=\"/\">'"] as $tool => $more) {
        File::put("{$root}/bin/{$tool}", sprintf($stub, $tool, $tool, $more));
        chmod("{$root}/bin/{$tool}", 0755);
    }

    return [$root, $running, $next];
}

function runDeploy(string $root, array $env = []): ProcessResult
{
    return Process::path("{$root}/live")->env([
        'PATH' => "{$root}/bin:".getenv('PATH'),
        'STUB_LOG' => "{$root}/steps.log",
        'SKIP_WEB' => '1',
        'BACKUP_DIR' => "{$root}/backups",
        ...$env,
    ])->timeout(120)->run(['bash', "{$root}/live/deploy/deploy.sh"]);
}

/** What the stand-ins were asked to do, in order. */
function deploySteps(string $root): array
{
    return file_exists("{$root}/steps.log") ? file("{$root}/steps.log", FILE_IGNORE_NEW_LINES) : [];
}

afterEach(function () {
    if (isset($this->deployRoot)) {
        File::deleteDirectory($this->deployRoot);
    }
});

it('checks the release in its own worktree first: a failing secrets gate leaves the site up, on the running release', function () {
    [$root, $running] = deployTree();
    $this->deployRoot = $root;

    $run = runDeploy($root, ['STUB_FAIL' => 'app:check-secrets']);
    $steps = deploySteps($root);

    expect($run->exitCode())->toBe(1)
        ->and(collect($steps)->first(fn ($step) => str_starts_with($step, 'php artisan app:check-secrets --strict')))->toEndWith('/live/.release/api')
        ->and(collect($steps)->filter(fn ($step) => preg_match('/artisan (down|migrate)|^backup/', $step) === 1)->values()->all())->toBe([])
        ->and(gitIn("{$root}/live", ['rev-parse', '--short', 'HEAD']))->toBe($running)
        ->and(file_get_contents("{$root}/live/api/artisan"))->toBe("the release's artisan\n");
});

it('copies the database under the running release before it migrates, and says the site is down when a migration fails', function () {
    [$root, $running, $next] = deployTree();
    $this->deployRoot = $root;

    $run = runDeploy($root, ['STUB_FAIL' => 'artisan migrate']);
    $steps = collect(deploySteps($root));
    $at = fn (string $prefix) => $steps->search(fn ($step) => str_starts_with($step, $prefix));

    expect($run->exitCode())->not->toBe(0)
        ->and($at('php artisan down'))->toBeInt()
        ->and($at("backup --database {$running}"))->toBeGreaterThan($at('php artisan down'))
        ->and($at('php artisan migrate --force'))->toBeGreaterThan($at("backup --database {$running}"))
        ->and($run->errorOutput())->toContain('the site is still DOWN')
        ->and(gitIn("{$root}/live", ['rev-parse', 'HEAD']))->toBe($next);
});

it('changes nothing when the checkout has local changes, a rewritten history or a file the release would overwrite', function (string $case, string $said) {
    [$root] = deployTree();
    $this->deployRoot = $root;
    $live = "{$root}/live";
    $before = gitIn($live, ['rev-parse', 'HEAD']);

    match ($case) {
        'local changes' => File::put("{$live}/api/artisan", "edited on the server\n"),
        'rewritten history' => (function () use ($root) {
            gitIn("{$root}/elsewhere", ['commit', '--quiet', '--amend', '-m', 'Release 2, rewritten']);
            gitIn("{$root}/elsewhere", ['reset', '--quiet', '--hard', 'HEAD~1']);
            File::put("{$root}/elsewhere/api/other.php", "<?php\n");
            gitIn("{$root}/elsewhere", ['add', '-A']);
            gitIn("{$root}/elsewhere", ['commit', '--quiet', '--amend', '-m', 'Release 1, rewritten']);
            gitIn("{$root}/elsewhere", ['push', '--quiet', '--force', 'origin', 'main']);
        })(),
        'untracked file' => File::put("{$live}/api/added-by-the-release.php", "<?php // put there by hand\n"),
    };

    $run = runDeploy($root);

    expect($run->exitCode())->toBe(1)
        ->and($run->errorOutput())->toContain($said)
        ->and(deploySteps($root))->toBe([])
        ->and(gitIn($live, ['rev-parse', 'HEAD']))->toBe($before)
        ->and(is_dir("{$live}/.release"))->toBeFalse();
})->with([
    'local changes' => ['local changes', 'The checkout has local changes'],
    'rewritten history' => ['rewritten history', 'its history was rewritten'],
    'untracked file' => ['untracked file', 'api/added-by-the-release.php is in the release and already on disk, outside git'],
]);
