<?php

namespace App\Http\Resources;

use App\Support\ContentValidation;
use App\Support\Course\CourseTranslation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin representation of a module: raw fields in every language.
 */
class AdminModuleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'course_id' => $this->course_id,
            'order' => $this->order,
            // Its number in the instructor's package: the package owns such a module's
            // place and lessons, so the admin can neither move nor delete them.
            'number' => $this->number,
            ...$this->resource->only(array_map(fn (string $locale) => "title_{$locale}", config('locales.supported'))),
            // The languages whose texts come from the translation files (read here, corrected there).
            'locales_from_files' => $this->number !== null ? CourseTranslation::available() : [],
            'description_es' => $this->description_es,
            // Admin-only editorial signal: this passage still needs a notary /
            // jurist sign-off. Never sent to students.
            'description_needs_validation' => ContentValidation::flags($this->description_es),
            'blocks' => $this->whenLoaded('contentBlocks', fn () => $this->contentBlocks
                ->map(fn ($block) => [
                    'id' => $block->id,
                    'type' => $block->type,
                    'body_es' => $block->body_es,
                    'needs_validation' => $block->needs_validation,
                ])->values()),
            'price_eur' => $this->price_eur,
            'partners' => $this->whenLoaded('partners', fn () => $this->partners
                ->map(fn ($partner) => [
                    'partner_id' => $partner->id,
                    'name' => $partner->name,
                    'category' => $partner->category,
                    'order' => (int) $partner->pivot->order,
                    ...collect(config('locales.supported'))->mapWithKeys(fn (string $locale) => ["note_{$locale}" => $partner->pivot->getAttribute("note_{$locale}")])->all(),
                ])->values()),
            'lessons' => AdminLessonResource::collection($this->whenLoaded('lessons')),
        ];
    }
}
