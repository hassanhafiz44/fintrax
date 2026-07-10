<?php

use App\Models\Account;
use App\Models\Budget;
use App\Models\Transaction;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user, ['*']);
});

test('creates a monthly budget', function () {
    $category = $this->user->categories()->where('type', 'expense')->first();

    $this->postJson('/api/v1/budgets', [
        'name' => 'Food budget',
        'category_id' => $category->id,
        'amount' => '20000',
        'period' => 'monthly',
        'start_date' => '2026-07-01',
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Food budget')
        ->assertJsonPath('data.effective_end_date', '2026-07-31');
});

test('custom period requires end_date', function () {
    $this->postJson('/api/v1/budgets', [
        'name' => 'Trip',
        'amount' => '5000',
        'period' => 'custom',
        'start_date' => '2026-07-01',
    ])->assertUnprocessable()->assertJsonValidationErrors(['end_date']);
});

test('budget resource exposes spent and progress', function () {
    $category = $this->user->categories()->where('type', 'expense')->first();
    $account = Account::factory()->for($this->user)->create(['balance' => '10000']);

    $budget = Budget::factory()->for($this->user)->create([
        'category_id' => $category->id,
        'amount' => '1000',
        'period' => 'monthly',
        'start_date' => '2026-07-01',
        'end_date' => null,
    ]);

    Transaction::factory()->for($this->user)->create([
        'account_id' => $account->id,
        'category_id' => $category->id,
        'type' => 'expense',
        'amount' => '400',
        'transacted_at' => '2026-07-10',
    ]);

    $this->getJson("/api/v1/budgets/{$budget->id}")
        ->assertOk()
        ->assertJsonPath('data.spent', 400) // whole floats JSON-encode as bare ints; assertJsonPath compares strictly
        ->assertJsonPath('data.progress_percent', 40);
});

test('updates and deletes a budget', function () {
    $budget = Budget::factory()->for($this->user)->create([
        'amount' => '1000', 'period' => 'monthly', 'start_date' => '2026-07-01',
    ]);

    $this->putJson("/api/v1/budgets/{$budget->id}", [
        'name' => 'Renamed',
        'amount' => '1500',
        'period' => 'monthly',
        'start_date' => '2026-07-01',
    ])->assertOk()->assertJsonPath('data.name', 'Renamed');

    $this->deleteJson("/api/v1/budgets/{$budget->id}")->assertNoContent();
});

test('cannot touch other users budgets', function () {
    $foreign = Budget::factory()->for(User::factory()->create())->create([
        'amount' => '100', 'period' => 'monthly', 'start_date' => '2026-07-01',
    ]);

    $this->getJson("/api/v1/budgets/{$foreign->id}")->assertNotFound();
});
