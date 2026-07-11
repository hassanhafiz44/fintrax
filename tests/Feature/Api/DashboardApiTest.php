<?php

use App\Models\Account;
use App\Models\Budget;
use App\Models\Loan;
use App\Models\Transaction;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('dashboard returns all summary blocks', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user, ['*']);

    $account = Account::factory()->for($user)->create(['balance' => '0']);
    $category = $user->categories()->where('type', 'expense')->first();

    Transaction::factory()->for($user)->create([
        'account_id' => $account->id, 'type' => 'income',
        'amount' => '5000', 'transacted_at' => now()->toDateString(),
    ]);
    Transaction::factory()->for($user)->create([
        'account_id' => $account->id, 'type' => 'expense', 'category_id' => $category->id,
        'amount' => '900', 'transacted_at' => now()->toDateString(),
    ]);
    Loan::factory()->for($user)->create([
        'status' => 'active', 'amount' => '1000', 'remaining' => '1000',
    ]);
    Budget::factory()->for($user)->create([
        'category_id' => $category->id, 'amount' => '1000',
        'period' => 'monthly', 'start_date' => now()->startOfMonth()->toDateString(),
        'end_date' => null,
    ]);

    $this->getJson('/api/v1/dashboard')
        ->assertOk()
        ->assertJsonPath('data.month_income', 5000) // whole floats JSON-encode as ints (no JSON_PRESERVE_ZERO_FRACTION)
        ->assertJsonPath('data.month_expense', 900)
        ->assertJsonPath('data.net_this_month', 4100)
        ->assertJsonPath('data.total_balance', 4100)
        ->assertJsonCount(1, 'data.active_loans')
        ->assertJsonCount(1, 'data.budget_alerts') // 900/1000 = 90% >= 80
        ->assertJsonCount(2, 'data.recent_transactions');
});

test('dashboard requires auth', function () {
    $this->getJson('/api/v1/dashboard')->assertUnauthorized();
});
