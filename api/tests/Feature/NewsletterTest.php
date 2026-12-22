<?php

use App\Mail\NewsletterConfirmMail;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/*
 * The newsletter: double opt-in, the same answer whoever signs up, one-click
 * unsubscription, and the owner's list with each address's unsubscribe link.
 */

it('signs up with double opt-in: pending until the link is clicked', function () {
    Mail::fake();

    $this->postJson('/api/newsletter', ['email' => ' Lucia@Example.es ', 'locale' => 'fr', 'source' => 'calculator'])
        ->assertStatus(202);

    $subscriber = NewsletterSubscriber::query()->sole();
    expect($subscriber->email)->toBe('lucia@example.es')
        ->and($subscriber->status)->toBe('pending')
        ->and($subscriber->locale)->toBe('fr')
        ->and($subscriber->source)->toBe('calculator')
        ->and($subscriber->consent_ip)->not->toBeNull();

    Mail::assertQueued(NewsletterConfirmMail::class, fn (NewsletterConfirmMail $mail) => $mail->hasTo('lucia@example.es')
        && $mail->locale === 'fr'
        && str_contains($mail->render(), 'newsletter?action=confirm&amp;token='.$subscriber->token));

    $this->postJson('/api/newsletter/confirm', ['token' => $subscriber->token])
        ->assertOk()->assertJsonPath('data.status', 'confirmed');

    expect($subscriber->fresh()->status)->toBe('confirmed')
        ->and($subscriber->fresh()->confirmed_at)->not->toBeNull();
});

it('answers the same whether the address is new or already confirmed, and never floods an inbox', function () {
    Mail::fake();
    NewsletterSubscriber::query()->create(['email' => 'javier@example.es', 'status' => 'confirmed', 'token' => NewsletterSubscriber::newToken(), 'confirmed_at' => now()]);

    // 202 and nothing else, either way: the answer says nothing of who is on the list.
    $known = $this->postJson('/api/newsletter', ['email' => 'javier@example.es'])->assertNoContent(202)->getContent();
    $new = $this->postJson('/api/newsletter', ['email' => 'nueva@example.es'])->assertNoContent(202)->getContent();
    expect($known)->toBe($new);

    // A confirmed address gets no new e-mail; a pending one gets one every ten minutes at most.
    $this->postJson('/api/newsletter', ['email' => 'nueva@example.es'])->assertStatus(202);
    Mail::assertQueuedCount(1);

    $this->travel(11)->minutes();
    $this->postJson('/api/newsletter', ['email' => 'nueva@example.es'])->assertStatus(202);
    Mail::assertQueuedCount(2);
    expect(NewsletterSubscriber::query()->where('email', 'nueva@example.es')->count())->toBe(1);
});

it('ignores the hidden field bots fill', function () {
    Mail::fake();

    $this->postJson('/api/newsletter', ['email' => 'bot@example.es', 'website' => 'http://spam.example'])->assertStatus(202);

    expect(NewsletterSubscriber::query()->count())->toBe(0);
    Mail::assertNothingQueued();
});

it('unsubscribes in one click, and a new sign-up starts over with a new link', function () {
    Mail::fake();
    $subscriber = NewsletterSubscriber::query()->create(['email' => 'ana@example.es', 'status' => 'confirmed', 'confirmed_at' => now()]);
    $old = $subscriber->token;

    $this->postJson('/api/newsletter/unsubscribe', ['token' => $subscriber->unsubscribe_token])->assertOk()->assertJsonPath('data.status', 'unsubscribed');
    expect($subscriber->fresh()->status)->toBe('unsubscribed');

    $this->postJson('/api/newsletter', ['email' => 'ana@example.es'])->assertStatus(202);
    $fresh = $subscriber->fresh();
    expect($fresh->status)->toBe('pending')->and($fresh->token)->not->toBe($old);
    Mail::assertQueued(NewsletterConfirmMail::class);

    // The old link no longer does anything.
    $this->postJson('/api/newsletter/confirm', ['token' => $old])->assertNotFound();
});

it('mails the new link at once to an address that leaves and comes back minutes after its last mail', function () {
    Mail::fake();
    $this->postJson('/api/newsletter', ['email' => 'ana@example.es'])->assertStatus(202);
    $subscriber = NewsletterSubscriber::query()->where('email', 'ana@example.es')->firstOrFail();
    $this->postJson('/api/newsletter/confirm', ['token' => $subscriber->token])->assertOk();
    $this->postJson('/api/newsletter/unsubscribe', ['token' => $subscriber->unsubscribe_token])->assertOk();

    $this->postJson('/api/newsletter', ['email' => 'ana@example.es'])->assertStatus(202);

    $token = $subscriber->fresh()->token;
    Mail::assertQueuedCount(2);
    Mail::assertQueued(NewsletterConfirmMail::class, fn (NewsletterConfirmMail $mail) => $mail->subscriber->token === $token);

    // Asking again at once sends nothing more: the link just sent still works.
    $this->postJson('/api/newsletter', ['email' => 'ana@example.es'])->assertStatus(202);
    Mail::assertQueuedCount(2);
    expect($subscriber->fresh()->token)->toBe($token);
    $this->postJson('/api/newsletter/confirm', ['token' => $token])->assertOk()->assertJsonPath('data.status', 'confirmed');
});

it('never signs up again someone who left: an unsubscribe link does not confirm, nor does the old confirmation', function () {
    // One token served both links, and every newsletter carries the
    // unsubscribe one; changing its action re-subscribed the address.
    Mail::fake();
    $admin = User::factory()->admin()->create();
    $this->postJson('/api/newsletter', ['email' => 'marta@example.es'])->assertStatus(202);
    $subscriber = NewsletterSubscriber::query()->sole();
    $confirm = $subscriber->token;
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->postJson('/api/newsletter/confirm', ['token' => $confirm])->assertOk();

    // The link the newsletters carry, as the owner's export writes it.
    $csv = $this->actingAs($admin)->get('/api/admin/newsletter/export')->assertOk()->streamedContent();
    preg_match('/action=unsubscribe&token=([A-Za-z0-9]{64})/', $csv, $link);
    $unsubscribe = $link[1];
    expect($unsubscribe)->not->toBe($confirm);

    // While confirmed, it is no confirmation link either.
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])->postJson('/api/newsletter/confirm', ['token' => $unsubscribe])->assertNotFound();

    $this->travel(1)->day();
    $this->postJson('/api/newsletter/unsubscribe', ['token' => $unsubscribe])->assertOk();
    $left = $subscriber->fresh();

    // Whoever holds a newsletter, or the old confirmation e-mail, cannot undo it.
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])->postJson('/api/newsletter/confirm', ['token' => $unsubscribe])->assertNotFound();
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])->postJson('/api/newsletter/confirm', ['token' => $confirm])->assertNotFound();

    $after = $subscriber->fresh();
    expect($after->status)->toBe('unsubscribed')
        ->and($after->unsubscribed_at->equalTo($left->unsubscribed_at))->toBeTrue()
        ->and($after->confirmed_ip)->toBe('203.0.113.7');

    // A second click on the unsubscribe link answers the same.
    $this->postJson('/api/newsletter/unsubscribe', ['token' => $unsubscribe])->assertOk()->assertJsonPath('data.status', 'unsubscribed');
});

it('keeps a consent as it was given, and the date its owner left when they come back', function () {
    Mail::fake();
    $this->postJson('/api/newsletter', ['email' => 'pablo@example.es'])->assertStatus(202);
    $subscriber = NewsletterSubscriber::query()->sole();
    $unsubscribe = $subscriber->unsubscribe_token;

    // The confirmation clicked twice, the second time from elsewhere: the first stands.
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->postJson('/api/newsletter/confirm', ['token' => $subscriber->token])->assertOk();
    $confirmedAt = $subscriber->fresh()->confirmed_at;
    $this->travel(5)->minutes();
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])->postJson('/api/newsletter/confirm', ['token' => $subscriber->token])
        ->assertOk()->assertJsonPath('data.status', 'confirmed');
    expect($subscriber->fresh()->confirmed_ip)->toBe('203.0.113.7')
        ->and($subscriber->fresh()->confirmed_at->equalTo($confirmedAt))->toBeTrue();

    // They leave, then sign up again: the date they left stays on record.
    $this->postJson('/api/newsletter/unsubscribe', ['token' => $unsubscribe])->assertOk();
    $leftAt = $subscriber->fresh()->unsubscribed_at;
    $this->travel(1)->day();
    $this->postJson('/api/newsletter', ['email' => 'pablo@example.es'])->assertStatus(202);
    $this->postJson('/api/newsletter/confirm', ['token' => $subscriber->fresh()->token])->assertOk();

    $back = $subscriber->fresh();
    expect($back->status)->toBe('confirmed')
        ->and($back->unsubscribed_at?->equalTo($leftAt))->toBeTrue()
        // The unsubscribe link of the newsletters they already have still works.
        ->and($back->unsubscribe_token)->toBe($unsubscribe);
    $this->postJson('/api/newsletter/unsubscribe', ['token' => $unsubscribe])->assertOk();
    expect($subscriber->fresh()->status)->toBe('unsubscribed');
});

it('gives the addresses already subscribed two tokens, and their unsubscribe links keep working', function () {
    // As the rows stood before: one token for both links.
    $rows = collect(['pending', 'confirmed', 'unsubscribed'])->mapWithKeys(fn (string $status) => [$status => NewsletterSubscriber::query()->create(['email' => "{$status}@example.es", 'status' => $status])]);
    $old = $rows->map(fn (NewsletterSubscriber $row) => $row->token);
    $rows->each(fn (NewsletterSubscriber $row) => $row->forceFill(['unsubscribe_token' => $row->token])->save());

    (require database_path('migrations/2026_12_16_130000_split_newsletter_tokens.php'))->splitTokens();

    $pending = $rows['pending']->fresh();
    $confirmed = $rows['confirmed']->fresh();
    $unsubscribed = $rows['unsubscribed']->fresh();
    // The pending address keeps the link of the e-mail it waits on.
    expect($pending->token)->toBe($old['pending'])
        ->and($pending->unsubscribe_token)->not->toBe($old['pending'])
        // The links already in newsletters unsubscribe, and confirm nothing.
        ->and($confirmed->unsubscribe_token)->toBe($old['confirmed'])
        ->and($confirmed->token)->not->toBe($old['confirmed'])
        ->and($unsubscribed->unsubscribe_token)->toBe($old['unsubscribed'])
        ->and($unsubscribed->token)->toBeNull();
});

it('keeps the counts an object keyed by status, even before anyone signs up', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    // An empty list is {} as a full one is: a JSON array would change type on a fresh install.
    $empty = $this->actingAs($admin)->getJson('/api/admin/newsletter')->assertOk();
    expect($empty->getContent())->toContain('"counts":{}');

    NewsletterSubscriber::query()->create(['email' => 'pendiente@example.es', 'status' => 'pending', 'token' => NewsletterSubscriber::newToken()]);
    expect($this->actingAs($admin)->getJson('/api/admin/newsletter')->json('meta.counts'))->toBe(['pending' => 1]);
});

it('refuses an address that is not one', function () {
    $this->postJson('/api/newsletter', ['email' => 'no-es-un-correo'])->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->postJson('/api/newsletter', ['email' => 'a@example.es', 'source' => 'otra'])->assertUnprocessable()->assertJsonValidationErrors('source');
});

it('refuses a newsletter link whose token is not 64 letters long, and changes no one', function (string $address, string $status) {
    $subscriber = NewsletterSubscriber::query()->create([
        'email' => 'lector@example.es', 'status' => $status, 'locale' => 'es', 'source' => 'landing',
        'token' => str_repeat('a', 64), 'unsubscribe_token' => str_repeat('b', 64),
    ]);

    foreach ([str_repeat('a', 63), str_repeat('b', 65), '', null, ['a']] as $token) {
        $this->postJson($address, ['token' => $token])->assertUnprocessable()->assertJsonValidationErrors(['token']);
    }

    expect($subscriber->fresh()->status)->toBe($status);
})->with([['/api/newsletter/confirm', 'pending'], ['/api/newsletter/unsubscribe', 'confirmed']]);

it('gives the owner the list and the confirmed addresses with their unsubscribe links', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    NewsletterSubscriber::query()->create(['email' => 'confirmada@example.es', 'status' => 'confirmed', 'token' => NewsletterSubscriber::newToken(), 'confirmed_at' => now(), 'source' => 'home']);
    NewsletterSubscriber::query()->create(['email' => '=HYPERLINK("x")@example.es', 'status' => 'confirmed', 'token' => NewsletterSubscriber::newToken(), 'confirmed_at' => now()]);
    NewsletterSubscriber::query()->create(['email' => 'pendiente@example.es', 'status' => 'pending', 'token' => NewsletterSubscriber::newToken()]);

    $this->actingAs($admin)->getJson('/api/admin/newsletter')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('meta.counts.confirmed', 2)
        ->assertJsonPath('meta.counts.pending', 1)
        ->assertJsonMissingPath('data.0.token');

    $csv = $this->actingAs($admin)->get('/api/admin/newsletter/export')->assertOk()->streamedContent();
    expect($csv)->toContain('confirmada@example.es')
        ->toContain('newsletter?action=unsubscribe&token=')
        ->toContain("'=HYPERLINK")
        ->not->toContain('pendiente@example.es');

    $student = User::factory()->create();
    $this->actingAs($student)->getJson('/api/admin/newsletter')->assertForbidden();
});

it('lists the subscribers of the status the admin filters by, and refuses a status there is not', function () {
    $admin = User::factory()->admin()->create();
    foreach (['pending', 'confirmed', 'unsubscribed'] as $status) {
        NewsletterSubscriber::query()->create(['email' => "{$status}@example.es", 'status' => $status, 'token' => NewsletterSubscriber::newToken(), 'confirmed_at' => $status === 'pending' ? null : now()]);
    }

    foreach (['pending', 'confirmed', 'unsubscribed'] as $status) {
        expect(collect($this->actingAs($admin)->getJson("/api/admin/newsletter?status={$status}")->assertOk()->json('data'))->pluck('email')->all())
            ->toBe(["{$status}@example.es"]);
    }
    $this->actingAs($admin)->getJson('/api/admin/newsletter?status=deleted')->assertUnprocessable()->assertJsonValidationErrors('status');
});
