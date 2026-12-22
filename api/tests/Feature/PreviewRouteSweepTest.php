<?php

use App\Models\AssistantConversation;
use App\Models\Course;
use App\Models\CourseDocument;
use App\Models\Invoice;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\NewsPost;
use App\Models\Order;
use App\Models\Province;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as Router;

/*
| The Vercel preview runs on SQLite with the demo data (deploy/vercel/build.sh);
| the suite runs on MySQL. A query only MySQL understands passed every test and
| took the preview's admin dashboard down with a 500. Here every GET route of
| the API is asked, by a visitor, a student with the whole course and the admin,
| on a SQLite database filled the way the preview's build fills it, plain and
| with a search: none may answer with a server error, and every JSON answer keeps
| the API's one shape: the body under `data`, the page's facts under `meta`, and
| a refusal's words under `message`.
*/

/** The one address whose answer is not under `data`: left as it is on purpose (reports/06-go-live-pass.md, C34). */
const PREVIEW_SWEEP_BARE = ['api/admin/invoicing/settings'];

/** The URL of a route, its parameters filled with rows of the demo data. */
function previewSweepUrl(Route $route, array $values, User $actor): string
{
    $uri = $route->uri();

    return '/'.preg_replace_callback('/\{(\w+)\??\}/', function (array $match) use ($route, $values, $uri, $actor) {
        $value = $values[$match[1]] ?? 1;

        return rawurlencode((string) (is_callable($value) ? $value($uri, $route->bindingFieldFor($match[1]), $actor) : $value));
    }, $uri);
}

it('answers every GET route of the API on SQLite with the demo data, in one shape and without a server error', function () {
    config(['database.connections.preview_sweep' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
    ]]);
    // As on the server: in debug mode an error's answer also carries the exception.
    config(['app.debug' => false]);
    $default = DB::getDefaultConnection();
    DB::setDefaultConnection('preview_sweep');

    try {
        // As the preview's build does it.
        expect(Artisan::call('migrate', ['--database' => 'preview_sweep', '--force' => true, '--seed' => true]))->toBe(0)
            ->and(Artisan::call('db:seed', ['--class' => 'DemoShowcaseSeeder', '--force' => true]))->toBe(0)
            ->and(Artisan::call('db:seed', ['--class' => 'PreviewVideoSeeder', '--force' => true]))->toBe(0);

        $course = Course::query()->where('slug', 'promocion-inmobiliaria-espana')->sole();
        $admin = User::query()->where('email', 'admin@example.es')->sole();
        $student = User::query()->where('email', 'javier@example.es')->sole();
        $module = Module::query()->where('course_id', $course->id)->where('number', 1)->sole();
        $lesson = Lesson::query()->where('module_id', $module->id)->where('number', '1.1')->sole();

        $values = [
            'course' => fn ($uri, $field) => $field === 'slug' ? $course->slug : $course->id,
            'module' => $module->id,
            'lesson' => $lesson->id,
            'quiz' => Quiz::query()->value('id') ?? 1,
            'order' => fn ($uri, $field, $actor) => ($actor->isAdmin()
                ? Order::query()->whereNotNull('receipt_path')->value('id') ?? Order::query()->value('id')
                : Order::query()->where('user_id', $actor->id)->value('id')) ?? 1,
            'invoice' => Invoice::query()->value('id') ?? 1,
            'user' => $student->id,
            'conversation' => fn ($uri, $field, $actor) => AssistantConversation::query()->where('user_id', $actor->id)->value('id') ?? 1,
            'post' => NewsPost::query()->value('id') ?? 1,
            'slug' => fn ($uri) => str_contains($uri, 'documents')
                ? CourseDocument::query()->value('slug') ?? 'introduccion'
                : NewsPost::query()->value('slug') ?? 'none',
            'province' => Province::query()->value('id'),
            'key' => fn ($uri) => str_contains($uri, 'files') ? 'libro-edificio' : '1',
            'index' => 0,
            'track' => 'banco',
            'moment' => 1,
        ];

        $routes = collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route) => in_array('GET', $route->methods(), true) && str_starts_with($route->uri(), 'api/'));
        expect($routes->count())->toBeGreaterThan(60);

        // A visitor first: actingAs keeps its user for the requests after it.
        $failures = [];
        $shapes = [];
        $answered = [];
        foreach ([null, $student, $admin] as $actor) {
            $who = $actor?->email ?? 'visitor';
            $answered[$who] = 0;
            if ($actor) {
                $this->actingAs($actor);
            }
            foreach (['', '?search=Jav&q=Jav&page=1&per_page=5', '?province=1&category=notaria&visible=1&status=paid&module=1&completed=1'] as $query) {
                foreach ($routes as $route) {
                    $url = previewSweepUrl($route, $values, $actor ?? $student).$query;
                    // The API's request limits would answer 429 long before the sweep ends.
                    Cache::flush();
                    $response = $this->get($url, ['Accept' => 'application/json']);
                    $status = $response->getStatusCode();
                    $answered[$who] += $status === 200 ? 1 : 0;
                    if ($status >= 500 && $status !== 503) {
                        $failures[] = sprintf('%s as %s → %d %s', $url, $who, $status,
                            $response->exception ? get_class($response->exception).': '.$response->exception->getMessage() : '');
                    }
                    // A download (the student's own data) is a file, not an answer to read.
                    if (str_starts_with((string) $response->headers->get('Content-Type'), 'application/json')
                        && ! $response->headers->has('Content-Disposition') && ! in_array($route->uri(), PREVIEW_SWEEP_BARE, true)) {
                        $body = json_decode((string) $response->getContent(), true);
                        $known = $status === 200 ? ['data', 'meta', 'links'] : ['message', 'errors', 'reason'];
                        if (! is_array($body) || ! array_key_exists($known[0], $body) || array_diff(array_keys($body), $known) !== []) {
                            $shapes[] = sprintf('%s as %s → %d {%s}', $route->uri(), $who, $status, implode(', ', array_keys((array) $body)));
                        }
                    }
                }
            }
        }

        // The sweep reached the controllers: a sweep that only met 401s and 404s
        // would pass whatever the queries do.
        expect($answered['visitor'])->toBeGreaterThan(30)
            ->and($answered[$student->email])->toBeGreaterThan(100)
            ->and($answered[$admin->email])->toBeGreaterThan(150);
        expect($failures)->toBe([])
            ->and(array_values(array_unique($shapes)))->toBe([]);
    } finally {
        DB::setDefaultConnection($default);
        DB::purge('preview_sweep');
    }
});
