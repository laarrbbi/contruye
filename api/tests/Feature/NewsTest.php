<?php

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\NewsPost;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
 * The news (Noticias, in the menu): written by the owner in the admin, shown
 * once published and dated, in the reader's language or in Spanish, and
 * served to search engines with its own head and article data.
 */

function newsPost(array $attributes = []): NewsPost
{
    return NewsPost::query()->create($attributes + [
        'slug' => 'nueva-ley-de-vivienda',
        'title_es' => 'Nueva ley de vivienda',
        'summary_es' => 'Lo que cambia para el promotor.',
        'body_es' => "La ley cambia **tres** cosas.\n\n<script>alert(1)</script>",
        'is_published' => true,
        'published_at' => now()->subDay(),
    ]);
}

it('shows only the published pieces whose date has come, newest first', function () {
    newsPost(['slug' => 'antigua', 'title_es' => 'Antigua', 'published_at' => now()->subDays(5)]);
    newsPost(['slug' => 'reciente', 'title_es' => 'Reciente', 'published_at' => now()->subHour()]);
    newsPost(['slug' => 'borrador', 'title_es' => 'Borrador', 'is_published' => false]);
    newsPost(['slug' => 'programada', 'title_es' => 'Programada', 'published_at' => now()->addDay()]);

    $this->getJson('/api/news')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.slug', 'reciente')
        ->assertJsonPath('data.1.slug', 'antigua')
        ->assertJsonPath('meta.total', 2);

    $this->getJson('/api/news/borrador')->assertNotFound();
    $this->getJson('/api/news/programada')->assertNotFound();
});

it('reads a piece in the visitor\'s language, in Spanish where it is not translated, without raw HTML', function () {
    newsPost(['title_en' => 'New housing law']);

    $this->getJson('/api/news/nueva-ley-de-vivienda', ['Accept-Language' => 'en', 'X-Locale' => 'en'])->assertOk()
        ->assertJsonPath('data.title', 'New housing law')
        ->assertJsonPath('data.title_lang', 'en')
        // The text has no English yet: it comes in Spanish, and says so.
        ->assertJsonPath('data.body_lang', 'es');

    $html = $this->getJson('/api/news/nueva-ley-de-vivienda')->json('data.body_html');
    expect($html)->toContain('<strong>tres</strong>')->not->toContain('<script>');
});

it('lets only the admin write, publish and delete the news', function () {
    $student = User::factory()->create(['role' => 'student']);
    $this->actingAs($student)->getJson('/api/admin/news')->assertForbidden();
    $this->actingAs($student)->postJson('/api/admin/news', ['title_es' => 'X', 'is_published' => false])->assertForbidden();

    $admin = User::factory()->create(['role' => 'admin']);

    // A draft needs a title; its address comes from it.
    $this->actingAs($admin)->postJson('/api/admin/news', ['is_published' => false])->assertUnprocessable()->assertJsonValidationErrors('title_es');
    $id = $this->actingAs($admin)->postJson('/api/admin/news', ['title_es' => 'Ayudas a la vivienda 2027', 'is_published' => false])
        ->assertCreated()
        ->assertJsonPath('data.slug', 'ayudas-a-la-vivienda-2027')
        ->assertJsonPath('data.is_visible', false)
        ->json('data.id');

    // A second piece with the same title gets its own address.
    $this->actingAs($admin)->postJson('/api/admin/news', ['title_es' => 'Ayudas a la vivienda 2027', 'is_published' => false])
        ->assertJsonPath('data.slug', 'ayudas-a-la-vivienda-2027-2');

    // Publishing needs the text in Spanish; without a date it carries today's.
    $this->actingAs($admin)->putJson("/api/admin/news/{$id}", ['title_es' => 'Ayudas a la vivienda 2027', 'is_published' => true])
        ->assertUnprocessable()->assertJsonValidationErrors('body_es');
    $this->actingAs($admin)->putJson("/api/admin/news/{$id}", ['title_es' => 'Ayudas a la vivienda 2027', 'body_es' => 'Texto.', 'is_published' => true])
        ->assertOk()
        ->assertJsonPath('data.is_visible', true);
    expect(NewsPost::query()->find($id)->published_at)->not->toBeNull();
    $this->getJson('/api/news/ayudas-a-la-vivienda-2027')->assertOk();

    // An address that another piece has, or that is not one, is refused.
    $this->actingAs($admin)->putJson("/api/admin/news/{$id}", ['title_es' => 'X', 'slug' => 'ayudas-a-la-vivienda-2027-2', 'is_published' => false])
        ->assertJsonValidationErrors('slug');
    $this->actingAs($admin)->putJson("/api/admin/news/{$id}", ['title_es' => 'X', 'slug' => 'Con Espacios', 'is_published' => false])
        ->assertJsonValidationErrors('slug');

    $this->actingAs($admin)->deleteJson("/api/admin/news/{$id}")->assertNoContent();
    expect(NewsPost::query()->find($id))->toBeNull();
});

it('records who created, changed and deleted a news piece', function () {
    $admin = User::factory()->admin()->create();

    $id = $this->actingAs($admin)->postJson('/api/admin/news', ['title_es' => 'Ayudas 2027', 'is_published' => false])->assertCreated()->json('data.id');
    $this->actingAs($admin)->putJson("/api/admin/news/{$id}", ['title_es' => 'Ayudas 2027', 'body_es' => 'Texto.', 'is_published' => true])->assertOk();
    $this->actingAs($admin)->deleteJson("/api/admin/news/{$id}")->assertNoContent();

    $records = AuditLog::query()->where('auditable_type', (new NewsPost)->getMorphClass())->where('auditable_id', $id)->orderBy('id')->get();
    expect($records->pluck('action')->all())->toBe(['news.created', 'news.updated', 'news.deleted'])
        ->and($records->pluck('user_id')->unique()->all())->toBe([$admin->id])
        ->and($records[1]->meta)->toMatchArray(['slug' => 'ayudas-2027', 'is_published' => true]);
});

it('saves a long piece in every language: 50 000 letters of Russian or Arabic are bytes a text column does not hold', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $russian = rtrim(str_repeat('Строительство жилья. ', 2380)); // 49 979 letters, 92 819 bytes
    $arabic = rtrim(str_repeat('بناء المساكن. ', 3570)); // 49 979 letters, 89 249 bytes

    $id = $this->actingAs($admin)->postJson('/api/admin/news', [
        'title_es' => 'Una pieza larga',
        'body_es' => 'Texto.',
        'body_ru' => $russian,
        'body_ar' => $arabic,
        'is_published' => false,
    ])->assertCreated()->json('data.id');

    $piece = NewsPost::query()->findOrFail($id);
    expect($piece->body_ru)->toBe($russian)->and($piece->body_ar)->toBe($arabic)
        ->and(mb_strlen($russian))->toBeLessThanOrEqual(50000)
        ->and(strlen($russian))->toBeGreaterThan(65535);

    // Past the rule, a refusal that says so, never a server error.
    $this->actingAs($admin)->putJson("/api/admin/news/{$id}", ['title_es' => 'Una pieza larga', 'body_ru' => $russian.str_repeat('ж', 100), 'is_published' => false])
        ->assertUnprocessable()->assertJsonValidationErrors('body_ru');
});

it('keeps a picture per piece, shows it once published, and refuses what is not an image', function () {
    Storage::fake('local');
    $admin = User::factory()->create(['role' => 'admin']);
    $post = newsPost(['is_published' => false]);

    $this->actingAs($admin)->postJson("/api/admin/news/{$post->id}/image", ['image' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])
        ->assertJsonValidationErrors('image');

    $url = $this->actingAs($admin)->postJson("/api/admin/news/{$post->id}/image", ['image' => UploadedFile::fake()->image('obra.jpg', 1200, 630)])
        ->assertOk()->json('data.image_url');
    expect($url)->toContain("/api/admin/news/{$post->id}/image");
    $path = $post->fresh()->image_path;
    Storage::disk('local')->assertExists($path);

    // A draft's picture stays private.
    $this->getJson('/api/news/nueva-ley-de-vivienda/image')->assertNotFound();
    $post->update(['is_published' => true]);
    $this->get('/api/news/nueva-ley-de-vivienda/image')->assertOk();

    // Replaced, the old file goes; removed, so does the new one.
    $this->actingAs($admin)->postJson("/api/admin/news/{$post->id}/image", ['image' => UploadedFile::fake()->image('otra.png', 800, 600)])->assertOk();
    Storage::disk('local')->assertMissing($path);
    $this->actingAs($admin)->deleteJson("/api/admin/news/{$post->id}/image")->assertOk()->assertJsonPath('data.image_url', null);
    expect(Storage::disk('local')->files('news'))->toBe([]);
});

it('takes the picture away with its piece, and only then', function () {
    Storage::fake('local');
    $admin = User::factory()->admin()->create();
    $post = newsPost();
    $this->actingAs($admin)->postJson("/api/admin/news/{$post->id}/image", ['image' => UploadedFile::fake()->image('obra.jpg')])->assertOk();
    $path = $post->refresh()->image_path;

    // The deletion fails half-way: the piece stays published, with its picture.
    $logDown = true;
    AuditLog::creating(function () use (&$logDown): void {
        if ($logDown) {
            throw new RuntimeException('The audit log is unavailable.');
        }
    });
    $this->actingAs($admin)->deleteJson("/api/admin/news/{$post->id}")->assertServerError();
    expect($post->fresh())->not->toBeNull();
    Storage::disk('local')->assertExists($path);

    $logDown = false;
    $this->actingAs($admin)->deleteJson("/api/admin/news/{$post->id}")->assertNoContent();
    expect($post->fresh())->toBeNull();
    Storage::disk('local')->assertMissing($path);
});

it('serves the news to search engines: the list, each piece, and the sitemap', function () {
    config(['seo.spa_index' => base_path('../web/index.html'), 'app.url' => 'https://construye.example']);
    Course::factory()->create(['slug' => config('seo.main_course'), 'status' => 'published']);

    // No piece yet: the list says so, and the sitemap leaves it out.
    expect($this->get('/noticias')->assertOk()->getContent())->toContain('Todavía no hay noticias');
    expect($this->get('/sitemap.xml')->getContent())->not->toContain('/noticias');

    newsPost();
    newsPost(['slug' => 'borrador', 'is_published' => false]);

    expect($this->get('/noticias')->assertOk()->getContent())
        ->toContain('<link rel="canonical" href="https://construye.example/noticias"')
        ->toContain('href="/noticias/nueva-ley-de-vivienda"')
        ->not->toContain('borrador');

    $html = $this->get('/noticias/nueva-ley-de-vivienda')->assertOk()->getContent();
    expect($html)
        ->toContain('<title>Nueva ley de vivienda — Construye Academy</title>')
        ->toContain('<meta name="description" content="Lo que cambia para el promotor." />')
        ->toContain('<link rel="canonical" href="https://construye.example/noticias/nueva-ley-de-vivienda"')
        ->toContain('<strong>tres</strong>')
        ->not->toContain('<script>alert')
        ->not->toContain('noindex');
    preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $match);
    $article = collect(json_decode($match[1], true)['@graph'])->firstWhere('@type', 'NewsArticle');
    expect($article['headline'])->toBe('Nueva ley de vivienda')
        ->and($article['inLanguage'])->toBe('es');

    // Each language at its own address.
    expect($this->get('/en/noticias/nueva-ley-de-vivienda')->assertOk()->getContent())
        ->toContain('<link rel="canonical" href="https://construye.example/en/noticias/nueva-ley-de-vivienda"');

    $this->get('/noticias/borrador')->assertNotFound();

    expect($this->get('/sitemap.xml')->getContent())
        ->toContain('<loc>https://construye.example/noticias</loc>')
        ->toContain('<loc>https://construye.example/noticias/nueva-ley-de-vivienda</loc>')
        ->toContain('<loc>https://construye.example/uk/noticias/nueva-ley-de-vivienda</loc>')
        ->not->toContain('/noticias/borrador');

    // The menu's sections are links on every public page, the home page included.
    expect($this->get('/')->getContent())
        ->toContain('href="/noticias"')
        ->toContain('href="/calculadora-precio-solar"');
});

it('dates a piece by the Madrid calendar, and a save keeps the day it has', function () {
    config(['seo.spa_index' => base_path('../web/index.html')]);
    $admin = User::factory()->create(['role' => 'admin']);
    $piece = ['title_es' => 'Ayudas 2027', 'body_es' => 'Texto.', 'is_published' => true];

    // Dated the 20th: shown from 00:00 that day in Madrid, 23:00 UTC the day before.
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00', 'UTC'));
    $id = $this->actingAs($admin)->postJson('/api/admin/news', $piece + ['published_at' => '2026-12-20'])
        ->assertCreated()
        ->assertJsonPath('data.published_at', '2026-12-19T23:00:00+00:00')
        ->json('data.id');
    $this->travelTo(CarbonImmutable::parse('2026-12-19 22:59:00', 'UTC'));
    $this->getJson('/api/news/ayudas-2027')->assertNotFound();
    $this->travelTo(CarbonImmutable::parse('2026-12-19 23:00:00', 'UTC'));
    $this->getJson('/api/news/ayudas-2027')->assertOk();

    // Published with no date at 00:30 on the 17th in Madrid: the form shows the
    // 17th, and saving the 17th again keeps the moment it was published.
    $this->travelTo(CarbonImmutable::parse('2026-12-16 23:30:00', 'UTC'));
    $this->actingAs($admin)->putJson("/api/admin/news/{$id}", $piece + ['published_at' => null])
        ->assertJsonPath('data.published_at', '2026-12-19T23:00:00+00:00');
    $other = $this->actingAs($admin)->postJson('/api/admin/news', ['title_es' => 'Otra', 'body_es' => 'Texto.', 'is_published' => true])
        ->assertJsonPath('data.published_at', '2026-12-16T23:30:00+00:00')
        ->json('data.id');
    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC'));
    $this->actingAs($admin)->putJson("/api/admin/news/{$other}", ['title_es' => 'Otra', 'body_es' => 'Texto.', 'is_published' => true, 'published_at' => '2026-12-17'])
        ->assertJsonPath('data.published_at', '2026-12-16T23:30:00+00:00');
    // Another day moves it to that day's start.
    $this->actingAs($admin)->putJson("/api/admin/news/{$other}", ['title_es' => 'Otra', 'body_es' => 'Texto.', 'is_published' => true, 'published_at' => '2026-12-15'])
        ->assertJsonPath('data.published_at', '2026-12-14T23:00:00+00:00');
    $this->actingAs($admin)->putJson("/api/admin/news/{$other}", ['title_es' => 'Otra', 'body_es' => 'Texto.', 'is_published' => true, 'published_at' => '2026-12-17T10:00'])
        ->assertJsonValidationErrors('published_at');

    // The pages for search engines print the day it is in Madrid.
    NewsPost::query()->whereKey($other)->update(['published_at' => '2026-12-16 23:30:00']);
    Course::factory()->create(['slug' => config('seo.main_course'), 'status' => 'published']);
    foreach (['/noticias', '/noticias/otra'] as $page) {
        expect($this->get($page)->assertOk()->getContent())
            ->toContain('<time datetime="2026-12-17">17 de diciembre de 2026</time>')
            ->not->toContain('16 de diciembre de 2026');
    }

    $this->travelBack();
});
