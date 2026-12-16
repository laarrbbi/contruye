<?php

namespace App\Console\Commands;

use App\Services\PaymentMethods;
use Illuminate\Console\Command;

/**
 * The deploy gate: fails when a secret is blank or a setting is not the one
 * production needs.
 *
 * A blank webhook secret does not disable a payment provider — it makes its
 * signature check pass for anything, because HMAC with an empty key is a value
 * anyone can compute. The services now refuse a blank secret at runtime; this
 * command is how a deploy finds out BEFORE going live.
 *
 * A gateway the owner has not signed up for yet is switched off explicitly
 * (STRIPE_ENABLED=false). Blank keys are not "off".
 *
 *   php artisan app:check-secrets            # report
 *   php artisan app:check-secrets --strict   # non-zero exit for CI / deploy
 */
class CheckProductionSecrets extends Command
{
    protected $signature = 'app:check-secrets {--strict}';

    protected $description = 'Verify that no security-critical secret is blank and production settings are live';

    /** @var array<string, string> config key => what breaks when it is blank */
    private const ALWAYS = [
        'services.bunny.token_key' => 'Lesson videos cannot be signed — playback returns 503.',
        'services.bunny.library_id' => 'Lesson videos cannot be resolved — playback returns 503.',
        'app.key' => 'Sessions and encrypted cookies are not secure.',
    ];

    private const STRIPE = [
        'services.stripe.webhook_secret' => 'Stripe webhook signatures cannot be verified — the endpoint refuses every call.',
        'services.stripe.secret' => 'Stripe checkouts cannot be created.',
    ];

    private const ASSISTANT = [
        'assistant.anthropic.api_key' => 'Nicolás is switched on (ASSISTANT_ENABLED) without a key: it answers no one.',
    ];

    /** Mailer => the credentials it cannot send without. */
    private const MAIL_SECRETS = [
        'smtp' => [
            'mail.mailers.smtp.username' => 'The mail provider refuses to send without it: no e-mail leaves.',
            'mail.mailers.smtp.password' => 'The mail provider refuses to send without it: no e-mail leaves.',
        ],
        'ses' => [
            'services.ses.key' => 'Amazon SES refuses to send without it: no e-mail leaves.',
            'services.ses.secret' => 'Amazon SES refuses to send without it: no e-mail leaves.',
        ],
        'postmark' => ['services.postmark.key' => 'Postmark refuses to send without it: no e-mail leaves.'],
        'resend' => ['services.resend.key' => 'Resend refuses to send without it: no e-mail leaves.'],
    ];

    /** Hosts that only ever answer on a developer's machine. */
    private const LOCAL_HOSTS = ['localhost', '127.0.0.1', '::1', 'mailpit', 'mailhog', 'mailcatcher'];

    public function handle(): int
    {
        $blank = $this->blankSecrets();
        $settings = $this->productionProblems();

        if ($blank === [] && $settings === []) {
            $this->info('All security-critical secrets are set.');
            $this->info('Production settings are live.');
            $this->line('Checkout methods offered: '.implode(', ', PaymentMethods::available()));

            return self::SUCCESS;
        }

        if ($blank !== []) {
            $this->warn(count($blank).' secret(s) are blank:');
            $this->table(['Config key', 'Consequence'], $blank);
        }

        if ($settings !== []) {
            $this->warn(count($settings).' setting(s) are not production-ready:');
            $this->table(['Setting', 'Problem'], $settings);
        }

        if ($this->option('strict')) {
            $this->error('Refusing to pass: fix these before serving traffic.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function blankSecrets(): array
    {
        $required = self::ALWAYS
            + (PaymentMethods::stripeEnabled() ? self::STRIPE : [])
            + (config('assistant.enabled') ? self::ASSISTANT : [])
            + $this->databaseSecrets()
            + (self::MAIL_SECRETS[config('mail.default')] ?? []);

        $blank = [];

        foreach ($required as $key => $consequence) {
            if (trim((string) self::resolved($key)) === '') {
                $blank[] = [$key, $consequence];
            }
        }

        return $blank;
    }

    /**
     * Settings that are fine on a laptop and wrong on the live site. Each one
     * is a way to take money without noticing something is off.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function productionProblems(): array
    {
        $problems = [];

        if (config('app.env') !== 'production') {
            $problems[] = ['APP_ENV', 'Is "'.config('app.env').'", not "production".'];
        }

        if (config('app.debug')) {
            $problems[] = ['APP_DEBUG', 'Is on: an error page would show the stack trace and environment to any visitor.'];
        }

        if (! config('session.secure')) {
            $problems[] = ['SESSION_SECURE_COOKIE', 'Is off: the session cookie would also travel over plain HTTP.'];
        }

        foreach (['app.url' => 'APP_URL', 'app.frontend_url' => 'FRONTEND_URL'] as $key => $name) {
            $url = (string) config($key);

            if (! str_starts_with($url, 'https://')) {
                $problems[] = [$name, 'Is not an https:// URL: payment return links and invoice links would be insecure.'];
            } elseif (self::placeholderHost((string) parse_url($url, PHP_URL_HOST))) {
                $problems[] = [$name, 'Is the example domain of the settings template: every link in an e-mail, an invoice or a payment would point there.'];
            }
        }

        if (config('session.domain') !== null && self::placeholderHost((string) config('session.domain'))) {
            $problems[] = ['SESSION_DOMAIN', 'Is the example domain of the settings template: the browser would refuse the session cookie and nobody could sign in.'];
        }

        if (in_array(config('mail.default'), ['log', 'array', null, ''], true)) {
            $problems[] = ['MAIL_MAILER', 'Is "'.config('mail.default').'": confirmations, invoices and password resets would never leave the server.'];
        }

        if (config('mail.default') === 'smtp') {
            $host = strtolower(trim((string) self::resolved('mail.mailers.smtp.host')));

            if ($host === '' || in_array($host, self::LOCAL_HOSTS, true) || self::placeholderHost($host)) {
                $problems[] = ['MAIL_HOST', ($host === '' ? 'Is blank' : 'Is "'.$host.'", which is not a mail provider').': no e-mail would leave the server.'];
            }
        }

        $from = strtolower(trim((string) config('mail.from.address')));

        if ($from === '' || ! str_contains($from, '@') || self::placeholderHost(substr($from, strrpos($from, '@') + 1))) {
            $problems[] = ['MAIL_FROM_ADDRESS', 'Is "'.$from.'": the e-mails would come from an address that is not the academy\'s, and bounce or land in spam.'];
        }

        if (in_array(config('cache.default'), ['array', 'null'], true)) {
            $problems[] = ['CACHE_STORE', 'Is "'.config('cache.default').'": every request starts with an empty cache, so no request limit ever trips (sign-in attempts, the newsletter, every per-route limit).'];
        }

        if (in_array(config('queue.default'), ['sync', 'null'], true)) {
            $problems[] = ['QUEUE_CONNECTION', 'Is "'.config('queue.default').'": payment events and e-mails would run inside the request (or never), and a mail server error would fail a sign-up or a payment webhook.'];
        }

        if (config('session.driver') !== 'database') {
            $problems[] = ['SESSION_DRIVER', 'Is "'.config('session.driver').'", not "database": the two-devices rule and the account\'s list of devices need the sessions table.'];
        }

        if (PaymentMethods::available() === []) {
            $problems[] = ['Checkout', 'No payment method is configured: nobody can buy. Fill the bank transfer details at least.'];
        }

        if (PaymentMethods::stripeEnabled()) {
            $secret = (string) config('services.stripe.secret');

            if (str_starts_with($secret, 'sk_test_') || str_starts_with($secret, 'rk_test_')) {
                $problems[] = ['STRIPE_SECRET', 'Is a test-mode key.'];
            }
        }

        return $problems;
    }

    /**
     * The default connection's password, when it is a database server's: a
     * blank one is an account anyone on the machine can use.
     *
     * @return array<string, string>
     */
    private function databaseSecrets(): array
    {
        $connection = (string) config('database.default');

        if (! in_array(config("database.connections.{$connection}.driver"), ['mysql', 'mariadb', 'pgsql', 'sqlsrv'], true)) {
            return [];
        }

        return ["database.connections.{$connection}.password" => 'The database account has no password (DB_PASSWORD).'];
    }

    /**
     * A config value, or the part of its connection's URL that sets it
     * (MAIL_URL, DB_URL): Laravel reads the URL over the separate settings.
     */
    private static function resolved(string $key): mixed
    {
        if (preg_match('/^(mail\.mailers\.smtp|database\.connections\.[^.]+)\.(host|username|password)$/', $key, $match) === 1) {
            $url = trim((string) config($match[1].'.url'));
            $part = parse_url($url, ['host' => PHP_URL_HOST, 'username' => PHP_URL_USER, 'password' => PHP_URL_PASS][$match[2]]);

            if ($url !== '' && is_string($part) && $part !== '') {
                return rawurldecode($part);
            }
        }

        return config($key);
    }

    /** The settings template's example domain, or a name reserved for examples and tests (RFC 2606). */
    private static function placeholderHost(string $host): bool
    {
        $host = strtolower(trim(rtrim($host, '.'), '[] '));

        return preg_match('/(^|\.)example\.[a-z]{2,}$/', $host) === 1
            || preg_match('/(^|\.)(example|test|invalid|localhost)$/', $host) === 1;
    }
}
