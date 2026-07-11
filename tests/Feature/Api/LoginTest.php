<?php

use App\Models\User;

test('user can login with valid credentials', function () {
    $user = User::factory()->create(['password' => 'password123']);

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password123',
        'device_name' => 'android-phone',
    ])->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'email']]);
});

test('login fails with wrong password', function () {
    $user = User::factory()->create(['password' => 'password123']);

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
        'device_name' => 'android-phone',
    ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
});

test('logging in again with same device name replaces the token', function () {
    $user = User::factory()->create(['password' => 'password123']);

    foreach (range(1, 2) as $i) {
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
            'device_name' => 'android-phone',
        ])->assertOk();
    }

    expect($user->tokens()->where('name', 'android-phone')->count())->toBe(1);
});

test('me returns current user', function () {
    $user = User::factory()->create(['password' => 'password123']);

    $token = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password123',
        'device_name' => 'android-phone',
    ])->json('token');

    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.email_verified', true);
});

test('me requires authentication', function () {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
});

test('logout revokes only the current token', function () {
    $user = User::factory()->create(['password' => 'password123']);

    $login = fn (string $device) => $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password123',
        'device_name' => $device,
    ])->json('token');

    $phoneToken = $login('android-phone');
    $tabletToken = $login('ipad');

    $this->withToken($phoneToken)->postJson('/api/v1/auth/logout')->assertOk();

    expect($user->tokens()->count())->toBe(1);
    $this->withToken($tabletToken)->getJson('/api/v1/auth/me')->assertOk();
});
