<?php

use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

function createTwoFactorUser(string $secret): User
{
    $user = User::factory()->create(['password' => 'password123']);

    $user->forceFill([
        'two_factor_secret' => encrypt($secret),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-one', 'recovery-code-two'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return $user;
}

test('login with confirmed 2fa returns challenge instead of token', function () {
    $secret = (new Google2FA)->generateSecretKey();
    $user = createTwoFactorUser($secret);

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password123',
        'device_name' => 'android-phone',
    ])->assertOk()
        ->assertJsonPath('two_factor', true)
        ->assertJsonStructure(['challenge_token'])
        ->assertJsonMissing(['token']);
});

test('valid totp code completes login', function () {
    $google2fa = new Google2FA;
    $secret = $google2fa->generateSecretKey();
    $user = createTwoFactorUser($secret);

    $challengeToken = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password123',
        'device_name' => 'android-phone',
    ])->json('challenge_token');

    $this->withToken($challengeToken)->postJson('/api/v1/auth/two-factor', [
        'code' => $google2fa->getCurrentOtp($secret),
        'device_name' => 'android-phone',
    ])->assertOk()->assertJsonStructure(['token', 'user']);

    // Challenge token consumed; only the device token remains.
    expect($user->tokens()->count())->toBe(1)
        ->and($user->tokens()->first()->name)->toBe('android-phone');
});

test('recovery code completes login and is consumed', function () {
    $secret = (new Google2FA)->generateSecretKey();
    $user = createTwoFactorUser($secret);

    $challengeToken = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password123',
        'device_name' => 'android-phone',
    ])->json('challenge_token');

    $this->withToken($challengeToken)->postJson('/api/v1/auth/two-factor', [
        'recovery_code' => 'recovery-code-one',
        'device_name' => 'android-phone',
    ])->assertOk()->assertJsonStructure(['token']);

    $remaining = json_decode(decrypt($user->fresh()->two_factor_recovery_codes), true);
    expect($remaining)->toBe(['recovery-code-two']);
});

test('invalid code is rejected', function () {
    $secret = (new Google2FA)->generateSecretKey();
    $user = createTwoFactorUser($secret);

    $challengeToken = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password123',
        'device_name' => 'android-phone',
    ])->json('challenge_token');

    $this->withToken($challengeToken)->postJson('/api/v1/auth/two-factor', [
        'code' => '000000',
        'device_name' => 'android-phone',
    ])->assertUnprocessable()->assertJsonValidationErrors(['code']);
});

test('challenge token cannot access data endpoints', function () {
    $secret = (new Google2FA)->generateSecretKey();
    $user = createTwoFactorUser($secret);

    $challengeToken = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password123',
        'device_name' => 'android-phone',
    ])->json('challenge_token');

    $this->withToken($challengeToken)->getJson('/api/v1/auth/me')->assertForbidden();
});
