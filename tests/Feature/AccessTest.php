<?php

use App\Models\User;

test('visitors can open the public home page without logging in', function () {
    $this->get(route('home'))->assertOk();
});

test('verified users can open the feed', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('feed'))
        ->assertOk();
});

test('signed-in users also see the public home page', function () {
    $this->actingAs(User::factory()->create())->get(route('home'))->assertOk();
    $this->actingAs(User::factory()->administrator()->create())->get(route('home'))->assertOk();
});

test('users cannot open the admin home', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('admin.home'))
        ->assertForbidden();
});

test('administrators can open the admin home', function () {
    $admin = User::factory()->administrator()->create();

    $this->actingAs($admin)
        ->get(route('admin.home'))
        ->assertOk();
});

test('registration cannot grant the administrator role', function () {
    $this->post(route('register.store'), [
        'name' => 'Taylor Lovett',
        'email' => 'taylor@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => '1',
        'role' => 'administrator',
    ]);

    $user = User::query()->where('email', 'taylor@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->isAdministrator())->toBeFalse();
});

test('login sends each role to its own home', function () {
    $user = User::factory()->create();
    $admin = User::factory()->administrator()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('feed', absolute: false));

    $this->post(route('logout'));

    $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'password',
    ])->assertRedirect(route('admin.home', absolute: false));
});
