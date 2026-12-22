<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * `throttle:20,1` on a route is that route's limit. Laravel counts every such
 * limit of a person (of an address, signed out) on one counter, whatever the
 * route: reading the provinces six times used up the newsletter's five
 * sign-ups a minute, and twenty figures typed in a module's template, each
 * one a calculation, refused its Excel and the professional template.
 */
it('counts a visitor\'s requests route by route', function () {
    for ($i = 0; $i < 8; $i++) {
        $this->getJson('/api/provinces')->assertOk();
    }

    // Five sign-ups a minute, and none of them spent on the provinces.
    $this->postJson('/api/newsletter', [])->assertStatus(422);
});

it('counts a student\'s requests route by route', function () {
    $student = User::factory()->create();

    for ($i = 0; $i < 8; $i++) {
        $this->actingAs($student)->getJson('/api/me/offers')->assertOk();
    }

    // Six changes of password a minute, and none of them spent on the offers.
    $this->actingAs($student)->putJson('/api/me/password', [])->assertStatus(422);
});

it('still holds each route to its own limit', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/newsletter', [])->assertStatus(422);
    }

    $this->postJson('/api/newsletter', [])->assertStatus(429)->assertHeader('Retry-After');
    // Refused there, served elsewhere.
    $this->getJson('/api/provinces')->assertOk();
});

it('keeps one person\'s limit apart from another\'s', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();

    for ($i = 0; $i < 6; $i++) {
        $this->actingAs($first)->putJson('/api/me/password', [])->assertStatus(422);
    }

    $this->actingAs($first)->putJson('/api/me/password', [])->assertStatus(429);
    $this->actingAs($second)->putJson('/api/me/password', [])->assertStatus(422);
});

it('holds a buyer to ten checkouts a minute, and no one else', function () {
    $buyer = User::factory()->create();

    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($buyer)->postJson('/api/checkout', [])->assertUnprocessable();
    }

    $this->actingAs($buyer)->withHeader('Accept-Language', 'es')->postJson('/api/checkout', [])
        ->assertTooManyRequests()
        ->assertHeader('Retry-After')
        ->assertExactJson(['message' => 'Demasiados intentos. Inténtalo de nuevo en un momento.']);

    // The limit is the buyer's, not the address's.
    $this->actingAs(User::factory()->create())->postJson('/api/checkout', [])->assertUnprocessable();
});

it('writes every limit of a route as a number a minute or a named limiter', function () {
    // The form this file's promise covers: «throttle:<n>,<minutes>» or «throttle:<name>».
    $odd = collect(Route::getRoutes()->getRoutes())
        ->flatMap(fn ($route) => collect($route->gatherMiddleware())
            ->filter(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'throttle:'))
            ->reject(fn ($middleware) => preg_match('/^throttle:(\d+,\d+|[a-z]+)$/', $middleware) === 1)
            ->map(fn ($middleware) => $route->uri().' '.$middleware))
        ->values()
        ->all();

    expect($odd)->toBe([]);
});
