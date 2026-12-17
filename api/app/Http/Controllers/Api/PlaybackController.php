<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AuthorizesCourseAccess;
use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Services\BunnyStreamService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlaybackController extends Controller
{
    use AuthorizesCourseAccess;

    /**
     * Signed Bunny embed URL for a lesson.
     *
     * Deliberately not behind auth middleware: the free-preview lessons of a
     * published course are playable by guests, everything else requires an
     * enrolled (or admin) authenticated user — enforced here.
     */
    public function show(Request $request, Lesson $lesson): JsonResponse
    {
        $user = $request->user('sanctum');

        // A preview is the published course's, as its text is
        // (LessonPreviewController): a draft's, or one whose module is gone,
        // goes through the gate like any lesson, where an admin still plays it.
        $lesson->loadMissing('module.course');
        $preview = $lesson->is_free_preview && $lesson->module?->course?->status === 'published';

        if (! $preview) {
            abort_if($user === null, 401);
            $this->authorizeLessonAccess($user, $lesson);
        }

        // The student's language when the lesson has that version, Spanish otherwise.
        $video = $lesson->videoFor(app()->getLocale());
        abort_if($video === null, 404);

        $bunny = filled(config('services.bunny.library_id')) && filled(config('services.bunny.token_key'));
        $files = config('services.video_files.base');

        // Bunny Stream not configured: a film of the preview's, behind the same gate, or nothing.
        // No Retry-After: the server's settings bring it back, not time.
        if (! $bunny && blank($files)) {
            abort(503, __('Video playback is temporarily unavailable. Please try again later.'));
        }

        $file = null;
        if ($bunny) {
            $signed = ['type' => 'embed', ...BunnyStreamService::fromConfig()->signedEmbedUrl($video['id'])];
        } else {
            // The preview's build copies each film into the site under a name drawn for that
            // deploy, which only this answer hands out, with the film's cover and subtitles
            // beside it (<name>.jpg, <name>.vtt); Bunny's player has its own.
            $name = $this->filmName($video['id']);
            $file = fn (string $extension) => rtrim((string) $files, '/').'/'.$name.'.'.$extension;
            $signed = ['type' => 'file', 'url' => $file('mp4'), 'expires_at' => null];
        }

        return response()->json([
            'data' => [
                // 'embed': Bunny's player in an iframe; 'file': a video file.
                'type' => $signed['type'],
                'url' => $signed['url'],
                'expires_at' => $signed['expires_at'],
                // The language the video is spoken in, for the player to say when it is not the student's.
                'locale' => $video['locale'],
                // Shown as an overlay by the player to discourage screen recording.
                'watermark' => $user?->email,
                'poster' => $file ? $file('jpg') : null,
                'captions' => $file ? $file('vtt') : null,
            ],
        ]);
    }

    /**
     * The name this deploy gave a film in the site: the list the preview's build writes, the
     * film's name in the package => its name in the site (deploy/vercel/films.mjs). Without
     * the list no film plays; a film the list does not name is not in the site.
     */
    private function filmName(string $id): string
    {
        $list = (string) config('services.video_files.names');
        $names = is_file($list) ? json_decode((string) file_get_contents($list), true) : null;
        if (! is_array($names)) {
            abort(503, __('Video playback is temporarily unavailable. Please try again later.'));
        }

        $name = $names[$id] ?? null;
        abort_unless(is_string($name) && preg_match('/^[0-9a-f]{32}$/', $name) === 1, 404);

        return $name;
    }
}
