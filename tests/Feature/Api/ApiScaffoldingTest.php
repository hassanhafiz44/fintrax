<?php

use App\Models\User;

test('user can create sanctum tokens', function () {
    $user = User::factory()->create();

    $token = $user->createToken('android-phone')->plainTextToken;

    expect($token)->toBeString()->not->toBeEmpty();
    $this->assertDatabaseHas('personal_access_tokens', [
        'tokenable_id' => $user->id,
        'name' => 'android-phone',
    ]);
});

test('unknown api routes return json 404', function () {
    $this->get('/api/v1/nope')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json');
});
