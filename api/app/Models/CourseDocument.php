<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A course-level text from the instructor's package: the introduction, the
 * resources list, the annexes. Markdown, kept as delivered.
 */
class CourseDocument extends Model
{
    use HasLocalizedAttributes;

    public const ACCESS = ['enrolled', 'full'];

    /**
     * Whether reading it takes the whole course. Only `enrolled` is open to
     * every student of the course: any other value, a typo or a level the
     * code does not know yet, is read as the strictest one.
     */
    public function needsFullAccess(): bool
    {
        return $this->access !== 'enrolled';
    }

    protected $fillable = [
        'course_id',
        'slug',
        'order',
        'title_es',
        'title_en',

        'title_fr',

        'title_ar',

        'title_ru',

        'title_uk',
        'body_es',
        'body_en',

        'body_fr',

        'body_ar',

        'body_ru',

        'body_uk',
        'access',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function localizedTitle(?string $locale = null): string
    {
        return (string) $this->localizedValue('title', $locale);
    }

    public function localizedBody(?string $locale = null): string
    {
        return (string) $this->localizedValue('body', $locale);
    }
}
