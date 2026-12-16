<?php

namespace App\Http\Resources;

use App\Support\ContentValidation;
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
            'title_es' => $this->title_es,
            'title_en' => $this->title_en,
            'bunny_video_id' => $this->bunny_video_id,
            // Other languages' versions of the video, by locale; empty object when none.
            'bunny_video_ids' => (object) ($this->bunny_video_ids ?? []),
            'duration_seconds' => $this->duration_seconds,
            'is_free_preview' => $this->is_free_preview,
            'content_es' => $this->content_es,
            'content_en' => $this->content_en,
            'is_reflex_sheet' => (bool) $this->is_reflex_sheet,
            // Each bullet carries its own admin-only "A VALIDER" state.
            'key_points' => ContentValidation::annotate($this->key_points_es ?? []),
            'attachments' => $this->attachments,
        ];
    }
}
