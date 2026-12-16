<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public, localized representation of a module.
 */
class ModuleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order' => $this->order,
            // Its number in the instructor's package («Módulo 3»); none for a module the admin made.
            'number' => $this->number,
            // A phase of the promotion, or the Financials section.
            'kind' => $this->kind,
            'title' => $this->localizedTitle(),
            'price_eur' => $this->price_eur,
            'is_owned' => $this->whenHas('is_owned', fn ($value) => (bool) $value),
            'lessons' => LessonResource::collection($this->whenLoaded('lessons')),
        ];
    }
}
