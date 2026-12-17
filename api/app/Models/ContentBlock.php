<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A block of course text that is not a lesson's own: it belongs to a module
 * or to a lesson, exactly one (the schema says so).
 *
 * CONSTRUYE's package gives each module two kinds, cut by CourseSource from
 * the module's file as the instructor wrote it:
 * - `overview` → a section before the lessons, with its own "## " heading:
 *                «Leyes que aplican», «Dónde ir» (and in Financials «De dónde
 *                sale la plantilla», «Mapa de la plantilla»)
 * - `section`  → a section after them: «Resumen del Módulo N», «Partners en
 *                tu provincia»
 *
 * The other four are the tags of the Algerian edition's programme, which the
 * player still shows as Ebni does; no seeder of this package writes them:
 * - `legal`        → the statutory references behind a lesson
 * - `partner_slot` → a provider slot, filled by the real partners attached to
 *                    the module, or a placeholder: contacts are NEVER invented
 * - `expert_tip`   → a practitioner's advice, highlighted
 * - `text`         → plain prose
 */
class ContentBlock extends Model
{
    use HasFactory, HasLocalizedAttributes;

    public const TYPES = ['text', 'legal', 'partner_slot', 'expert_tip', 'overview', 'section'];

    protected $fillable = [
        'module_id',
        'lesson_id',
        'type',
        'order',
        'body_es',
        'body_en',

        'body_fr',

        'body_ar',

        'body_ru',

        'body_uk',
        'partner_category',
        'needs_validation',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'needs_validation' => 'boolean',
        ];
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /** Falls back to Spanish while the English translation is pending. */
    public function localizedBody(?string $locale = null): ?string
    {
        return $this->localizedValue('body', $locale);
    }
}
