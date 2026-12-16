<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lesson extends Model
{
    use HasFactory, HasLocalizedAttributes;

    protected $fillable = [
        'module_id',
        'order',
        'number',
        'title_es',
        'title_en',

        'title_fr',

        'title_ar',

        'title_ru',

        'title_uk',
        'bunny_video_id',
        'bunny_video_ids',
        'duration_seconds',
        'is_free_preview',
        'content_es',
        'content_en',

        'content_fr',

        'content_ar',

        'content_ru',

        'content_uk',
        'key_points_es',
        'key_points_en',

        'key_points_fr',

        'key_points_ar',

        'key_points_ru',

        'key_points_uk',
        'is_reflex_sheet',
        'attachments',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'duration_seconds' => 'integer',
            'is_free_preview' => 'boolean',
            'attachments' => 'array',
            'bunny_video_ids' => 'array',
            'key_points_es' => 'array',
            'key_points_en' => 'array',
            'key_points_fr' => 'array',
            'key_points_ar' => 'array',
            'key_points_ru' => 'array',
            'key_points_uk' => 'array',
            'is_reflex_sheet' => 'boolean',
        ];
    }

    /**
     * The video a student watching in $locale gets: the lesson's own video in
     * that language when it has one, the authored (Spanish) video otherwise.
     *
     * @return array{id: string, locale: string}|null
     */
    public function videoFor(string $locale): ?array
    {
        $own = $this->bunny_video_ids[$locale] ?? null;
        if (filled($own)) {
            return ['id' => (string) $own, 'locale' => $locale];
        }

        return filled($this->bunny_video_id)
            ? ['id' => (string) $this->bunny_video_id, 'locale' => (string) config('locales.default')]
            : null;
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    /**
     * The lesson is one of the instructor's package: `number` is its «1.3»
     * there, which no admin action changes.
     */
    public function isFromPackage(): bool
    {
        return $this->number !== null;
    }

    public function progress(): HasMany
    {
        return $this->hasMany(LessonProgress::class);
    }

    public function contentBlocks(): HasMany
    {
        return $this->hasMany(ContentBlock::class)->orderBy('order');
    }

    /** @return list<string> */
    public function localizedKeyPoints(?string $locale = null): array
    {
        return array_values($this->localizedArray('key_points', $locale));
    }

    public function localizedContent(?string $locale = null): ?string
    {
        return $this->localizedValue('content', $locale);
    }

    public function localizedTitle(?string $locale = null): string
    {
        return (string) $this->localizedValue('title', $locale);
    }
}
