<?php

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->account = Account::factory()->for($this->user)->create(['balance' => '1000']);
    Sanctum::actingAs($this->user, ['*']);
});

test('creates an expense and account balance drops', function () {
    $category = $this->user->categories()->where('type', 'expense')->first();

    $this->postJson('/api/v1/transactions', [
        'type' => 'expense',
        'amount' => '150',
        'account_id' => $this->account->id,
        'category_id' => $category->id,
        'note' => 'Groceries',
        'transacted_at' => '2026-07-01',
    ])->assertCreated()
        ->assertJsonPath('data.type', 'expense')
        ->assertJsonPath('data.amount', '150.00');

    expect((string) $this->account->fresh()->balance)->toBe('850.00');
});

test('creates a transfer moving balance between accounts', function () {
    $to = Account::factory()->for($this->user)->create(['balance' => '0']);

    $this->postJson('/api/v1/transactions', [
        'type' => 'transfer',
        'amount' => '300',
        'account_id' => $this->account->id,
        'to_account_id' => $to->id,
        'transacted_at' => '2026-07-01',
    ])->assertCreated();

    expect((string) $this->account->fresh()->balance)->toBe('700.00')
        ->and((string) $to->fresh()->balance)->toBe('300.00');
});

test('transfer requires a different destination account', function () {
    $this->postJson('/api/v1/transactions', [
        'type' => 'transfer',
        'amount' => '300',
        'account_id' => $this->account->id,
        'to_account_id' => $this->account->id,
        'transacted_at' => '2026-07-01',
    ])->assertUnprocessable()->assertJsonValidationErrors(['to_account_id']);
});

test('cannot use another users account', function () {
    $foreign = Account::factory()->for(User::factory()->create())->create();

    $this->postJson('/api/v1/transactions', [
        'type' => 'expense',
        'amount' => '50',
        'account_id' => $foreign->id,
        'transacted_at' => '2026-07-01',
    ])->assertUnprocessable()->assertJsonValidationErrors(['account_id']);
});

test('update replaces the transaction and rebalances', function () {
    $tx = createExpense($this, '200');
    expect((string) $this->account->fresh()->balance)->toBe('800.00');

    $response = $this->putJson("/api/v1/transactions/{$tx['data']['id']}", [
        'type' => 'expense',
        'amount' => '50',
        'account_id' => $this->account->id,
        'transacted_at' => '2026-07-02',
    ])->assertOk();

    // Delete+recreate: id changes, balance reflects only the new amount.
    expect($response->json('data.id'))->not->toBe($tx['data']['id'])
        ->and((string) $this->account->fresh()->balance)->toBe('950.00');
});

test('deleting a transaction reverses its balance effect', function () {
    $tx = createExpense($this, '200');

    $this->deleteJson("/api/v1/transactions/{$tx['data']['id']}")->assertNoContent();

    expect((string) $this->account->fresh()->balance)->toBe('1000.00');
});

test('index filters, sorts and paginates', function () {
    Transaction::factory()->for($this->user)->create([
        'account_id' => $this->account->id, 'type' => 'expense',
        'amount' => '10', 'note' => 'coffee', 'transacted_at' => '2026-07-01',
    ]);
    Transaction::factory()->for($this->user)->create([
        'account_id' => $this->account->id, 'type' => 'income',
        'amount' => '900', 'note' => 'salary', 'transacted_at' => '2026-07-03',
    ]);

    $this->getJson('/api/v1/transactions?type=income')
        ->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.note', 'salary');

    $this->getJson('/api/v1/transactions?search=coff')
        ->assertOk()->assertJsonCount(1, 'data');

    $this->getJson('/api/v1/transactions?sort=amount&direction=asc')
        ->assertOk()->assertJsonPath('data.0.note', 'coffee');

    $this->getJson('/api/v1/transactions?per_page=1')
        ->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.total', 2);

    $this->getJson('/api/v1/transactions?sort=evil')->assertUnprocessable();
});

test('cannot see other users transactions', function () {
    $otherUser = User::factory()->create();
    $foreign = Transaction::factory()->for($otherUser)->create([
        'account_id' => Account::factory()->for($otherUser)->create()->id,
        'type' => 'expense', 'amount' => '10', 'transacted_at' => '2026-07-01',
    ]);

    $this->getJson("/api/v1/transactions/{$foreign->id}")->assertNotFound();
});

function createExpense($test, string $amount): array
{
    return $test->postJson('/api/v1/transactions', [
        'type' => 'expense',
        'amount' => $amount,
        'account_id' => $test->account->id,
        'transacted_at' => '2026-07-01',
    ])->assertCreated()->json();
}
