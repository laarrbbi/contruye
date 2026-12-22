<?php

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\Coupon;
use App\Models\Course;
use App\Models\Module;
use App\Models\Order;
use App\Models\User;
use App\Services\PricingService;
use Database\Seeders\CurriculumV2Seeder;
use Database\Seeders\LaunchCampaignSeeder;
use Database\Seeders\ProvinceSeeder;
use Illuminate\Support\Carbon;

function campaignCourse(): Course
{
    $course = Course::factory()->create([
        'status' => 'published',
        'price_eur' => 900,
        'module_discount_tiers' => null,
    ]);

    Module::factory()->count(10)
        ->sequence(fn ($seq) => ['order' => $seq->index + 1])
        ->create(['course_id' => $course->id, 'price_eur' => 120]);

    return $course->fresh();
}

it('applies a running campaign to the full-access price', function () {
    $course = campaignCourse();
    Campaign::factory()->create(['course_id' => $course->id, 'percent_off' => 20]);

    $quote = app(PricingService::class)->quote($course, null, 'full', []);

    expect($quote['total'])->toBe(720) // 900 − 20%
        ->and($quote['campaign_percent'])->toBe(20)
        ->and($quote['campaign_discount'])->toBe(180)
        ->and($quote['campaign']['percent_off'])->toBe(20);
});

it('applies the campaign after the volume tier on a module selection', function () {
    $course = campaignCourse();
    Campaign::factory()->create(['course_id' => $course->id, 'percent_off' => 10]);
    $ids = $course->modules()->orderBy('order')->pluck('id')->all();
    $user = User::factory()->create();

    // 3 modules: 360 → tier 10% = 324 → campaign 10% = 291.60, charged as 292:
    // orders are whole euros, and the rounding is the campaign's, not the buyer's.
    $quote = app(PricingService::class)->quote($course, $user, 'modules', array_slice($ids, 0, 3));

    expect($quote['tier_percent'])->toBe(10)
        ->and($quote['campaign_percent'])->toBe(10)
        ->and($quote['campaign_discount'])->toBe(32)
        ->and($quote['total'])->toBe(292);
});

it('raises the price again the moment the campaign deadline passes', function () {
    $course = campaignCourse();
    $campaign = Campaign::factory()->create([
        'course_id' => $course->id,
        'percent_off' => 20,
        'ends_at' => now()->addHour(),
    ]);
    $pricing = app(PricingService::class);

    expect($pricing->quote($course->fresh(), null, 'full', [])['total'])->toBe(720);

    // Travel past the real deadline — no data is changed, time simply moves on.
    $this->travel(2)->hours();

    $after = $pricing->quote($course->fresh(), null, 'full', []);
    expect($after['total'])->toBe(900)          // genuinely back to full price
        ->and($after['campaign'])->toBeNull()
        ->and($after['campaign_percent'])->toBe(0);

    // And the deadline itself never moved.
    expect($campaign->fresh()->ends_at->timestamp)->toBe($campaign->ends_at->timestamp);
});

it('ignores campaigns that are disabled, expired or not started yet', function () {
    $pricing = app(PricingService::class);

    $disabled = campaignCourse();
    Campaign::factory()->disabled()->create(['course_id' => $disabled->id, 'percent_off' => 50]);
    expect($pricing->quote($disabled->fresh(), null, 'full', [])['total'])->toBe(900);

    $expired = campaignCourse();
    Campaign::factory()->expired()->create(['course_id' => $expired->id, 'percent_off' => 50]);
    expect($pricing->quote($expired->fresh(), null, 'full', [])['total'])->toBe(900);

    $upcoming = campaignCourse();
    Campaign::factory()->upcoming()->create(['course_id' => $upcoming->id, 'percent_off' => 50]);
    expect($pricing->quote($upcoming->fresh(), null, 'full', [])['total'])->toBe(900);
});

it('picks the best running campaign when several overlap', function () {
    $course = campaignCourse();
    Campaign::factory()->create(['course_id' => $course->id, 'percent_off' => 10]);
    Campaign::factory()->create(['course_id' => $course->id, 'percent_off' => 30]);

    $quote = app(PricingService::class)->quote($course->fresh(), null, 'full', []);

    expect($quote['campaign_percent'])->toBe(30)
        ->and($quote['total'])->toBe(630);
});

it('stacks a coupon on top of the campaign without going negative', function () {
    $course = campaignCourse();
    Campaign::factory()->create(['course_id' => $course->id, 'percent_off' => 50]);
    $coupon = Coupon::factory()->create(['percent_off' => 50]);

    $quote = app(PricingService::class)->quote($course->fresh(), null, 'full', [], $coupon);

    // 900 → 450 (campaign) → 225 (coupon)
    expect($quote['campaign_discount'])->toBe(450)
        ->and($quote['coupon_discount'])->toBe(225)
        ->and($quote['total'])->toBe(225)
        ->and($quote['total'])->toBeGreaterThanOrEqual(0);
});

it('charges the campaign price at checkout, matching the quote exactly', function () {
    $course = campaignCourse();
    Campaign::factory()->create(['course_id' => $course->id, 'percent_off' => 25]);
    $user = User::factory()->create();

    $quoted = $this->actingAs($user)->postJson('/api/checkout/quote', [
        'course_id' => $course->id,
        'scope' => 'full',
    ])->assertOk()->json('data.total');

    $charged = $this->actingAs($user)->postJson('/api/checkout', [
        'course_id' => $course->id,
        'scope' => 'full',
        'method' => 'manual_transfer',
    ])->assertCreated()->json('data.order.amount');

    expect($quoted)->toBe(675)
        ->and($charged)->toBe($quoted);

    expect(Order::latest('id')->first()->amount)->toBe(675);
});

it('exposes the real campaign deadline on the public course payload', function () {
    $course = campaignCourse();
    $campaign = Campaign::factory()->create([
        'course_id' => $course->id,
        'percent_off' => 15,
        'label_es' => 'Oferta de lanzamiento',
        'ends_at' => now()->addDays(2),
    ]);

    $response = $this->withHeader('Accept-Language', 'es')
        ->getJson("/api/courses/{$course->slug}")->assertOk();

    expect($response->json('data.campaign.percent_off'))->toBe(15)
        ->and($response->json('data.campaign.label'))->toBe('Oferta de lanzamiento')
        ->and($response->json('data.campaign.ends_at'))->toBe($campaign->ends_at->toISOString());

    // No promotion → no countdown to show.
    $plain = campaignCourse();
    $this->getJson("/api/courses/{$plain->slug}")
        ->assertOk()
        ->assertJsonPath('data.campaign', null);
});

it('keeps a campaign deadline identical across visitors and requests', function () {
    $course = campaignCourse();
    Campaign::factory()->create(['course_id' => $course->id, 'percent_off' => 15]);

    $first = $this->getJson("/api/courses/{$course->slug}")->json('data.campaign.ends_at');

    // A different visitor, later request — the deadline must not restart.
    $this->travel(30)->minutes();
    $second = $this->actingAs(User::factory()->create())
        ->getJson("/api/courses/{$course->slug}")->json('data.campaign.ends_at');

    expect($second)->toBe($first);
});

it('lets an admin manage campaigns and refuses dishonest deadlines', function () {
    $course = campaignCourse();
    $admin = User::factory()->create(['role' => 'admin']);

    // Create
    $id = $this->actingAs($admin)->postJson('/api/admin/campaigns', [
        'course_id' => $course->id,
        'label_es' => 'Oferta de septiembre',
        'label_en' => 'September offer',
        'percent_off' => 20,
        'ends_at' => now()->addDays(5)->toISOString(),
    ])->assertCreated()->assertJsonPath('data.is_running', true)->json('data.id');

    // A deadline in the past is refused — a countdown must be real.
    $this->actingAs($admin)->postJson('/api/admin/campaigns', [
        'course_id' => $course->id,
        'label_es' => 'x', 'label_en' => 'x',
        'percent_off' => 20,
        'ends_at' => now()->subDay()->toISOString(),
    ])->assertUnprocessable()->assertJsonValidationErrors(['ends_at']);

    // No end date at all is refused too.
    $this->actingAs($admin)->postJson('/api/admin/campaigns', [
        'course_id' => $course->id,
        'label_es' => 'x', 'label_en' => 'x',
        'percent_off' => 20,
    ])->assertUnprocessable()->assertJsonValidationErrors(['ends_at']);

    // 100% off is out of range.
    $this->actingAs($admin)->postJson('/api/admin/campaigns', [
        'course_id' => $course->id,
        'label_es' => 'x', 'label_en' => 'x',
        'percent_off' => 100,
        'ends_at' => now()->addDay()->toISOString(),
    ])->assertUnprocessable()->assertJsonValidationErrors(['percent_off']);

    // Update + delete
    $this->actingAs($admin)->putJson("/api/admin/campaigns/{$id}", [
        'course_id' => $course->id,
        'label_es' => 'Oferta de septiembre', 'label_en' => 'September offer',
        'percent_off' => 25,
        'ends_at' => now()->addDays(5)->toISOString(),
        'is_active' => false,
    ])->assertOk()->assertJsonPath('data.percent_off', 25)->assertJsonPath('data.is_running', false);

    $this->actingAs($admin)->deleteJson("/api/admin/campaigns/{$id}")->assertNoContent();
    $this->assertDatabaseCount('campaigns', 0);
});

it('lists the campaigns for the admin, the newest first, saying which one runs', function () {
    $course = campaignCourse();
    $ended = Campaign::factory()->expired()->create(['course_id' => $course->id, 'percent_off' => 20, 'created_at' => now()->subDays(10)]);
    $running = Campaign::factory()->create(['course_id' => $course->id, 'percent_off' => 15]);

    $data = $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/campaigns')->assertOk()->json('data');

    expect(collect($data)->map(fn (array $c) => [$c['id'], $c['percent_off'], $c['is_running'], $c['course']['id']])->all())
        ->toBe([[$running->id, 15, true, $course->id], [$ended->id, 20, false, $course->id]]);
});

it('forbids campaign management for non-admins', function () {
    $course = campaignCourse();
    $student = User::factory()->create();

    $this->actingAs($student)->getJson('/api/admin/campaigns')->assertForbidden();
    $this->actingAs($student)->postJson('/api/admin/campaigns', [
        'course_id' => $course->id,
        'label_es' => 'x', 'label_en' => 'x',
        'percent_off' => 50,
        'ends_at' => now()->addDay()->toISOString(),
    ])->assertForbidden();
});

it('bases the upgrade hint on the discounted full price during a campaign', function () {
    $course = campaignCourse();
    Campaign::factory()->create(['course_id' => $course->id, 'percent_off' => 20]);
    $ids = $course->modules()->orderBy('order')->pluck('id')->all();
    $user = User::factory()->create();

    // 9 modules: 1 080 → tier 20% = 864 → campaign 20% = 691.20, so 691.
    // Full access during the campaign costs 900 − 20% = 720.
    $quote = app(PricingService::class)->quote($course->fresh(), $user, 'modules', array_slice($ids, 0, 9));

    expect($quote['total'])->toBe(691)
        // The top-up is measured against what full access really costs now.
        ->and($quote['upgrade_hint']['price_delta'])->toBe(29)
        ->and($quote['upgrade_hint']['modules_missing'])->toBe(1);
});

it('keeps the campaign deadline stable when two campaigns share the same discount', function () {
    $course = campaignCourse();
    Campaign::factory()->create([
        'course_id' => $course->id, 'percent_off' => 20, 'ends_at' => now()->addDays(5),
    ]);
    $soonest = Campaign::factory()->create([
        'course_id' => $course->id, 'percent_off' => 20, 'ends_at' => now()->addDays(2),
    ]);

    // Deterministic tie-break: soonest deadline wins, identically every call.
    $first = app(PricingService::class)->quote($course->fresh(), null, 'full', [])['campaign'];
    $second = app(PricingService::class)->quote($course->fresh(), null, 'full', [])['campaign'];

    expect($first['ends_at'])->toBe($soonest->ends_at->toISOString())
        ->and($second['ends_at'])->toBe($first['ends_at']);
});

it('rejects a campaign window that could never run', function () {
    $course = campaignCourse();
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)->postJson('/api/admin/campaigns', [
        'course_id' => $course->id,
        'label_es' => 'Invertida', 'label_en' => 'Inverted',
        'percent_off' => 20,
        'starts_at' => now()->addDays(9)->toISOString(),
        'ends_at' => now()->addDays(3)->toISOString(),
    ])->assertUnprocessable()->assertJsonValidationErrors(['starts_at']);
});

it('lets an admin edit a finished campaign without resurrecting the discount', function () {
    $course = campaignCourse();
    $admin = User::factory()->create(['role' => 'admin']);
    $ended = Campaign::factory()->expired()->create(['course_id' => $course->id, 'percent_off' => 20]);

    // Renaming / disabling a past promotion must not require a future end date.
    $this->actingAs($admin)->putJson("/api/admin/campaigns/{$ended->id}", [
        'course_id' => $course->id,
        'label_es' => 'Oferta de primavera (terminada)',
        'label_en' => 'Spring offer (ended)',
        'percent_off' => 20,
        'ends_at' => $ended->ends_at->toISOString(),
        'is_active' => false,
    ])->assertOk()->assertJsonPath('data.is_running', false);

    expect($ended->fresh()->label_es)->toBe('Oferta de primavera (terminada)');

    // Creating a new campaign still demands a real, future deadline.
    $this->actingAs($admin)->postJson('/api/admin/campaigns', [
        'course_id' => $course->id,
        'label_es' => 'x', 'label_en' => 'x',
        'percent_off' => 20,
        'ends_at' => now()->subDay()->toISOString(),
    ])->assertUnprocessable()->assertJsonValidationErrors(['ends_at']);
});

it('shows the campaign price on the public catalog too', function () {
    $course = campaignCourse();
    Campaign::factory()->create(['course_id' => $course->id, 'percent_off' => 20]);

    $card = collect($this->getJson('/api/courses')->assertOk()->json('data'))
        ->firstWhere('id', $course->id);

    expect($card['campaign']['percent_off'])->toBe(20);
});

it('starts a promotion with no English name; English visitors read the Spanish one', function () {
    $course = Course::factory()->create(['status' => 'published', 'price_eur' => 900]);
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)->postJson('/api/admin/campaigns', [
        'course_id' => $course->id,
        'label_es' => 'Oferta de lanzamiento',
        'percent_off' => 20,
        'ends_at' => now()->addDays(3)->toISOString(),
    ])->assertCreated()->assertJsonPath('data.label_en', null);

    $this->withHeader('Accept-Language', 'en')
        ->getJson("/api/courses/{$course->slug}")
        ->assertOk()
        ->assertJsonPath('data.campaign.label', 'Oferta de lanzamiento');
});

it('sells the course at €399 until 30 November at 23:59 in Madrid, €499 after, and never cheaper module by module', function () {
    $this->seed([ProvinceSeeder::class, CurriculumV2Seeder::class, LaunchCampaignSeeder::class]);
    $course = Course::query()->where('slug', 'promocion-inmobiliaria-espana')->firstOrFail();
    $user = User::factory()->create();
    $quote = fn (array $body) => $this->actingAs($user)->postJson('/api/checkout/quote', ['course_id' => $course->id] + $body)->assertOk()->json('data');
    $allModules = ['scope' => 'modules', 'module_ids' => $course->includedModules()->pluck('id')->all()];

    $this->travelTo(Carbon::parse('2026-11-30 23:59:00', 'Europe/Madrid'));
    expect($quote(['scope' => 'full'])['total'])->toBe(399);

    $this->travelTo(Carbon::parse('2026-12-01 00:00:00', 'Europe/Madrid'));
    expect($quote(['scope' => 'full'])['total'])->toBe(499)
        // The 12 modules one by one: 12 × €55 = €660, €528 with the 20 % volume
        // discount; the full course is the better price, so it is what is quoted.
        ->and($quote($allModules))->toMatchArray(['scope' => 'full', 'total' => 499, 'full_price_anchor' => 660]);
});

it('records what a campaign was and what it became, as for a coupon', function () {
    $course = campaignCourse();
    $admin = User::factory()->create(['role' => 'admin']);
    $ends = now()->addDays(5)->startOfSecond();

    $id = $this->actingAs($admin)->postJson('/api/admin/campaigns', [
        'course_id' => $course->id, 'label_es' => 'Oferta de septiembre', 'percent_off' => 10, 'ends_at' => $ends->toISOString(),
    ])->assertCreated()->json('data.id');
    $this->actingAs($admin)->putJson("/api/admin/campaigns/{$id}", [
        'course_id' => $course->id, 'label_es' => 'Oferta de septiembre', 'percent_off' => 50, 'ends_at' => $ends->toISOString(),
    ])->assertOk();
    $this->actingAs($admin)->deleteJson("/api/admin/campaigns/{$id}")->assertNoContent();

    $entries = AuditLog::query()->where('auditable_id', $id)->orderBy('id')->get()->keyBy('action');

    expect($entries['campaign.created']->meta['after'])->toMatchArray(['percent_off' => 10, 'label_es' => 'Oferta de septiembre', 'ends_at' => $ends->toISOString()])
        ->and($entries['campaign.updated']->meta['before']['percent_off'])->toBe(10)
        ->and($entries['campaign.updated']->meta['after']['percent_off'])->toBe(50)
        ->and($entries['campaign.updated']->user_id)->toBe($admin->id)
        ->and($entries['campaign.deleted']->meta['before']['percent_off'])->toBe(50);
});

it('changes no campaign without the entry that records it', function () {
    $course = campaignCourse();
    $admin = User::factory()->create(['role' => 'admin']);
    $campaign = Campaign::factory()->create(['course_id' => $course->id, 'percent_off' => 10]);
    $body = ['course_id' => $course->id, 'label_es' => 'Oferta de otoño', 'ends_at' => now()->addDays(5)->toISOString()];

    // The audit log cannot be written: the change it would record is not made.
    AuditLog::creating(fn () => throw new RuntimeException('The audit log is unavailable.'));

    $this->actingAs($admin)->postJson('/api/admin/campaigns', $body + ['percent_off' => 30])->assertServerError();
    $this->actingAs($admin)->putJson("/api/admin/campaigns/{$campaign->id}", $body + ['percent_off' => 50])->assertServerError();
    $this->actingAs($admin)->deleteJson("/api/admin/campaigns/{$campaign->id}")->assertServerError();

    expect(Campaign::query()->count())->toBe(1)
        ->and($campaign->fresh()->percent_off)->toBe(10);
});

it('records the campaign as it was when it was changed, not as it was first read', function () {
    $course = campaignCourse();
    $admin = User::factory()->create(['role' => 'admin']);
    $campaign = Campaign::factory()->create(['course_id' => $course->id, 'percent_off' => 10]);
    // Another admin's change commits between this request's first read and its write.
    changeRowOnFirstRead($campaign, ['percent_off' => 25]);

    $this->actingAs($admin)->putJson("/api/admin/campaigns/{$campaign->id}", [
        'course_id' => $course->id, 'label_es' => 'Oferta de otoño', 'percent_off' => 50, 'ends_at' => now()->addDays(5)->toISOString(),
    ])->assertOk();

    $entry = AuditLog::query()->where('action', 'campaign.updated')->sole();

    expect($entry->meta['before']['percent_off'])->toBe(25)
        ->and($entry->meta['after']['percent_off'])->toBe(50);
});
