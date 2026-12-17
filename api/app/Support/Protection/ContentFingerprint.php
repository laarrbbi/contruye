<?php

namespace App\Support\Protection;

use App\Models\User;

/**
 * An invisible mark of the reader in the course text they are served, so a
 * copy that turns up elsewhere names the account it came from.
 *
 * The mark is the user's id and a 32-bit keyed check, written in characters
 * that take no space and change nothing in the layout (U+2061…U+2063,
 * invisible operators): a start sign, then one character per bit. Without
 * the key nobody can write another account's mark: with a check of 8 bits,
 * the 256 variants of anyone's mark, written into a text, always held one
 * that named them. It goes
 * after the first space of each paragraph, list item and table cell (its
 * heading too), also when it opens in bold or with a link, at a word
 * boundary, so no word is cut, no Arabic letter loses its join and no
 * line breaks differently. It survives copy and paste, which is the point;
 * `php artisan content:trace` reads it back.
 *
 * It is a trace, not a lock: rewriting the text by hand removes it, as
 * nothing on a screen can be kept from being retyped.
 */
final class ContentFingerprint
{
    private const START = "\u{2061}";

    private const ZERO = "\u{2062}";

    private const ONE = "\u{2063}";

    private const ID_BITS = 24;

    private const CHECK_BITS = 32;

    /**
     * A paragraph, list item or table cell, then what comes before the first
     * space of its text: words, the tags of bold, italics and links, which are
     * stepped over, and a glossary term's explanation (GlossaryTermRenderer),
     * out of sight and stepped over whole, so the mark goes among the words a
     * reader sees. Most of the course's paragraphs open in bold
     * («**Objetivo:** …»): read only from a first word in plain text, they
     * went unmarked.
     */
    private const BEFORE_FIRST_SPACE = '/(<(?:p|li|td|th)(?:\s[^>]*+)?>'
        .'(?:<span class="term-tip"[^>]*+><strong>[^<]*+<\/strong><span>[^<]*+<\/span><\/span>'
        .'|<\/?(?:strong|em|b|i|a|span|sup|sub|small|mark|abbr|del|s|u)\b[^>]*+>'
        .'|[^< ])++) /u';

    public static function enabled(): bool
    {
        return (bool) config('protection.fingerprint', true);
    }

    public static function stamp(?string $html, User $user): ?string
    {
        if ($html === null || $html === '' || ! self::enabled()) {
            return $html;
        }

        $mark = self::mark($user->id);

        return (string) preg_replace_callback(
            self::BEFORE_FIRST_SPACE,
            fn (array $m) => $m[1].' '.$mark,
            $html,
        );
    }

    public static function mark(int $userId): string
    {
        $bits = str_pad(decbin($userId & ((1 << self::ID_BITS) - 1)), self::ID_BITS, '0', STR_PAD_LEFT)
            .str_pad(decbin(self::check($userId, self::keys()[0])), self::CHECK_BITS, '0', STR_PAD_LEFT);

        return self::START.strtr($bits, ['0' => self::ZERO, '1' => self::ONE]);
    }

    /**
     * The user ids marked in a piece of text, most frequent first. A mark
     * whose check does not match (damaged, or forged) is ignored. The check
     * is tried with every key a mark may have been made with (keys()), so a
     * copy made before the key changed is still read.
     *
     * @return array<int, int> user id => times found
     */
    public static function trace(string $text): array
    {
        $length = self::ID_BITS + self::CHECK_BITS;
        $pattern = '/'.self::START.'((?:'.self::ZERO.'|'.self::ONE.'){'.$length.'})/u';

        preg_match_all($pattern, $text, $matches);

        $keys = self::keys();
        $checks = [];
        $found = [];
        foreach ($matches[1] as $encoded) {
            $bits = strtr($encoded, [self::ZERO => '0', self::ONE => '1']);
            $id = bindec(substr($bits, 0, self::ID_BITS));
            $check = bindec(substr($bits, self::ID_BITS));

            if (! is_int($id)) {
                continue;
            }

            $checks[$id] ??= array_map(fn (string $key) => self::check($id, $key), $keys);

            if (in_array($check, $checks[$id], true)) {
                $found[$id] = ($found[$id] ?? 0) + 1;
            }
        }

        arsort($found);

        return $found;
    }

    /**
     * The keys of the check: the mark's own (`CONTENT_FINGERPRINT_KEY`), which
     * outlives a change of the application's key, then the application's key
     * and the ones it replaced (`APP_PREVIOUS_KEYS`). New marks are made with
     * the first.
     *
     * @return non-empty-list<string>
     */
    private static function keys(): array
    {
        $keys = array_filter(
            [config('protection.fingerprint_key'), config('app.key'), ...(array) config('app.previous_keys', [])],
            fn (mixed $key) => is_string($key) && $key !== '',
        );

        return array_values(array_unique($keys)) ?: [''];
    }

    private static function check(int $userId, string $key): int
    {
        return unpack('N', hash_hmac('sha256', 'fingerprint:'.$userId, $key, true))[1];
    }
}
