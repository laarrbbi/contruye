<?php

use App\Models\Coupon;
use App\Models\Order;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;

/*
 * C86: a transfer / Bizum order nobody pays closes after
 * Order::UNPAID_MANUAL_DAYS without a receipt and gives its coupon use back.
 */

it('closes the transfer and Bizum orders left without a receipt, and frees their coupon', function () {
    $coupon = Coupon::factory()->create(['max_uses' => 3, 'uses' => 3]);
    $old = now()->subDays(Order::UNPAID_MANUAL_DAYS)->subMinute();
    $order = fn (array $attributes) => Order::factory()->create($attributes + ['coupon_id' => $coupon->id, 'status' => 'pending']);

    $transfer = $order(['method' => 'manual_transfer', 'created_at' => $old]);
    $bizum = $order(['method' => 'manual_bizum', 'created_at' => $old]);
    // Not yet: a day short of the limit.
    $recent = $order(['method' => 'manual_transfer', 'created_at' => now()->subDays(Order::UNPAID_MANUAL_DAYS - 1)]);
    // A receipt is waiting for the admin: the buyer has paid.
    $withReceipt = Order::factory()->awaitingReview()->create(['method' => 'manual_transfer', 'coupon_id' => $coupon->id, 'created_at' => $old]);
    // Card orders close with their Stripe session; cash is paid on the spot.
    $card = $order(['method' => 'stripe', 'created_at' => $old]);

    $this->artisan('orders:expire-unpaid')->expectsOutputToContain('2 unpaid transfer or Bizum orders closed.')->assertSuccessful();

    expect($transfer->fresh()->status)->toBe('failed')
        ->and($bizum->fresh()->status)->toBe('failed')
        ->and($recent->fresh()->status)->toBe('pending')
        ->and($withReceipt->fresh()->status)->toBe('awaiting_review')
        ->and($card->fresh()->status)->toBe('pending')
        // Two uses back for the buyers still to come.
        ->and($coupon->fresh()->uses)->toBe(1);

    // A second run changes nothing.
    $this->artisan('orders:expire-unpaid')->expectsOutputToContain('0 unpaid')->assertSuccessful();
    expect($coupon->fresh()->uses)->toBe(1);

    // The buyer who pays after all sends the receipt: the order goes to review
    // and holds its use again.
    $transfer->fresh()->attachReceipt('receipts/late.pdf');
    expect($transfer->fresh()->status)->toBe('awaiting_review')
        ->and($coupon->fresh()->uses)->toBe(2);
});

it('closes every one of them in a run, however many there are', function () {
    // More than a page of a thousand: closing an order takes it out of the
    // selection, which a walk by pages used to turn into skipped orders.
    $row = ['scope' => 'full'] + Order::factory()->create(['method' => 'manual_transfer', 'status' => 'pending'])->only(['user_id', 'course_id', 'amount', 'currency', 'method', 'status']);
    $old = now()->subDays(Order::UNPAID_MANUAL_DAYS + 1);
    collect(range(1, 1200))->chunk(400)->each(fn ($chunk) => DB::table('orders')->insert(
        $chunk->map(fn () => $row + ['created_at' => $old, 'updated_at' => $old])->all()
    ));

    $this->artisan('orders:expire-unpaid')->expectsOutputToContain('1200 unpaid transfer or Bizum orders closed.')->assertSuccessful();

    expect(Order::where('status', 'pending')->count())->toBe(1)
        ->and(Order::where('status', 'failed')->count())->toBe(1200);
});

it('leaves open an order whose receipt arrived while it was being closed', function () {
    $coupon = Coupon::factory()->create(['max_uses' => 1, 'uses' => 1]);
    $order = Order::factory()->create([
        'method' => 'manual_transfer', 'status' => 'pending', 'coupon_id' => $coupon->id,
        'created_at' => now()->subDays(Order::UNPAID_MANUAL_DAYS + 1),
    ]);

    // The command reads the order as pending; the receipt lands before it
    // takes the lock.
    $landed = false;
    Order::retrieved(function (Order $read) use ($order, &$landed): void {
        if (! $landed && $read->id === $order->id) {
            $landed = true;
            Order::query()->whereKey($order->id)->update(['status' => 'awaiting_review', 'receipt_path' => 'receipts/x.pdf']);
        }
    });

    $this->artisan('orders:expire-unpaid')->expectsOutputToContain('0 unpaid')->assertSuccessful();

    expect($landed)->toBeTrue()
        ->and($order->fresh()->status)->toBe('awaiting_review')
        ->and($coupon->fresh()->uses)->toBe(1);
});

it('runs every day', function () {
    $commands = collect(app(Schedule::class)->events())->map(fn ($event) => $event->command ?? '');

    expect($commands->contains(fn (string $command) => str_contains($command, 'orders:expire-unpaid')))->toBeTrue();
});
