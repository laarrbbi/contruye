<?php

use App\Models\Campaign;
use App\Models\Coupon;
use App\Models\Course;
use App\Models\Invoice;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\NewsPost;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Partner;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/*
 * The admin API behind its gate, route by route as the router has them: one
 * added tomorrow is checked with no list to keep up to date.
 */

/** One record for each parameter an admin route binds, by the parameter's name. */
function adminRouteRecords(): array
{
    $course = Course::factory()->create(['status' => 'published']);
    $module = Module::factory()->create(['course_id' => $course->id, 'order' => 1, 'number' => 1]);
    $student = User::factory()->create();
    $order = Order::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'status' => 'paid', 'paid_at' => now()]);

    return [
        'course' => $course->id,
        'module' => $module->id,
        'lesson' => Lesson::factory()->create(['module_id' => $module->id, 'order' => 1])->id,
        'coupon' => Coupon::factory()->create()->id,
        'campaign' => Campaign::factory()->create(['course_id' => $course->id])->id,
        'partner' => Partner::factory()->create()->id,
        'company' => company()->id,
        'offer' => Offer::query()->value('id'),
        'order' => $order->id,
        'invoice' => Invoice::factory()->create(['order_id' => $order->id])->id,
        'review' => Review::factory()->create(['user_id' => $student->id, 'course_id' => $course->id])->id,
        'post' => NewsPost::query()->create(['slug' => 'pieza', 'title_es' => 'Pieza', 'is_published' => false])->id,
        'user' => $student->id,
    ];
}

it('refuses every admin route the router has to a guest and to a student, whatever record it names', function () {
    $ids = adminRouteRecords();
    $requests = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/admin/'))
        ->flatMap(function ($route) use ($ids) {
            $uri = preg_replace_callback('/\{(\w+)\??\}/', function (array $m) use ($ids, $route) {
                expect(array_key_exists($m[1], $ids))->toBeTrue("No record for {$m[1]} in {$route->uri()}");

                return (string) $ids[$m[1]];
            }, $route->uri());

            return collect($route->methods())->reject(fn ($method) => $method === 'HEAD')->map(fn ($method) => [$method, '/'.$uri]);
        });

    // The whole admin API, not a list kept by hand.
    expect($requests->count())->toBeGreaterThan(60);

    foreach ($requests as [$method, $uri]) {
        $this->json($method, $uri)->assertUnauthorized();
    }

    $student = User::factory()->create();
    foreach ($requests as [$method, $uri]) {
        $response = $this->actingAs($student)->json($method, $uri);
        expect($response->status())->toBe(403, "{$method} {$uri} answered a student {$response->status()}");
    }
});
