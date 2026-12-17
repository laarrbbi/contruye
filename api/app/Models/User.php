<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'role',
        'locale',
        'province_id',
        'billing_name',
        'billing_nif',
        'billing_address',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'offer_emails_opted_out_at' => 'datetime',
        ];
    }

    /**
     * An e-mail as it is stored and looked up: in lower case. MySQL compares
     * «Ana@x.es» and «ana@x.es» as one, SQLite (the preview) did not: one
     * account could be opened twice, and the sign-in found neither.
     */
    public static function normalizeEmail(string $email): string
    {
        return Str::lower(trim($email));
    }

    /** Every e-mail written to an account is the normalised one. */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null ? null : self::normalizeEmail($value));
    }

    /**
     * Send a queued, localized password reset notification that points
     * at the SPA reset page instead of a backend route.
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(
            (new ResetPasswordNotification($token))->locale($this->locale ?: config('locales.default'))
        );
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Where the learner is building — used to default every partner list to
     * the providers that actually operate there.
     */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function lessonProgress(): HasMany
    {
        return $this->hasMany(LessonProgress::class);
    }

    /**
     * Any active access to the course — full or at least one module.
     */
    public function isEnrolledIn(Course $course): bool
    {
        return $this->activeEnrollmentsFor($course)->exists();
    }

    /**
     * The student can watch every module of the course: they bought it
     * whole (an enrollment with module_id NULL) or module by module until
     * they own them all. The one definition the course page, the dashboard,
     * the player and checkout share — an à-la-carte completer used to be
     * offered the full course again at full price. The course's modules are
     * its included ones: Financials, the extra, is not part of it.
     */
    public function hasFullAccessTo(Course $course): bool
    {
        if ($this->activeEnrollmentsFor($course)->whereNull('module_id')->exists()) {
            return true;
        }

        $moduleCount = $course->includedModules()->count();

        return $moduleCount > 0 && $this->ownedModuleCount($course) >= $moduleCount;
    }

    /** Distinct included modules of the course held through an active per-module enrollment. */
    private function ownedModuleCount(Course $course): int
    {
        return $this->activeEnrollmentsFor($course)
            ->whereNotNull('module_id')
            ->whereIn('module_id', $course->includedModules()->select('id'))
            ->distinct()
            ->count('module_id');
    }

    /** Curated checklist steps this user has ticked off. */
    public function checkedChecklistItems(): BelongsToMany
    {
        return $this->belongsToMany(ChecklistItem::class, 'checklist_item_user')->withTimestamps();
    }

    public function hasAccessToModule(Module $module): bool
    {
        // Financials is the extra: only its own purchase opens it, never the whole course.
        if ($module->isFinancials()) {
            return $this->activeEnrollmentsFor($module->course)->where('module_id', $module->id)->exists();
        }

        return $this->activeEnrollmentsFor($module->course)
            ->where(fn ($q) => $q->whereNull('module_id')->orWhere('module_id', $module->id))
            ->exists();
    }

    /**
     * Ids of the course's modules this user can watch.
     *
     * @return Collection<int, int>
     */
    public function accessibleModuleIds(Course $course): Collection
    {
        $bought = $this->activeEnrollmentsFor($course)->whereNotNull('module_id')->pluck('module_id');

        if ($this->activeEnrollmentsFor($course)->whereNull('module_id')->exists()) {
            // The whole course, plus Financials when the extra was bought too.
            return $course->includedModules()->pluck('id')->merge($bought)->unique()->values();
        }

        return $bought;
    }

    private function activeEnrollmentsFor(Course $course)
    {
        return $this->enrollments()
            ->where('course_id', $course->id)
            ->active();
    }
}
