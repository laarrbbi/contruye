<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\User;
use App\Support\Course\CourseSource;
use Database\Seeders\PreviewVideoSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/*
 * The lesson films stay behind the paywall (constitution III). The site's public files hold
 * none: on the Vercel preview the build copies the package's films into the site under names
 * drawn for that deploy (deploy/vercel/films.mjs), and only the playback answer, behind the
 * lesson's gate, hands a name out. The real server plays them from Bunny Stream.
 */

beforeEach(function () {
    config(['services.bunny.library_id' => null, 'services.bunny.token_key' => null]);
});

/**
 * The preview build's copy, into a folder of its own.
 *
 * @return array{0: string, 1: string, 2: array<string, string>, 3: string} the site's folder, the list, its names, the folder to delete
 */
function copyLessonFilms(): array
{
    $dir = sys_get_temp_dir().'/films-'.Str::random(12);
    $run = Process::run(['node', base_path('../deploy/vercel/films.mjs'), "{$dir}/site/video", "{$dir}/vercel-films.json"]);
    expect($run->successful())->toBeTrue($run->errorOutput());

    return ["{$dir}/site/video", "{$dir}/vercel-films.json", json_decode((string) file_get_contents("{$dir}/vercel-films.json"), true, flags: JSON_THROW_ON_ERROR), $dir];
}

it('ships nothing of the lesson films in the site\'s public files: only the sales page\'s clip', function () {
    $public = collect(File::allFiles(base_path('../web/public')));

    // No film or subtitles, whatever its name...
    expect($public->map->getRelativePathname()->filter(fn (string $path) => preg_match('/\.(mp4|webm|m4v|mov|mkv|vtt|srt)$/i', $path) === 1)->values()->all())
        ->toEqualCanonicalizing(['video/chantier.mp4', 'video/chantier.webm']);

    // ...and no copy of a file of the package's films: a film, its cover or its subtitles.
    $package = collect(File::allFiles(config('curso.path').'/4_videos'))->groupBy(fn ($file) => $file->getSize());
    $copies = $public->filter(fn ($file) => $package->get($file->getSize(), collect())
        ->contains(fn ($film) => sha1_file($film->getPathname()) === sha1_file($file->getPathname())));

    expect($copies->map->getRelativePathname()->values()->all())->toBe([]);
});

it('copies the package\'s films into the preview under names drawn for the deploy, which only the gate hands out', function () {
    [$site, $list, $names, $dir] = copyLessonFilms();
    $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($dir));

    // A name for each film of the package's index, and nothing else in the site's folder.
    expect(array_keys($names))->toBe(array_column(PreviewVideoSeeder::films(), 'id'))
        ->and($names)->each->toMatch('/^[0-9a-f]{32}$/');
    $expected = collect($names)->flatMap(fn (string $name) => ["{$name}.mp4", "{$name}.jpg", "{$name}.vtt"])->sort()->values()->all();
    expect(collect(File::files($site))->map->getFilename()->sort()->values()->all())->toBe($expected);

    // Each file is the package's, as delivered.
    $package = config('curso.path').'/4_videos';
    foreach (json_decode((string) file_get_contents("{$package}/videos.json"), true)['videos'] as $video) {
        $name = $names[pathinfo($video['video'], PATHINFO_FILENAME)];
        expect(sha1_file("{$site}/{$name}.mp4"))->toBe(sha1_file("{$package}/{$video['video']}"))
            ->and(sha1_file("{$site}/{$name}.jpg"))->toBe(sha1_file("{$package}/{$video['portada']}"))
            ->and(sha1_file("{$site}/{$name}.vtt"))->toBe(sha1_file("{$package}/{$video['subtitulos_vtt']}"));
    }

    // The course as the preview has it: the films seeded on their lessons, 1.1 and 1.2 free previews.
    $course = Course::factory()->create(['status' => 'published']);
    $modules = [];
    foreach (PreviewVideoSeeder::films() as $index => $film) {
        $modules[$film['module']] ??= Module::factory()->create(['course_id' => $course->id, 'kind' => 'phase', 'order' => $film['module'], 'number' => $film['module'], 'price_eur' => 49]);
        Lesson::factory()->create([
            'module_id' => $modules[$film['module']]->id, 'order' => $index + 1, 'number' => CourseSource::lessonNumber($film['title']), 'title_es' => $film['title'],
            'is_free_preview' => in_array($film['id'], ['CONSTRUYE_M1_L1.1', 'CONSTRUYE_M1_L1.2'], true),
        ]);
    }
    (new PreviewVideoSeeder)->run();
    config(['services.video_files.base' => '/video', 'services.video_files.names' => $list]);
    $paid = Lesson::query()->where('bunny_video_id', 'CONSTRUYE_M1_L1.3')->sole();
    $free = Lesson::query()->where('bunny_video_id', 'CONSTRUYE_M1_L1.1')->sole();

    // The owner of Module 1 gets the film under this deploy's name, its cover and subtitles beside it.
    $owner = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $owner->id, 'course_id' => $course->id, 'module_id' => $modules[1]->id]);
    $name = $names['CONSTRUYE_M1_L1.3'];
    $this->actingAs($owner)->getJson("/api/lessons/{$paid->id}/playback")->assertOk()
        ->assertJsonPath('data.type', 'file')
        ->assertJsonPath('data.url', "/video/{$name}.mp4")
        ->assertJsonPath('data.poster', "/video/{$name}.jpg")
        ->assertJsonPath('data.captions', "/video/{$name}.vtt")
        ->assertJsonPath('data.expires_at', null);

    // Nobody else: not a guest, not the owner of another module.
    auth()->forgetGuards();
    $this->getJson("/api/lessons/{$paid->id}/playback")->assertUnauthorized();
    $other = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $other->id, 'course_id' => $course->id, 'module_id' => $modules[2]->id]);
    $this->actingAs($other)->getJson("/api/lessons/{$paid->id}/playback")->assertForbidden();

    // A guest plays a free preview under its own name, which says nothing of another film's.
    auth()->forgetGuards();
    $this->getJson("/api/lessons/{$free->id}/playback")->assertOk()
        ->assertJsonPath('data.url', '/video/'.$names['CONSTRUYE_M1_L1.1'].'.mp4');

    // The next deploy draws other names: an address handed out stops working.
    [, , $next, $nextDir] = copyLessonFilms();
    $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($nextDir));
    expect(array_keys($next))->toBe(array_keys($names))
        ->and(array_intersect($next, $names))->toBe([]);
});

it('plays no film without the deploy\'s list, nor one the list does not name', function () {
    $course = Course::factory()->create(['status' => 'published']);
    $module = Module::factory()->create(['course_id' => $course->id, 'kind' => 'phase', 'order' => 1, 'price_eur' => 49]);
    $lesson = Lesson::factory()->create(['module_id' => $module->id, 'bunny_video_id' => 'CONSTRUYE_M1_L1.3', 'is_free_preview' => false]);
    $student = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => $module->id]);
    $play = fn () => $this->actingAs($student)->getJson("/api/lessons/{$lesson->id}/playback");

    // Neither Bunny Stream nor files: unavailable.
    $play()->assertStatus(503);

    // Files but no list, or one that is not a list: unavailable, never the film under its own name.
    config(['services.video_files.base' => '/video']);
    $play()->assertStatus(503);
    $list = tempnam(sys_get_temp_dir(), 'films');
    $this->beforeApplicationDestroyed(fn () => @unlink($list));
    config(['services.video_files.names' => $list]);
    file_put_contents($list, 'not a list');
    $play()->assertStatus(503);

    // A list without this film, or with a name the build would not draw: no film.
    file_put_contents($list, json_encode(['CONSTRUYE_M1_L1.1' => str_repeat('a', 32)]));
    $play()->assertNotFound();
    file_put_contents($list, json_encode(['CONSTRUYE_M1_L1.3' => '../CONSTRUYE_M1_L1.3']));
    $play()->assertNotFound();

    file_put_contents($list, json_encode(['CONSTRUYE_M1_L1.3' => str_repeat('b', 32)]));
    $play()->assertOk()->assertJsonPath('data.url', '/video/'.str_repeat('b', 32).'.mp4');
});
