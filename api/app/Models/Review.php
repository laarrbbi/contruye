<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A course review left by a student who actually bought the course.
 *
 * Reviews are written by real buyers only (enforced in the controller) and
 * stay `pending` until an admin approves them — only approved reviews are
 * ever public. There is deliberately no mechanism to author a review on a
 * student's behalf: the public rating must reflect real customers.
 */
class Review extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'course_id',
        'rating',
        'body',
        'status',
        'admin_note',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', 'approved');
    }

    /**
     * Adds `verified_purchase` to each review: its author holds a paid order
     * for the course. One subquery for a whole page of reviews.
     */
    public function scopeWithVerifiedPurchase(Builder $query): Builder
    {
        return $query->addSelect(['verified_purchase' => Order::query()
            ->selectRaw('1')
            ->whereColumn('orders.user_id', 'reviews.user_id')
            ->whereColumn('orders.course_id', 'reviews.course_id')
            ->where('orders.status', 'paid')
            ->limit(1),
        ]);
    }

    /**
     * The «compra verificada» badge says what the orders say: the author paid
     * for the course and was not refunded. A review is written by a student
     * with access, which only a paid order gives; its money given back, the
     * review stays and the badge goes.
     */
    public function isVerifiedPurchase(): bool
    {
        if (array_key_exists('verified_purchase', $this->attributes)) {
            return (bool) $this->attributes['verified_purchase'];
        }

        return Order::query()
            ->where('user_id', $this->user_id)
            ->where('course_id', $this->course_id)
            ->where('status', 'paid')
            ->exists();
    }
}
