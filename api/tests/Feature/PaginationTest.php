<?php

use App\Models\AssistantTrace;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\NewsletterSubscriber;
use App\Models\NewsPost;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * One page rule on every list of the API (Controller::perPage): `page` is a
 * whole number from 1 and `per_page` one from 1 to the list's maximum, each
 * left out for page 1 and the list's own size. Anything else is a 422 by
 * field: it used to read as page 1, one row or a 500, and differently from one
 * list to the next, and a large per_page dumped a whole table. And every list
 * ends its order on a unique key, so a row is never on two pages, nor on none.
 */

/**
 * A paginated list with two rows its reader sees: the reader (null for a
 * guest) and the address.
 *
 * @return array{0: User|null, 1: string}
 */
function paginationFixture(string $list): array
{
    $admin = fn (): User => User::factory()->admin()->create();
    $directory = function (): array {
        $course = directoryCourse();
        $module = $course->modules()->where('number', 6)->firstOrFail();
        company(['name' => 'Constructora Uno']);
        company(['name' => 'Constructora Dos']);
        $student = User::factory()->create();
        Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => $module->id]);

        return [$student, $course, $module];
    };

    switch ($list) {
        case 'admin orders':
            Order::factory()->count(2)->create();

            return [$admin(), '/api/admin/orders'];
        case 'admin receipts to review':
            Order::factory()->awaitingReview()->count(2)->create();

            return [$admin(), '/api/admin/orders?status=awaiting_review'];
        case 'admin invoices':
            Invoice::factory()->count(2)->create();

            return [$admin(), '/api/admin/invoices'];
        case 'admin students':
            User::factory()->count(2)->create();

            return [$admin(), '/api/admin/students'];
        case 'admin reviews':
            Review::factory()->count(2)->create();

            return [$admin(), '/api/admin/reviews'];
        case 'admin newsletter':
            foreach (['ana@example.es', 'luis@example.es'] as $email) {
                NewsletterSubscriber::query()->create(['email' => $email, 'status' => 'confirmed', 'confirmed_at' => now()]);
            }

            return [$admin(), '/api/admin/newsletter'];
        case 'admin companies':
            company();
            company();

            return [$admin(), '/api/admin/companies'];
        case 'admin assistant traces':
            AssistantTrace::query()->create(['route' => 'small', 'status' => 'ok', 'cost_usd' => 0]);
            AssistantTrace::query()->create(['route' => 'small', 'status' => 'ok', 'cost_usd' => 0]);

            return [$admin(), '/api/admin/assistant/traces'];
        case 'news':
            foreach (['primera', 'segunda'] as $slug) {
                NewsPost::query()->create(['slug' => $slug, 'title_es' => $slug, 'summary_es' => $slug, 'body_es' => $slug, 'is_published' => true, 'published_at' => now()->subDay()]);
            }

            return [null, '/api/news'];
        case 'course reviews':
            $course = Course::factory()->create(['status' => 'published']);
            Review::factory()->approved()->count(2)->create(['course_id' => $course->id]);

            return [null, "/api/courses/{$course->slug}/reviews"];
        case 'directory: a module':
            [$student, $course, $module] = $directory();

            return [$student, "/api/courses/{$course->slug}/modules/{$module->id}/companies"];
        case 'directory: a lesson':
            [$student, $course, $module] = $directory();
            $lesson = $module->lessons()->where('number', '6.1')->firstOrFail();

            return [$student, "/api/courses/{$course->slug}/lessons/{$lesson->id}/companies"];
        case 'directory: the Partners page':
            [$student, $course] = $directory();

            return [$student, "/api/courses/{$course->slug}/companies"];
    }

    throw new InvalidArgumentException($list);
}

// The list, its own size, its maximum, and the unique key its order ends on.
dataset('paginated lists', [
    'admin orders' => ['admin orders', 20, 100, ['id']],
    'admin receipts to review' => ['admin receipts to review', 20, 100, ['id']],
    // An invoice is unique by its year and its number in that year.
    'admin invoices' => ['admin invoices', 20, 100, ['year', 'sequence']],
    'admin students' => ['admin students', 20, 100, ['id']],
    'admin reviews' => ['admin reviews', 20, 100, ['id']],
    'admin newsletter' => ['admin newsletter', 50, 100, ['id']],
    'admin companies' => ['admin companies', 50, 100, ['id']],
    'admin assistant traces' => ['admin assistant traces', 50, 100, ['id']],
    'news' => ['news', 12, 48, ['id']],
    'course reviews' => ['course reviews', 10, 50, ['id']],
    // Never more than a page of contacts at a time.
    'directory: a module' => ['directory: a module', 24, 24, ['id']],
    'directory: a lesson' => ['directory: a lesson', 24, 24, ['id']],
    'directory: the Partners page' => ['directory: the Partners page', 24, 24, ['id']],
]);

it('reads page and per_page by one rule on every list', function (string $list, int $size, int $max) {
    [$reader, $url] = paginationFixture($list);
    $get = fn (string $query) => ($reader === null ? $this : $this->actingAs($reader))
        ->getJson($url.(str_contains($url, '?') ? '&' : '?').$query);

    // Left out, or left empty: page 1 at the list's own size.
    $get('')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.current_page', 1)->assertJsonPath('meta.per_page', $size);
    $get('page=&per_page=')->assertOk()
        ->assertJsonPath('meta.current_page', 1)->assertJsonPath('meta.per_page', $size);

    // Honoured on every list, up to its maximum.
    $get('page=2&per_page=1')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.current_page', 2)->assertJsonPath('meta.per_page', 1)->assertJsonPath('meta.last_page', 2);
    $get("per_page={$max}")->assertOk()->assertJsonPath('meta.per_page', $max);

    // Anything else is refused, and the error names the field.
    foreach (['0', '-1', 'abc', '2.9', (string) ($max + 1), '100000', '[]=5'] as $bad) {
        $query = str_starts_with($bad, '[') ? "per_page{$bad}" : "per_page={$bad}";
        $get($query)->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page'])->assertJsonMissingValidationErrors(['page']);
    }
    foreach (['0', '-1', 'abc', '1.5', '[]=2'] as $bad) {
        $query = str_starts_with($bad, '[') ? "page{$bad}" : "page={$bad}";
        $get($query)->assertUnprocessable()
            ->assertJsonValidationErrors(['page'])->assertJsonMissingValidationErrors(['per_page']);
    }
})->with('paginated lists');

it('tells on every list how many rows there are, and answers a page past the last with none', function (string $list) {
    [$reader, $url] = paginationFixture($list);
    $get = fn (string $query) => ($reader === null ? $this : $this->actingAs($reader))
        ->getJson($url.(str_contains($url, '?') ? '&' : '?').$query);

    $get('')->assertOk()
        ->assertJsonStructure(['data', 'meta' => ['current_page', 'last_page', 'per_page', 'total']])
        ->assertJsonPath('meta.total', 2);

    $get('page=3&per_page=1')->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.last_page', 2);
})->with('paginated lists');

it('ends every list\'s order on a unique key, so no row is on two pages', function (string $list, int $size, int $max, array $key) {
    [$reader, $url] = paginationFixture($list);

    DB::enableQueryLog();
    ($reader === null ? $this : $this->actingAs($reader))->getJson($url)->assertOk();
    $pages = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql) => preg_match('/\blimit\s+\d+\s+offset\b/i', $sql));
    DB::disableQueryLog();

    // Under LIMIT, rows that tie on the order (signed up in the same second,
    // two companies of one name and size) come back in any order, and
    // differently from one plan to the next: a walk over the pages can repeat
    // one and skip another. Only a unique key at the end of the order rules it
    // out, whatever the plan, which no walk over a few rows can prove.
    expect($pages)->toHaveCount(1);
    preg_match('/\border by\s+(.+?)\s+limit\s/is', $pages->first(), $order);
    $columns = collect(explode(',', $order[1] ?? ''))
        ->map(fn (string $term) => last(explode('.', trim(preg_replace('/\s+(asc|desc)\s*$/i', '', trim($term)), '` "'))))
        ->map(fn (string $column) => trim($column, '` "'));

    expect($columns->slice(-count($key))->values()->all())->toBe($key);
})->with('paginated lists');

it('never serves more than one hundred students however many there are', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->count(101)->create();

    // The ceiling is what stops one request from streaming the whole student
    // table (names, e-mails and phone numbers) in a single response.
    $this->actingAs($admin)->getJson('/api/admin/students?per_page=100')
        ->assertOk()
        ->assertJsonCount(100, 'data')
        ->assertJsonPath('meta.total', 101)
        ->assertJsonPath('meta.last_page', 2);
    $this->actingAs($admin)->getJson('/api/admin/students?per_page=101')->assertUnprocessable();
});

it('words a refused page in the reader\'s language', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->withHeader('Accept-Language', 'es')->getJson('/api/admin/orders?per_page=500')
        ->assertUnprocessable()
        ->assertJsonPath('errors.per_page.0', 'El campo tamaño de página no puede ser mayor que 100.');
    $this->actingAs($admin)->withHeader('Accept-Language', 'en')->getJson('/api/admin/orders?page=abc')
        ->assertUnprocessable()
        ->assertJsonPath('errors.page.0', 'The page field must be an integer.');
});

it('refuses a search that is not a line of text, and a filter the list does not offer', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    // An array in the query string was a 500.
    foreach (['/api/admin/students', '/api/admin/orders', '/api/admin/invoices', '/api/admin/newsletter'] as $url) {
        $this->getJson("{$url}?search[]=ana")->assertUnprocessable()->assertJsonValidationErrors(['search']);
        $this->getJson("{$url}?search=".str_repeat('a', 101))->assertUnprocessable()->assertJsonValidationErrors(['search']);
    }

    // A typo in a filter was an empty list that read as «no orders».
    $this->getJson('/api/admin/orders?status=paidd')->assertUnprocessable()->assertJsonValidationErrors(['status']);
    $this->getJson('/api/admin/orders?method=bitcoin')->assertUnprocessable()->assertJsonValidationErrors(['method']);
    $this->getJson('/api/admin/orders/export?status=paidd')->assertUnprocessable()->assertJsonValidationErrors(['status']);
    foreach ([...Order::STATUSES, 'disputed'] as $status) {
        $this->getJson("/api/admin/orders?status={$status}")->assertOk();
    }
    foreach (Order::METHODS as $method) {
        $this->getJson("/api/admin/orders?method={$method}")->assertOk();
    }
});

it('searches for «0» like any other text', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    // «0» reads as false in PHP: the search was dropped and the whole list came back.
    $withZero = User::factory()->create(['name' => 'Ana', 'email' => 'ana@example.es', 'phone' => '+34 600 111 222']);
    User::factory()->create(['name' => 'Luis', 'email' => 'luis@example.es', 'phone' => null]);
    expect(collect($this->getJson('/api/admin/students?search=0')->assertOk()->json('data'))->pluck('id')->all())
        ->toBe([$withZero->id]);

    $order = Order::factory()->create(['user_id' => User::factory()->create(['name' => 'Marta', 'email' => 'marta0@example.es'])->id]);
    Order::factory()->create(['user_id' => User::factory()->create(['name' => 'Pedro', 'email' => 'pedro@example.es'])->id]);
    expect(collect($this->getJson('/api/admin/orders?search=0')->assertOk()->json('data'))->pluck('id')->all())
        ->toBe([$order->id]);

    $zero = NewsletterSubscriber::query()->create(['email' => 'carmen0@example.es', 'status' => 'confirmed', 'confirmed_at' => now()]);
    NewsletterSubscriber::query()->create(['email' => 'jorge@example.es', 'status' => 'confirmed', 'confirmed_at' => now()]);
    expect(collect($this->getJson('/api/admin/newsletter?search=0')->assertOk()->json('data'))->pluck('id')->all())
        ->toBe([$zero->id]);
});

it('words the paginator\'s own links in the reader\'s language, never as their keys', function (string $locale, string $previous, string $next) {
    $admin = User::factory()->admin()->create();
    Order::factory()->count(3)->create(['course_id' => Course::factory()->create()->id]);

    $links = $this->actingAs($admin)->withHeader('Accept-Language', $locale)
        ->getJson('/api/admin/orders?per_page=1&page=2')->assertOk()->json('meta.links');

    expect($links[0]['label'])->toBe($previous)
        ->and(end($links)['label'])->toBe($next);
})->with([
    ['es', '&laquo; Anterior', 'Siguiente &raquo;'],
    ['en', '&laquo; Previous', 'Next &raquo;'],
    ['fr', '&laquo; Précédent', 'Suivant &raquo;'],
    ['ar', '&laquo; السابق', 'التالي &raquo;'],
    ['ru', '&laquo; Назад', 'Вперёд &raquo;'],
    ['uk', '&laquo; Попередня', 'Наступна &raquo;'],
]);

it('has the paginator\'s words in every language the API speaks', function () {
    foreach (config('locales.supported') as $locale) {
        expect(trans('pagination.previous', [], $locale))->not->toBe('pagination.previous')
            ->and(trans('pagination.next', [], $locale))->not->toBe('pagination.next')
            ->and(app('translator')->hasForLocale('pagination.previous', $locale))->toBeTrue("{$locale}: pagination.previous");
    }
});
