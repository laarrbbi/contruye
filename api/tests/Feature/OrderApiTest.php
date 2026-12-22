<?php

use App\Models\Order;
use App\Models\User;

it('requires authentication', function () {
    $this->getJson('/api/orders')->assertUnauthorized();
});

it('lists only the user\'s own orders, newest first', function () {
    $user = User::factory()->create();
    $older = Order::factory()->for($user)->create(['created_at' => now()->subDay()]);
    $newer = Order::factory()->for($user)->create(['created_at' => now()]);
    Order::factory()->create(); // someone else's

    $this->actingAs($user)
        ->getJson('/api/orders')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $newer->id)
        ->assertJsonPath('data.1.id', $older->id);
});

it('shows a manual pending order with payment instructions', function () {
    config([
        'services.manual_payment.iban' => '1234567 89',
        'services.manual_payment.holder' => 'CONSTRUYE ACADEMY SARL',
        'services.manual_payment.bizum_phone' => '00799999000000000000',
    ]);

    $user = User::factory()->create();
    $order = Order::factory()->for($user)->create([
        'method' => 'manual_transfer',
        'status' => 'pending',
        'amount' => 45000,
    ]);

    $this->actingAs($user)
        ->getJson("/api/orders/{$order->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $order->id)
        ->assertJsonPath('data.has_receipt', false)
        ->assertJsonPath('data.payment_instructions.method', 'manual_transfer')
        ->assertJsonPath('data.payment_instructions.amount', 45000)
        ->assertJsonPath('data.payment_instructions.currency', 'EUR')
        ->assertJsonPath('data.payment_instructions.iban', '1234567 89')
        ->assertJsonPath('data.payment_instructions.holder', 'CONSTRUYE ACADEMY SARL')
        ->assertJsonPath('data.payment_instructions.bizum_phone', '00799999000000000000');
});

it('answers someone else\'s order exactly like one that does not exist', function () {
    $order = Order::factory()->create();
    $intruder = User::factory()->create();

    // S4/S9/C37: a 403 here told any account which sequential ids exist.
    $theirs = $this->actingAs($intruder)->getJson("/api/orders/{$order->id}")->assertNotFound();
    $missing = $this->actingAs($intruder)->getJson('/api/orders/999999')->assertNotFound();

    expect($theirs->json())->toBe($missing->json());
});

it('lets an admin view any order', function () {
    $order = Order::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson("/api/orders/{$order->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $order->id);
});

it('omits payment instructions for card orders', function () {
    $user = User::factory()->create();
    $order = Order::factory()->for($user)->stripe()->create();

    $this->actingAs($user)
        ->getJson("/api/orders/{$order->id}")
        ->assertOk()
        ->assertJsonPath('data.method', 'stripe')
        ->assertJsonMissingPath('data.payment_instructions');
});

it('omits payment instructions once a manual order is paid', function () {
    $user = User::factory()->create();
    $order = Order::factory()->for($user)->paid()->create(['method' => 'manual_transfer']);

    $this->actingAs($user)
        ->getJson("/api/orders/{$order->id}")
        ->assertOk()
        ->assertJsonMissingPath('data.payment_instructions');
});

it('keeps the transfer details on an order still to be paid, and drops them once refunded', function (string $status, bool $shown) {
    $student = User::factory()->create();
    $order = Order::factory()->for($student)->create(['method' => 'manual_bizum', 'status' => $status, 'amount' => 290]);

    $response = $this->actingAs($student)->getJson("/api/orders/{$order->id}")->assertOk();

    if ($shown) {
        $response->assertJsonPath('data.payment_instructions.method', 'manual_bizum')
            ->assertJsonPath('data.payment_instructions.amount', 290)
            ->assertJsonPath('data.payment_instructions.reference', 'CONSTRUYE-'.$order->id);
    } else {
        $response->assertJsonMissingPath('data.payment_instructions');
    }
})->with([
    'its receipt waits for review' => ['awaiting_review', true],
    'its receipt was refused' => ['failed', true],
    'its money went back' => ['refunded', false],
]);
