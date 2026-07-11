<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

test('user can register and receives token', function () {
    Notification::fake();

    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Hassan',
        'email' => 'hassan@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'device_name' => 'android-phone',
    ]);

    $response->assertCreated()
        ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'email_verified']])
        ->assertJsonPath('user.email_verified', false);

    $user = User::where('email', 'hassan@example.com')->firstOrFail();
    Notification::assertSentTo($user, VerifyEmail::class);

    // UserObserver seeds defaults on registration.
    expect($user->accounts()->count())->toBe(1)
        ->and($user->categories()->count())->toBe(13);
});

test('register validates input', function () {
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Hassan',
        'email' => 'not-an-email',
        'password' => 'short',
        'password_confirmation' => 'other',
        'device_name' => 'android-phone',
    ])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
});

test('register requires device_name', function () {
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Hassan',
        'email' => 'hassan@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertUnprocessable()->assertJsonValidationErrors(['device_name']);
});
