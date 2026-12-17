<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\TranslatedFields;
use App\Models\Lesson;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared by lesson create and update; ordering is managed by the API.
 */
class LessonRequest extends FormRequest
{
    use TranslatedFields;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * Duration is optional in the form, which sends null when the box is left
     * blank. The column is NOT NULL DEFAULT 0, so null becomes 0 here rather
     * than reaching the database — and a lesson already stored at 0 can be
     * edited again, which it could not before.
     */
    protected function prepareForValidation(): void
    {
        if ($this->exists('duration_seconds') && $this->input('duration_seconds') === null) {
            $this->merge(['duration_seconds' => 0]);
        }
        // An emptied field removes that language's video rather than storing "".
        if (is_array($this->input('bunny_video_ids'))) {
            $ids = array_filter(array_map(fn ($id) => is_string($id) ? trim($id) : $id, $this->input('bunny_video_ids')), fn ($id) => filled($id));
            $this->merge(['bunny_video_ids' => $ids === [] ? null : $ids]);
        }
    }

    public function rules(): array
    {
        $lesson = $this->route('lesson');
        $fromPackage = $lesson instanceof Lesson && $lesson->isFromPackage();

        return [
            ...$this->translated('title', ['required', 'string', 'max:255'], ['nullable', 'string', 'max:255'], $fromPackage),
            'bunny_video_id' => ['nullable', 'string', 'max:255'],
            // Keyed by the other supported locales; the authored one is bunny_video_id.
            'bunny_video_ids' => ['nullable', 'array:'.implode(',', array_diff(config('locales.supported'), [config('locales.default')]))],
            'bunny_video_ids.*' => ['string', 'max:255'],
            ...$this->translated('content', ['nullable', 'string', 'max:50000'], ['nullable', 'string', 'max:50000'], $fromPackage),
            'duration_seconds' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'is_free_preview' => ['sometimes', 'boolean'],
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['array'],
            'attachments.*.name' => ['required', 'string', 'max:255'],
            'attachments.*.path' => ['required', 'string', 'max:2048'],
        ];
    }
}
