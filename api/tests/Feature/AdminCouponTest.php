<?php

use App\Models\AuditLog;
use App\Models\Coupon;
use App\Models\Course;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

it('lists coupons for admins', function () {
    $admin = User::factory()->admin()->create();
    Coupon::factory()->count(2)->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/coupons')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('creates a coupon', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/coupons', [
            'code' => 'PROMO_25',
            'percent_off' => 25,
            'max_uses' => 50,
            'expires_at' => now()->addMonth()->toDateString(),
        ])
        ->assertCreated()
        ->assertJsonPath('data.code', 'PROMO_25')
        ->assertJsonPath('data.percent_off', 25)
        ->assertJsonPath('data.uses', 0);

    $this->assertDatabaseHas('coupons', ['code' => 'PROMO_25', 'percent_off' => 25]);
});

it('rejects a duplicate coupon code', function () {
    $admin = User::factory()->admin()->create();
    Coupon::factory()->create(['code' => 'DUP10']);

    $this->actingAs($admin)
        ->postJson('/api/admin/coupons', [
            'code' => 'DUP10',
            'percent_off' => 10,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code']);
});

it('rejects an out-of-range percent_off', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/coupons', [
            'code' => 'TOOBIG',
            'percent_off' => 150,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['percent_off']);
});

it('refuses a coupon form naming every field it got wrong', function () {
    $this->actingAs(User::factory()->admin()->create())->postJson('/api/admin/coupons', [
        'code' => 'NO VALE!',
        'percent_off' => 0,
        'max_uses' => 0,
        'expires_at' => '31/12/2026',
    ])->assertUnprocessable()->assertJsonValidationErrors(['code', 'percent_off', 'max_uses', 'expires_at']);

    expect(Coupon::query()->count())->toBe(0);
});

it('updates a coupon keeping its own code', function () {
    $admin = User::factory()->admin()->create();
    $coupon = Coupon::factory()->create(['code' => 'KEEPME', 'percent_off' => 10]);

    $this->actingAs($admin)
        ->putJson("/api/admin/coupons/{$coupon->id}", [
            'code' => 'KEEPME',
            'percent_off' => 40,
            'max_uses' => null,
            'expires_at' => null,
        ])
        ->assertOk()
        ->assertJsonPath('data.percent_off', 40)
        ->assertJsonPath('data.max_uses', null);

    $this->assertDatabaseHas('coupons', ['id' => $coupon->id, 'percent_off' => 40]);
});

it('deletes a coupon', function () {
    $admin = User::factory()->admin()->create();
    $coupon = Coupon::factory()->create();

    $this->actingAs($admin)
        ->deleteJson("/api/admin/coupons/{$coupon->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('coupons', ['id' => $coupon->id]);
});

it('keeps a coupon valid for the whole of its last day in Madrid', function () {
    $admin = User::factory()->admin()->create();
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'UTC'));

    $this->actingAs($admin)->postJson('/api/admin/coupons', ['code' => 'FINDEANO', 'percent_off' => 10, 'expires_at' => '2026-12-31'])
        ->assertCreated()
        // 23:59:59 in Madrid (UTC+1 in winter).
        ->assertJsonPath('data.expires_at', '2026-12-31T22:59:59.000000Z');
    $this->actingAs($admin)->postJson('/api/admin/coupons', ['code' => 'VERANO', 'percent_off' => 10, 'expires_at' => '2026-07-31'])
        // UTC+2 in summer.
        ->assertJsonPath('data.expires_at', '2026-07-31T21:59:59.000000Z');

    // A day is what the form sends: an instant is not one.
    $this->actingAs($admin)->postJson('/api/admin/coupons', ['code' => 'HORA', 'percent_off' => 10, 'expires_at' => '2026-12-31T10:00:00Z'])
        ->assertJsonValidationErrors('expires_at');

    $course = Course::factory()->create(['price_eur' => 490]);
    $buy = fn () => $this->actingAs(User::factory()->create())
        ->postJson('/api/checkout', ['course_id' => $course->id, 'method' => 'manual_transfer', 'coupon_code' => 'FINDEANO']);

    // The 31st at 01:30 in Madrid, then at 23:59: still valid.
    $this->travelTo(CarbonImmutable::parse('2026-12-31 00:30:00', 'UTC'));
    $buy()->assertCreated();
    $this->travelTo(CarbonImmutable::parse('2026-12-31 22:59:00', 'UTC'));
    $buy()->assertCreated();

    // 1 January at 00:00 in Madrid: over.
    $this->travelTo(CarbonImmutable::parse('2026-12-31 23:00:00', 'UTC'));
    $buy()->assertUnprocessable()->assertJsonValidationErrors('coupon_code');

    $this->travelBack();
});

it('reads the last days stored as UTC midnights as whole days in Madrid', function () {
    $typed = Coupon::factory()->create(['expires_at' => '2026-12-31 00:00:00']);
    $summer = Coupon::factory()->create(['expires_at' => '2026-07-31 00:00:00']);
    $instant = Coupon::factory()->create(['expires_at' => '2026-11-15 10:30:00']);
    $never = Coupon::factory()->create(['expires_at' => null]);

    (require database_path('migrations/2026_12_16_120000_read_coupon_last_days_in_madrid.php'))->up();

    $stored = fn (Coupon $coupon) => DB::table('coupons')->where('id', $coupon->id)->value('expires_at');
    expect($stored($typed))->toBe('2026-12-31 22:59:59')
        ->and($stored($summer))->toBe('2026-07-31 21:59:59')
        // Only a typed day is a midnight: anything else was meant as it is.
        ->and($stored($instant))->toBe('2026-11-15 10:30:00')
        ->and($stored($never))->toBeNull();
});

it('changes no coupon without the entry that records it', function () {
    $admin = User::factory()->admin()->create();
    $coupon = Coupon::factory()->create(['code' => 'KEEPME', 'percent_off' => 10]);
    $body = ['max_uses' => null, 'expires_at' => null];

    // The audit log cannot be written: the change it would record is not made.
    AuditLog::creating(fn () => throw new RuntimeException('The audit log is unavailable.'));

    $this->actingAs($admin)->postJson('/api/admin/coupons', $body + ['code' => 'OTONO_30', 'percent_off' => 30])->assertServerError();
    $this->actingAs($admin)->putJson("/api/admin/coupons/{$coupon->id}", $body + ['code' => 'KEEPME', 'percent_off' => 40])->assertServerError();
    $this->actingAs($admin)->deleteJson("/api/admin/coupons/{$coupon->id}")->assertServerError();

    expect(Coupon::query()->count())->toBe(1)
        ->and($coupon->fresh()->percent_off)->toBe(10);
});

it('records the coupon as it was when it was changed, not as it was first read', function () {
    $admin = User::factory()->admin()->create();
    $coupon = Coupon::factory()->create(['code' => 'KEEPME', 'percent_off' => 10]);
    // Another admin's change commits between this request's first read and its write.
    changeRowOnFirstRead($coupon, ['percent_off' => 25]);

    $this->actingAs($admin)->putJson("/api/admin/coupons/{$coupon->id}", [
        'code' => 'KEEPME', 'percent_off' => 40, 'max_uses' => null, 'expires_at' => null,
    ])->assertOk();

    $entry = AuditLog::query()->where('action', 'coupon.updated')->sole();

    expect($entry->meta['before']['percent_off'])->toBe(25)
        ->and($entry->meta['after']['percent_off'])->toBe(40);
});
