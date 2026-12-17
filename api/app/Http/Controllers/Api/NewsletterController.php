<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\NewsletterConfirmMail;
use App\Models\NewsletterSubscriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/**
 * The newsletter's sign-up, with double opt-in. The answer to a sign-up is
 * the same whether the address was new, pending or already confirmed, so the
 * form cannot be used to learn who is subscribed; a confirmation e-mail goes
 * at most once every ten minutes to the same address, so it cannot be used to
 * flood someone's inbox either.
 */
class NewsletterController extends Controller
{
    private const RESEND_AFTER_MINUTES = 10;

    public function subscribe(Request $request): Response
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'locale' => ['sometimes', 'string', Rule::in(config('locales.supported'))],
            'source' => ['sometimes', 'nullable', 'string', Rule::in(NewsletterSubscriber::SOURCES)],
            // A field people never see: a bot that fills every input fills this one.
            'website' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        // Accepted, and the same answer whoever signs up: the page says what
        // comes next in its own words, and the e-mail goes from the queue.
        $accepted = response()->noContent(202);

        if (filled($data['website'] ?? null)) {
            return $accepted;
        }

        $email = mb_strtolower(trim($data['email']));
        $subscriber = NewsletterSubscriber::query()->firstOrNew(['email' => $email]);

        if ($subscriber->status === 'confirmed') {
            return $accepted;
        }

        // A new address, or one that left and asks again: a new confirmation,
        // with a token of its own. The date it left stays on record, and its
        // unsubscribe link, already in its old newsletters, keeps working.
        $newLink = ! $subscriber->exists || $subscriber->status === 'unsubscribed';
        if ($newLink) {
            $subscriber->fill([
                'status' => 'pending',
                'token' => NewsletterSubscriber::newToken(),
                'unsubscribe_token' => $subscriber->unsubscribe_token ?? NewsletterSubscriber::newToken(),
                'confirmed_at' => null,
                'confirmed_ip' => null,
            ]);
        }

        $subscriber->fill([
            'locale' => $data['locale'] ?? app()->getLocale(),
            'source' => $data['source'] ?? $subscriber->source,
            'consent_ip' => $request->ip(),
        ]);

        // A new link is always sent: the last mail's link died with the token
        // it carried. A pending address asking again gets its link once more
        // only after a while, so nobody floods someone else's inbox; only the
        // owner of the inbox can leave and come back (the link to leave is in
        // their mails).
        $due = $newLink
            || $subscriber->confirmation_sent_at === null
            || $subscriber->confirmation_sent_at->lt(now()->subMinutes(self::RESEND_AFTER_MINUTES));

        if ($due) {
            $subscriber->confirmation_sent_at = now();
        }
        $subscriber->save();

        if ($due) {
            Mail::to($subscriber->email)->queue(new NewsletterConfirmMail($subscriber));
        }

        return $accepted;
    }

    /**
     * The confirmation e-mail's link. Only a pending address is confirmed (a
     * confirmed one answers the same, and keeps its consent as it was); the
     * link of an address that left is gone, and an unsubscribe link is not a
     * confirmation link: nobody can sign someone up again who left.
     */
    public function confirm(Request $request): JsonResponse
    {
        $subscriber = $this->byToken($request, 'token');

        if ($subscriber->status === 'pending') {
            $subscriber->update([
                'status' => 'confirmed',
                'confirmed_at' => now(),
                'confirmed_ip' => $request->ip(),
            ]);
        }

        return response()->json(['data' => ['status' => 'confirmed', 'email' => $subscriber->email]]);
    }

    /** Every newsletter's link: it unsubscribes, and the confirmation link dies with it. */
    public function unsubscribe(Request $request): JsonResponse
    {
        $subscriber = $this->byToken($request, 'unsubscribe_token');

        if ($subscriber->status !== 'unsubscribed') {
            $subscriber->update(['status' => 'unsubscribed', 'unsubscribed_at' => now(), 'token' => null]);
        }

        return response()->json(['data' => ['status' => 'unsubscribed', 'email' => $subscriber->email]]);
    }

    /** @param  'token'|'unsubscribe_token'  $column */
    private function byToken(Request $request, string $column): NewsletterSubscriber
    {
        $token = $request->validate(['token' => ['required', 'string', 'size:64']])['token'];

        return NewsletterSubscriber::query()
            ->where($column, $token)
            ->when($column === 'token', fn ($query) => $query->where('status', '!=', 'unsubscribed'))
            ->firstOr(fn () => abort(404, __('This link is not valid any more.')));
    }
}
