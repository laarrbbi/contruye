<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class NewsletterSubscriber extends Model
{
    public const SOURCES = ['home', 'calculator', 'datacenters', 'assistant'];

    protected $fillable = [
        'email',
        'locale',
        'source',
        'status',
        'token',
        'unsubscribe_token',
        'consent_ip',
        'confirmation_sent_at',
        'confirmed_at',
        'confirmed_ip',
        'unsubscribed_at',
    ];

    /**
     * `token` confirms the address (while it is pending or confirmed: a second
     * click answers the same) and is cleared when its owner leaves;
     * `unsubscribe_token` only unsubscribes, and travels in every newsletter.
     */
    protected $hidden = ['token', 'unsubscribe_token'];

    protected function casts(): array
    {
        return [
            'confirmation_sent_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Each link its own token, from the start.
        static::creating(function (self $subscriber): void {
            $subscriber->token ??= self::newToken();
            $subscriber->unsubscribe_token ??= self::newToken();
        });
    }

    public static function newToken(): string
    {
        return Str::random(64);
    }

    /**
     * The page that confirms or unsubscribes, in the app (the click happens
     * there, not in a mail scanner), each with its own token.
     *
     * @param  'confirm'|'unsubscribe'  $action
     */
    public function link(string $action): string
    {
        $token = $action === 'unsubscribe' ? $this->unsubscribe_token : $this->token;

        return rtrim((string) config('app.frontend_url'), '/').'/newsletter?'.http_build_query(['action' => $action, 'token' => $token]);
    }
}
