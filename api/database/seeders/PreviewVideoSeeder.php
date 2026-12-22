<?php

namespace Database\Seeders;

use App\Models\Lesson;
use App\Support\Course\CourseSource;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The Vercel preview only: the lesson films of the course package (curso/4_videos), each on
 * the lesson whose heading its index (videos.json) gives, with its length. A lesson stores
 * the film's name in the package (CONSTRUYE_M1_L1.1); the preview's build copies the films
 * into the site under names drawn for that deploy (deploy/vercel/films.mjs) and
 * PlaybackController hands those out behind the gate. On the real server the videos are on
 * Bunny Stream, set per lesson in the admin.
 */
class PreviewVideoSeeder extends Seeder
{
    public function run(): void
    {
        $placed = 0;
        DB::transaction(function () use (&$placed): void {
            foreach (self::films() as $film) {
                // The lesson of its number in its module of the package, wherever they are shown.
                $number = CourseSource::lessonNumber($film['title']);
                $lesson = $number === null ? null : Lesson::query()
                    ->whereHas('module', fn ($q) => $q->where('kind', 'phase')->where('number', $film['module']))
                    ->where('number', $number)
                    ->first();

                if ($lesson === null) {
                    $this->command?->warn("No lesson «{$film['title']}» in Module {$film['module']}: its film is not placed.");

                    continue;
                }

                $lesson->update(['bunny_video_id' => $film['id'], 'duration_seconds' => $film['seconds']]);
                $placed++;
            }
        });

        $this->command?->info("{$placed} lesson films placed.");
    }

    /**
     * The package's films, as its index lists them: the module, the lesson's title (its
     * heading), the film's name in the package and its length in seconds.
     *
     * @return list<array{module: int, title: string, id: string, seconds: int}>
     */
    public static function films(): array
    {
        $index = json_decode((string) file_get_contents(config('curso.path').'/4_videos/videos.json'), true, flags: JSON_THROW_ON_ERROR);

        return array_map(fn (array $video) => [
            'module' => (int) $video['modulo'],
            'title' => Str::after($video['encabezado'], '## '),
            'id' => pathinfo($video['video'], PATHINFO_FILENAME),
            'seconds' => (int) round($video['duracion_segundos']),
        ], $index['videos']);
    }
}
