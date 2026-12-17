<?php

use App\Models\Coupon;
use App\Models\Course;
use App\Models\Order;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

/*
 * An e-mail is one account and a coupon code one coupon, however either is
 * typed, on MySQL (whose collation ignores case) and on SQLite, the preview's
 * database (which does not): both are stored in one form and looked up in it.
 */

function caseFormsMigration(): object
{
    return require database_path('migrations/2026_12_17_190000_store_emails_and_coupon_codes_as_they_are_compared.php');
}

/** The migration run on a database of its own whose unique indexes, as SQLite's, tell case apart. */
function caseFormsOnCaseSensitiveDatabase(array $emails, array $codes): array
{
    config(['database.connections.case_forms' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
    DB::purge('case_forms');
    $db = DB::connection('case_forms');
    $db->getSchemaBuilder()->create('users', function (Blueprint $table) {
        $table->id();
        $table->string('email')->unique();
    });
    $db->getSchemaBuilder()->create('coupons', function (Blueprint $table) {
        $table->id();
        $table->string('code')->unique();
    });
    foreach ($emails as $email) {
        $db->table('users')->insert(['email' => $email]);
    }
    foreach ($codes as $code) {
        $db->table('coupons')->insert(['code' => $code]);
    }

    $default = DB::getDefaultConnection();
    DB::setDefaultConnection('case_forms');
    $refused = null;
    try {
        caseFormsMigration()->up();
    } catch (RuntimeException $e) {
        $refused = $e->getMessage();
    } finally {
        DB::setDefaultConnection($default);
    }

    return [
        'refused' => $refused,
        'emails' => $db->table('users')->orderBy('id')->pluck('email')->all(),
        'codes' => $db->table('coupons')->orderBy('id')->pluck('code')->all(),
    ];
}

/**
 * What $act looked $table.$column up by: the values bound to «column = ?» in
 * its queries on that table. MySQL would find the row in any case; this shows
 * the lookup itself is made in the stored form, as SQLite needs it.
 */
function caseFormsLookups(string $table, string $column, Closure $act): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $act();
    } finally {
        DB::disableQueryLog();
    }

    $values = [];
    foreach (DB::getQueryLog() as $query) {
        if (! preg_match('/\bfrom [`"]?'.$table.'[`"]?\s/', $query['query'])) {
            continue;
        }
        $before = explode('?', $query['query']);
        foreach (array_slice($before, 0, -1) as $i => $text) {
            if (preg_match('/[`"]?\b'.$column.'[`"]?\s*=\s*$/', $text)) {
                $values[] = $query['bindings'][$i];
            }
        }
    }

    return array_values(array_unique($values));
}

it('opens one account per e-mail, stored in lower case, and signs it in however it is typed', function () {
    $register = fn (string $email) => $this->postJson('/api/register', [
        'name' => 'Ana Ruiz', 'email' => $email, 'phone' => '612345678',
        'password' => 'password123', 'password_confirmation' => 'password123', 'locale' => 'es',
    ]);

    $register('Ana.Ruiz@Example.ES')->assertCreated()->assertJsonPath('data.email', 'ana.ruiz@example.es');
    expect(User::query()->pluck('email')->all())->toBe(['ana.ruiz@example.es']);

    auth()->guard('web')->logout();
    expect(caseFormsLookups('users', 'email', fn () => $register('ANA.RUIZ@example.es')
        ->assertUnprocessable()->assertJsonValidationErrors('email')))->toBe(['ana.ruiz@example.es']);
    expect(User::query()->count())->toBe(1);

    expect(caseFormsLookups('users', 'email', fn () => $this->postJson('/api/login', ['email' => 'aNa.RuIz@EXAMPLE.es', 'password' => 'password123'])
        ->assertOk()->assertJsonPath('data.email', 'ana.ruiz@example.es')))->toBe(['ana.ruiz@example.es']);
});

it('stores every e-mail written to an account in lower case', function () {
    $user = User::factory()->create(['email' => '  Mixed.Case@Example.ES ']);

    expect($user->email)->toBe('mixed.case@example.es')
        ->and(DB::table('users')->where('id', $user->id)->value('email'))->toBe('mixed.case@example.es');
});

it('sends a reset link to the account an e-mail names in any case, and resets it', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'amina@example.es']);

    expect(caseFormsLookups('users', 'email', fn () => $this->postJson('/api/forgot-password', ['email' => 'Amina@Example.ES'])
        ->assertNoContent(202)))->toBe(['amina@example.es']);
    $token = null;
    Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use (&$token) {
        $token = $notification->token;

        return true;
    });

    expect(caseFormsLookups('users', 'email', fn () => $this->postJson('/api/reset-password', [
        'token' => $token, 'email' => 'AMINA@example.es',
        'password' => 'a-new-password-2026', 'password_confirmation' => 'a-new-password-2026',
    ])->assertNoContent()))->toBe(['amina@example.es']);
    expect(Hash::check('a-new-password-2026', $user->fresh()->password))->toBeTrue();
});

it('changes an account e-mail to its lower case form, and refuses one another account has in another case', function () {
    User::factory()->create(['email' => 'taken@example.es']);
    $user = User::factory()->create(['password' => Hash::make('the-old-password')]);

    expect(caseFormsLookups('users', 'email', fn () => $this->actingAs($user)->putJson('/api/me/email', ['email' => 'TAKEN@Example.es', 'current_password' => 'the-old-password'])
        ->assertUnprocessable()->assertJsonValidationErrors(['email'])))->toBe(['taken@example.es']);

    $this->actingAs($user)->putJson('/api/me/email', ['email' => 'Nuevo@Example.ES', 'current_password' => 'the-old-password'])
        ->assertOk()->assertJsonPath('data.email', 'nuevo@example.es');
    expect(DB::table('users')->where('id', $user->id)->value('email'))->toBe('nuevo@example.es');
});

it('finds the student an admin grants credits to, however the e-mail is typed', function () {
    $student = User::factory()->create(['email' => 'lucia@example.es']);
    $admin = User::factory()->admin()->create();

    expect(caseFormsLookups('users', 'email', fn () => $this->actingAs($admin)
        ->postJson('/api/admin/assistant/credits', ['email' => 'Lucia@Example.ES', 'credits' => 5, 'note' => 'Bienvenida'])
        ->assertCreated()->assertJsonPath('data.user.id', $student->id)))->toBe(['lucia@example.es']);

    expect(caseFormsLookups('users', 'email', fn () => $this->artisan('assistant:credits', ['email' => 'LUCIA@example.es', 'credits' => 10])
        ->assertSuccessful()->run()))->toBe(['lucia@example.es']);
});

it('stores a coupon code in capitals, refuses it again in another case, and applies it however the buyer types it', function () {
    $admin = User::factory()->admin()->create();
    $course = Course::factory()->create(['price_eur' => 1000]);

    $this->actingAs($admin)->postJson('/api/admin/coupons', ['code' => 'verano_10', 'percent_off' => 10])
        ->assertCreated()->assertJsonPath('data.code', 'VERANO_10');
    expect(caseFormsLookups('coupons', 'code', fn () => $this->actingAs($admin)->postJson('/api/admin/coupons', ['code' => 'Verano_10', 'percent_off' => 20])
        ->assertUnprocessable()->assertJsonValidationErrors('code')))->toBe(['VERANO_10']);
    $other = Coupon::factory()->create(['code' => 'OTRO']);
    expect(caseFormsLookups('coupons', 'code', fn () => $this->actingAs($admin)->putJson("/api/admin/coupons/{$other->id}", ['code' => 'verano_10', 'percent_off' => 20])
        ->assertUnprocessable()->assertJsonValidationErrors('code')))->toBe(['VERANO_10']);
    $this->actingAs($admin)->putJson("/api/admin/coupons/{$other->id}", ['code' => 'otro', 'percent_off' => 20])
        ->assertOk()->assertJsonPath('data.code', 'OTRO');
    expect(Coupon::query()->orderBy('id')->pluck('code')->all())->toBe(['VERANO_10', 'OTRO']);

    expect(caseFormsLookups('coupons', 'code', fn () => $this->postJson('/api/checkout/quote', ['course_id' => $course->id, 'coupon_code' => 'verano_10'])
        ->assertOk()->assertJsonPath('data.coupon_code', 'VERANO_10')->assertJsonPath('data.coupon_percent', 10)))->toBe(['VERANO_10']);

    $buyer = User::factory()->create();
    expect(caseFormsLookups('coupons', 'code', fn () => $this->actingAs($buyer)->postJson('/api/checkout', ['course_id' => $course->id, 'method' => 'manual_transfer', 'coupon_code' => 'Verano_10'])
        ->assertCreated()))->toBe(['VERANO_10']);
    expect(Order::query()->where('user_id', $buyer->id)->value('coupon_id'))->toBe(Coupon::query()->where('code', 'VERANO_10')->value('id'));
});

it('stores every code written to a coupon in capitals', function () {
    $coupon = Coupon::factory()->create(['code' => ' primavera ']);

    expect($coupon->code)->toBe('PRIMAVERA')
        ->and(DB::table('coupons')->where('id', $coupon->id)->value('code'))->toBe('PRIMAVERA');
});

it('applies a coupon whose code is «0»', function () {
    $course = Course::factory()->create(['price_eur' => 1000]);
    Coupon::factory()->create(['code' => '0', 'percent_off' => 15]);

    $this->postJson('/api/checkout/quote', ['course_id' => $course->id, 'coupon_code' => '0'])
        ->assertOk()->assertJsonPath('data.coupon_code', '0')->assertJsonPath('data.coupon_percent', 15);
});

it('brings the e-mails and codes written before to the form they are compared in', function () {
    $old = User::factory()->create();
    $kept = User::factory()->create(['email' => 'kept@example.es']);
    DB::table('users')->where('id', $old->id)->update(['email' => 'Old.Account@Example.ES']);
    $coupon = Coupon::factory()->create();
    DB::table('coupons')->where('id', $coupon->id)->update(['code' => 'antiguo10']);

    caseFormsMigration()->up();

    expect(DB::table('users')->where('id', $old->id)->value('email'))->toBe('old.account@example.es')
        ->and(DB::table('users')->where('id', $kept->id)->value('email'))->toBe('kept@example.es')
        ->and(DB::table('coupons')->where('id', $coupon->id)->value('code'))->toBe('ANTIGUO10');
});

it('refuses, naming them and changing nothing, when two accounts or two coupons would become one', function () {
    // The accounts are fine, the coupons clash: the accounts are left as they were too.
    $coupons = caseFormsOnCaseSensitiveDatabase(['Bob@Example.ES', 'eva@example.es'], ['early20', 'EARLY20', 'otro']);
    expect($coupons['refused'])->toContain('These coupons would become one (coupons.code): #1 «early20» and #2 «EARLY20».')
        ->and($coupons['refused'])->toContain('Nothing was changed.')
        ->and($coupons['emails'])->toBe(['Bob@Example.ES', 'eva@example.es'])
        ->and($coupons['codes'])->toBe(['early20', 'EARLY20', 'otro']);

    $accounts = caseFormsOnCaseSensitiveDatabase(['Ana@Example.ES', 'luis@example.es', 'ana@example.es '], ['otro']);
    expect($accounts['refused'])->toContain('These accounts would become one (users.email): #1 «Ana@Example.ES» and #3 «ana@example.es »')
        ->and($accounts['emails'])->toBe(['Ana@Example.ES', 'luis@example.es', 'ana@example.es '])
        ->and($accounts['codes'])->toBe(['otro']);

    // With nothing to clash, the same database is brought to the form.
    $clean = caseFormsOnCaseSensitiveDatabase(['Bob@Example.ES', 'eva@example.es'], ['early20', 'Otro']);
    expect($clean['refused'])->toBeNull()
        ->and($clean['emails'])->toBe(['bob@example.es', 'eva@example.es'])
        ->and($clean['codes'])->toBe(['EARLY20', 'OTRO']);
});
