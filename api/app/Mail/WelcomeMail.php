<?php

namespace App\Mail;

use App\Mail\Concerns\RetriesDelivery;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WelcomeMail extends Mailable implements ShouldQueue
{
    use Queueable, RetriesDelivery, SerializesModels;

    public function __construct(public User $user)
    {
        $this->locale($user->locale ?: config('locales.default'));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Welcome to Construye Academy', locale: $this->locale),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.welcome',
            with: ['user' => $this->user],
        );
    }
}
