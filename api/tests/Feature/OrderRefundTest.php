<?php

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Module;
use App\Models\Order;
use App\Models\OrderModule;
use App\Models\User;

/*
 * C68: a refund closes the access its order opened, and only that. What the
 * buyer paid for again in another order stays open; a new purchase opens again
 * what a refund closed; the owner records a refund given by hand.
 */

/** A paid order, settled the way every payment settles (markPaidAndEnroll). */
function settledOrder(User $student, Course $course, string $scope, array $modules = [], string $method = 'manual_transfer'): Order
{
    $order = Order::factory()->create([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'amount' => 120,
        'currency' => 'EUR',
        'method' => $method,
        'scope' => $scope,
        'status' => 'awaiting_review',
    ]);

    foreach ($modules as $module) {
        OrderModule::query()->create(['order_id' => $order->id, 'module_id' => $module->id, 'unit_price' => 120]);
    }

    expect($order->markPaidAndEnroll())->toBeTrue();

    return $order->fresh();
}

it('passes an access another paid order also paid for to that order, and closes it with the last one', function () {
    $student = User::factory()->create();
    $course = Course::factory()->create(['status' => 'published']);
    $module = Module::factory()->create(['course_id' => $course->id, 'order' => 1]);

    // Two orders for the same module, both paid: the first holds the access.
    $first = settledOrder($student, $course, 'modules', [$module]);
    $second = settledOrder($student, $course, 'modules', [$module]);

    expect(Enrollment::query()->where('user_id', $student->id)->count())->toBe(1);

    expect($first->markRefunded(12000))->toBeTrue();

    $enrollment = Enrollment::query()->where('user_id', $student->id)->sole();
    expect($enrollment->order_id)->toBe($second->id)
        ->and($enrollment->isActive())->toBeTrue()
        ->and($student->hasAccessToModule($module))->toBeTrue();

    expect($second->markRefunded(12000))->toBeTrue();

    expect($student->hasAccessToModule($module))->toBeFalse()
        ->and($enrollment->fresh()->isActive())->toBeFalse();
});

it('opens again, with a new purchase, the access a refund closed', function () {
    $student = User::factory()->create();
    $course = Course::factory()->create(['status' => 'published']);
    Module::factory()->create(['course_id' => $course->id, 'order' => 1]);

    $refunded = settledOrder($student, $course, 'full');
    $refunded->markRefunded(12000);

    expect($student->isEnrolledIn($course))->toBeFalse();

    $again = settledOrder($student, $course, 'full');

    $enrollment = Enrollment::query()->where('user_id', $student->id)->sole();
    expect($student->isEnrolledIn($course))->toBeTrue()
        ->and($enrollment->order_id)->toBe($again->id)
        ->and($enrollment->expires_at)->toBeNull();

    // Settling the refunded order again does nothing.
    expect($refunded->fresh()->markPaidAndEnroll())->toBeFalse()
        ->and($refunded->fresh()->status)->toBe('refunded');
});

it('closes the professional template and leaves the course when the extra is refunded', function () {
    $student = User::factory()->create();
    $course = Course::factory()->create(['status' => 'published']);
    Module::factory()->create(['course_id' => $course->id, 'order' => 1]);
    $financials = Module::factory()->create(['course_id' => $course->id, 'order' => 2, 'kind' => Module::KIND_FINANCIALS]);

    settledOrder($student, $course, 'full');
    $extra = settledOrder($student, $course, 'modules', [$financials]);

    expect($student->hasAccessToModule($financials))->toBeTrue();

    $extra->markRefunded(12000);

    expect($student->hasAccessToModule($financials))->toBeFalse()
        ->and($student->hasFullAccessTo($course))->toBeTrue();
});

it('lets an admin record a refund given by hand, which closes the access', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create();
    $course = Course::factory()->create(['status' => 'published']);
    Module::factory()->create(['course_id' => $course->id, 'order' => 1]);
    $order = settledOrder($student, $course, 'full');

    $this->actingAs($student)
        ->postJson("/api/admin/orders/{$order->id}/refund", ['reason' => 'Devuelto'])
        ->assertForbidden();

    $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/refund", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason']);

    $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/refund", ['reason' => 'Devuelto por transferencia el 3/1'])
        ->assertOk()
        ->assertJsonPath('data.status', 'refunded')
        ->assertJsonPath('data.refunded_c', 12000)
        ->assertJsonPath('data.admin_note', 'Devuelto por transferencia el 3/1');

    expect($student->isEnrolledIn($course))->toBeFalse();

    $entry = AuditLog::query()->where('action', 'order.refunded')->sole();
    expect($entry->user_id)->toBe($admin->id)
        ->and($entry->meta)->toMatchArray(['source' => 'admin', 'reason' => 'Devuelto por transferencia el 3/1']);

    // Once refunded: no second refund, and no access granted on it again.
    $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/refund", ['reason' => 'Otra vez'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Only paid orders can be refunded.');
    $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/grant")
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This order was refunded.');

    expect($student->isEnrolledIn($course))->toBeFalse()
        ->and(AuditLog::query()->where('action', 'order.refunded')->count())->toBe(1);
});

it('refunds only a paid order', function (string $status) {
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->create(['status' => $status]);

    $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/refund", ['reason' => 'Devuelto'])
        ->assertUnprocessable();

    expect($order->fresh()->status)->toBe($status);
})->with(['pending', 'awaiting_review', 'failed']);
