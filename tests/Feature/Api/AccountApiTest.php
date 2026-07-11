<?php

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user, ['*']);
});

test('lists own accounts including seeded default', function () {
    Account::factory()->for($this->user)->create(['name' => 'HBL']);

    $this->getJson('/api/v1/accounts')
        ->assertOk()
        ->assertJsonCount(2, 'data') // seeded "Cash" + HBL
        ->assertJsonStructure(['data' => [['id', 'name', 'type', 'balance', 'currency', 'color', 'is_default']]]);
});

test('unverified user is blocked with email_unverified code', function () {
    Sanctum::actingAs(User::factory()->unverified()->create(), ['*']);

    $this->getJson('/api/v1/accounts')
        ->assertForbidden()
        ->assertJsonPath('code', 'email_unverified');
});

test('creates an account', function () {
    $this->postJson('/api/v1/accounts', [
        'name' => 'JazzCash',
        'type' => 'mobile_wallet',
        'balance' => '500',
        'currency' => 'PKR',
        'color' => '#22c55e',
    ])->assertCreated()->assertJsonPath('data.name', 'JazzCash');

    $this->assertDatabaseHas('accounts', ['user_id' => $this->user->id, 'name' => 'JazzCash']);
});

test('validates account input', function () {
    $this->postJson('/api/v1/accounts', ['name' => '', 'type' => 'crypto'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'type']);
});

test('rejects a non-hex color', function () {
    $this->postJson('/api/v1/accounts', [
        'name' => 'Bad',
        'type' => 'cash',
        'balance' => '0',
        'currency' => 'PKR',
        'color' => 'red',
    ])->assertUnprocessable()->assertJsonValidationErrors(['color']);
});

test('updates an account and can set it default', function () {
    $account = Account::factory()->for($this->user)->create(['name' => 'HBL']);
    $default = $this->user->accounts()->where('is_default', true)->first();

    $this->putJson("/api/v1/accounts/{$account->id}", [
        'name' => 'HBL Main',
        'type' => 'bank',
        'balance' => (string) $account->balance,
        'currency' => 'PKR',
        'color' => '#6366f1',
        'is_default' => true,
    ])->assertOk()->assertJsonPath('data.is_default', true);

    expect($default->fresh()->is_default)->toBeFalse();
});

test('cannot unset the last default account by sending is_default false', function () {
    $default = $this->user->accounts()->where('is_default', true)->first();

    $this->putJson("/api/v1/accounts/{$default->id}", [
        'name' => $default->name,
        'type' => $default->type,
        'balance' => (string) $default->balance,
        'currency' => $default->currency,
        'color' => $default->color,
        'is_default' => false,
    ])->assertOk();

    expect($default->fresh()->is_default)->toBeTrue();
});

test('cannot see or touch other users accounts', function () {
    $other = Account::factory()->for(User::factory()->create())->create();

    $this->getJson("/api/v1/accounts/{$other->id}")->assertNotFound();
    $this->deleteJson("/api/v1/accounts/{$other->id}")->assertNotFound();
});

test('deleting account with transactions returns 409', function () {
    $account = Account::factory()->for($this->user)->create();
    Transaction::factory()->for($this->user)->create([
        'account_id' => $account->id,
        'type' => 'expense',
        'amount' => '100',
    ]);

    $this->deleteJson("/api/v1/accounts/{$account->id}")
        ->assertStatus(409)
        ->assertJsonPath('code', 'account_has_transactions');
});

test('deletes an empty account', function () {
    $account = Account::factory()->for($this->user)->create();

    $this->deleteJson("/api/v1/accounts/{$account->id}")->assertNoContent();
    $this->assertDatabaseMissing('accounts', ['id' => $account->id]);
});
