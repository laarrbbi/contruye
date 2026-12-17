<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserOffer;
use App\Services\OfferService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The two links of an offer e-mail. Both are signed: the signature is the
 * only thing that says which student the link belongs to.
 *
 * Opening a link changes nothing: a company's mail gateway opens every link of
 * an e-mail before the student reads it, and used to unsubscribe the student
 * and count a click. The offer's page counts the click from the browser that
 * shows it; the unsubscribe page asks, and its button opts out, as does the
 * one-click POST a mail client sends from the List-Unsubscribe header
 * (RFC 8058). Both POSTs are the signed URL itself, and need no form token
 * (bootstrap/app.php).
 */
class OfferLinkController extends Controller
{
    /**
     * Counts the click, from the browser of the offer's page (navigator.
     * sendBeacon, before the page goes on): a script, so that a gateway that
     * only fetches the link counts nothing. From the API's own address, as
     * the page's policy allows scripts from nowhere else.
     */
    private const CLICK_SCRIPT = <<<'JS'
        // Construye Academy: an offer e-mail's button, counted by the browser that opens it.
        if (navigator.sendBeacon) { navigator.sendBeacon(location.href); }

        JS;

    /** GET: the offer's button. A page that goes on to what the offer sells. */
    public function open(UserOffer $moment, OfferService $offers): Response
    {
        $moment->loadMissing('offer.course', 'user');
        $locale = $moment->user->locale ?: config('locales.default');
        app()->setLocale($locale);
        $offer = $moment->offer;

        $target = ($offer === null ? null : $offers->targetUrl($offer, $locale)) ?? (string) config('app.frontend_url');
        // The offer's text keeps its own language and direction: the Spanish it
        // falls back to reads left to right inside an Arabic page.
        $textLang = $offer?->localizedLocale('title') ?? $locale;

        return response()->view('offers.open', [
            'title' => $offer?->localizedTitle() ?: __('See the offer'),
            'textLang' => $textLang,
            'textDir' => in_array($textLang, config('locales.rtl', []), true) ? 'rtl' : 'ltr',
            'ctaLabel' => $offer?->localizedCtaLabel() ?: __('See the offer'),
            'target' => $target,
            'script' => url('/api/offers/click.js'),
        ])->header('X-Robots-Tag', 'noindex');
    }

    /** POST, from the offer's page: the click. */
    public function click(UserOffer $moment): Response
    {
        if ($moment->clicked_at === null) {
            $moment->forceFill(['clicked_at' => now()])->save();
        }

        return response()->noContent();
    }

    /** The offer page's script (CLICK_SCRIPT). */
    public function clickScript(): Response
    {
        return response(self::CLICK_SCRIPT, 200, [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /** GET: the unsubscribe link. The question, whose button opts out. */
    public function confirmUnsubscribe(Request $request, User $user): Response
    {
        app()->setLocale($user->locale ?: config('locales.default'));

        if ($user->offer_emails_opted_out_at !== null) {
            return response()->view('offers.unsubscribed')->header('X-Robots-Tag', 'noindex');
        }

        // The button posts to the signed address that opened the page, as received.
        return response()->view('offers.unsubscribe', ['action' => $request->getRequestUri()])
            ->header('X-Robots-Tag', 'noindex');
    }

    /** POST: no more offers by e-mail. They still show in the student's course. */
    public function unsubscribe(User $user): Response
    {
        if ($user->offer_emails_opted_out_at === null) {
            $user->forceFill(['offer_emails_opted_out_at' => now()])->save();
        }

        app()->setLocale($user->locale ?: config('locales.default'));

        return response()->view('offers.unsubscribed')->header('X-Robots-Tag', 'noindex');
    }
}
