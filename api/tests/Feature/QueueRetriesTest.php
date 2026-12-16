<?php

use App\Jobs\ProcessPaymentEvent;
use App\Mail\PaymentConfirmedMail;
use App\Mail\WelcomeMail;
use App\Models\Enrollment;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/*
 * A background job that meets a hiccup (the database restarting, the mail server not answering)
 * is tried again later instead of failing at once, and one that has used up its tries is said:
 * in the log, at error, and on the admin dashboard (C80). Stripe has its 200 by then and does not
 * send the event again, so a failed payment event is a buyer who paid and has no access.
 *
 * The worker runs here as `queue:work` alone runs it (one try, no wait): the policy is each job's
 * own, so it holds however the server starts the worker.
 */

beforeEach(function () {
    config(['queue.default' => 'database']);
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00'));
});

/** One pass of the worker over the database queue. */
function workQueueOnce(): void
{
    test()->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0])->assertExitCode(0);
}

/** The job waiting in the queue, if any. */
function waitingJob(): ?object
{
    return DB::table('jobs')->first();
}

/** Stripe's event for a paid checkout of this order. */
function paidSessionEvent(Order $order): array
{
    return [
        'id' => 'evt_c80',
        'type' => 'checkout.session.completed',
        'data' => ['object' => [
            'id' => $order->stripe_session_id,
            'object' => 'checkout.session',
            'amount_total' => $order->amount * 100,
            'currency' => strtolower($order->currency),
            'payment_status' => 'paid',
            'payment_intent' => 'pi_c80',
            'metadata' => ['order_id' => (string) $order->id],
        ]],
    ];
}

function stripeOrderForRetries(): Order
{
    return Order::factory()->create(['method' => 'stripe', 'currency' => 'EUR', 'amount' => 199, 'stripe_session_id' => 'cs_test_c80']);
}

it('tries a payment event again after a database error, and opens access once the database is back', function () {
    $order = stripeOrderForRetries();
    $databaseDown = true;
    Order::updating(function () use (&$databaseDown) {
        if ($databaseDown) {
            throw new RuntimeException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock');
        }
    });

    ProcessPaymentEvent::dispatch('stripe', paidSessionEvent($order));
    workQueueOnce();

    // Back in the queue for ten seconds later, not failed.
    $job = waitingJob();
    expect($order->fresh()->status)->toBe('pending')
        ->and($job->attempts)->toBe(1)
        ->and($job->available_at - now()->getTimestamp())->toBe(10)
        ->and(DB::table('failed_jobs')->count())->toBe(0);

    $databaseDown = false;
    $this->travel(10)->seconds();
    workQueueOnce();

    // Paid and enrolled; what waits now is the buyer's confirmation, queued once.
    expect($order->fresh()->status)->toBe('paid')
        ->and(Enrollment::where('user_id', $order->user_id)->where('course_id', $order->course_id)->exists())->toBeTrue()
        ->and(DB::table('jobs')->pluck('payload')->map(fn (string $payload) => json_decode($payload, true)['displayName'])->all())
        ->toBe([PaymentConfirmedMail::class])
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

it('keeps trying a payment event for six hours, longer between tries, then fails it: said in the log and on the dashboard', function () {
    $dispatchedAt = now();
    $order = stripeOrderForRetries();
    Order::updating(fn () => throw new RuntimeException('SQLSTATE[HY000] [2002] Connection refused'));
    Log::spy();

    ProcessPaymentEvent::dispatch('stripe', paidSessionEvent($order));

    // More tries than a worker's usual few, each after a longer wait; the last wait repeats.
    foreach ([10, 60, 300, 900, 900, 900] as $try => $wait) {
        workQueueOnce();

        $job = waitingJob();
        expect($job)->not->toBeNull()
            ->and($job->attempts)->toBe($try + 1)
            ->and($job->available_at - now()->getTimestamp())->toBe($wait)
            ->and(DB::table('failed_jobs')->count())->toBe(0);

        $this->travelTo(CarbonImmutable::createFromTimestamp($job->available_at));
    }

    // Still tried a second before six hours have passed since it came in...
    $this->travelTo($dispatchedAt->addHours(6)->subSecond());
    workQueueOnce();

    expect(waitingJob()->attempts)->toBe(7)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
    Log::shouldNotHaveReceived('error', ['A background job failed and will not be tried again.', Mockery::any()]);

    // ...and given up at its next turn.
    $this->travelTo(CarbonImmutable::createFromTimestamp(waitingJob()->available_at));
    workQueueOnce();

    expect(waitingJob())->toBeNull()
        ->and(DB::table('failed_jobs')->count())->toBe(1)
        ->and($order->fresh()->status)->toBe('pending');

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message, array $context = []) => $message === 'A background job failed and will not be tried again.'
            && $context['job'] === ProcessPaymentEvent::class
            && $context['connection'] === 'database'
            && Str::isUuid($context['id']))
        ->once();

    $this->actingAs(User::factory()->admin()->create())
        ->getJson('/api/admin/stats')
        ->assertOk()
        ->assertJsonPath('data.failed_jobs', 1);
});

it('tries a mail again when the mail server does not answer, and sends it once it does', function () {
    $tries = 0;
    $delivered = [];
    // The first try meets a server that does not answer; the next one gets through.
    $send = function (SentMessage $message) use (&$tries, &$delivered): void {
        if (++$tries === 1) {
            throw new TransportException('Connection could not be established with host "smtp.example.es:587"');
        }
        $delivered[] = $message->getEnvelope()->getRecipients()[0]->getAddress();
    };
    Mail::extend('flaky', fn () => new class($send) extends AbstractTransport
    {
        public function __construct(private Closure $send)
        {
            parent::__construct();
        }

        protected function doSend(SentMessage $message): void
        {
            ($this->send)($message);
        }

        public function __toString(): string
        {
            return 'flaky://';
        }
    });
    config(['mail.mailers.flaky' => ['transport' => 'flaky'], 'mail.default' => 'flaky']);

    $user = User::factory()->create(['email' => 'ana@example.es']);
    Mail::to($user)->queue(new WelcomeMail($user));
    workQueueOnce();

    $job = waitingJob();
    expect($delivered)->toBe([])
        ->and($job->attempts)->toBe(1)
        ->and($job->available_at - now()->getTimestamp())->toBe(10)
        ->and(DB::table('failed_jobs')->count())->toBe(0);

    $this->travel(10)->seconds();
    workQueueOnce();

    expect($delivered)->toBe(['ana@example.es'])
        ->and($tries)->toBe(2)
        ->and(waitingJob())->toBeNull();
});

it('gives every queued job and mail of the app its own retry policy', function () {
    $queued = collect(File::allFiles(app_path()))
        ->map(fn ($file) => 'App\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname()))
        ->filter(fn (string $class) => class_exists($class) && is_subclass_of($class, ShouldQueue::class) && ! (new ReflectionClass($class))->isAbstract())
        ->values();

    // The six mails, the reset link and the payment event: a new one is added here with its policy.
    expect($queued)->toHaveCount(8);

    foreach ($queued as $class) {
        $reflection = new ReflectionClass($class);
        $tries = $reflection->getDefaultProperties()['tries'] ?? null;

        expect($reflection->hasMethod('backoff'))->toBeTrue("{$class} waits before trying again")
            ->and($reflection->hasMethod('retryUntil') || $tries > 1)->toBeTrue("{$class} is tried more than once");
    }
});
