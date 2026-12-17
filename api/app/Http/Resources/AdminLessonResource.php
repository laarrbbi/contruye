<?php

namespace App\Http\Resources;

use App\Support\ContentValidation;
use App\Support\Course\CourseTranslation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin representation of a lesson: all raw fields.
 */
class AdminLessonResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'module_id' => $this->module_id,
            'order' => $this->order,
            // «1.3» in the instructor's package: such a lesson cannot be moved or deleted.
            'number' => $this->number,
            ...$this->resource->only(array_merge(...array_map(
                fn (string $locale) => ["title_{$locale}", "content_{$locale}"],
                config('locales.supported'),
            ))),
            // The languages whose texts come from the translation files (read here, corrected there).
            'locales_from_files' => $this->number !== null ? CourseTranslation::available() : [],
            'bunny_video_id' => $this->bunny_video_id,
            // Other languages' versions of the video, by locale; empty object when none.
            'bunny_video_ids' => (object) ($this->bunny_video_ids ?? []),
            'duration_seconds' => $this->duration_seconds,
            'is_free_preview' => $this->is_free_preview,
            // Each bullet carries its own admin-only "A VALIDER" state.
            'key_points' => ContentValidation::annotate($this->key_points_es ?? []),
            'attachments' => $this->attachments,
        ];
    }
}
