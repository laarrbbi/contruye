<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Module extends Model
{
    use HasFactory, HasLocalizedAttributes;

    protected $fillable = [
        'course_id',
        'order',
        'number',
        'kind',
        'title_es',
        'title_en',

        'title_fr',

        'title_ar',

        'title_ru',

        'title_uk',
        'description_es',
        'description_en',

        'description_fr',

        'description_ar',

        'description_ru',

        'description_uk',
        'price_eur',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'number' => 'integer',
            'price_eur' => 'integer',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(ChecklistItem::class)->orderBy('order');
    }

    public function contentBlocks(): HasMany
    {
        return $this->hasMany(ContentBlock::class)->orderBy('order');
    }

    public function localizedDescription(?string $locale = null): ?string
    {
        return $this->localizedValue('description', $locale);
    }

    public function partners(): BelongsToMany
    {
        return $this->belongsToMany(Partner::class)
            ->withPivot(['order', 'note_es', 'note_en', 'note_fr', 'note_ar', 'note_ru', 'note_uk'])
            ->withTimestamps()
            ->orderBy('module_partner.order');
    }

    public function quiz(): HasOne
    {
        return $this->hasOne(Quiz::class);
    }

    /** The professional template: an extra sold on its own, in no plan of the course. */
    public const KIND_FINANCIALS = 'financials';

    /** Financials' number in the package (modulos/13_…); the phases are 1 to 12. */
    public const FINANCIALS_NUMBER = 13;

    public function isFinancials(): bool
    {
        return $this->kind === self::KIND_FINANCIALS;
    }

    /**
     * The module is one of the instructor's package (`number` is its place
     * there, which no admin action changes): its lessons, their order and
     * its place in the course are the package's.
     */
    public function isFromPackage(): bool
    {
        return $this->number !== null;
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('order');
    }

    public function localizedTitle(?string $locale = null): string
    {
        return (string) $this->localizedValue('title', $locale);
    }
}
