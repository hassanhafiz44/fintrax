<?php

use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

test('forgot password sends reset email', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])
        ->assertOk();

    Notification::assertSentTo($user, ResetPassword::class);
});

test('forgot password does not reveal whether email exists', function () {
    Notification::fake();

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ghost@example.com'])
        ->assertOk();

    Notification::assertNothingSent();
});

test('unverified user can resend verification email', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();
    $token = $user->createToken('android-phone')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/auth/verification/resend')->assertOk();

    Notification::assertSentTo($user, VerifyEmail::class);
});

test('password reset revokes all tokens', function () {
    $user = User::factory()->create(['password' => 'password123']);
    $user->createToken('android-phone');
    $user->createToken('ipad');

    $token = Password::createToken($user);

    app(ResetUserPassword::class)->reset($user, [
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
        'token' => $token,
    ]);

    expect($user->tokens()->count())->toBe(0);
});
