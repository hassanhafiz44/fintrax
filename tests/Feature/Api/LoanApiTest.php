<?php

use App\Models\Account;
use App\Models\Loan;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user, ['*']);
});

test('creates a loan without disbursement', function () {
    $this->postJson('/api/v1/loans', [
        'contact_name' => 'Farukh',
        'direction' => 'lent',
        'amount' => '5000',
        'loaned_at' => '2026-07-01',
        'due_date' => '2026-08-01',
    ])->assertCreated()
        ->assertJsonPath('data.remaining', '5000.00')
        ->assertJsonPath('data.status', 'active');
});

test('lent loan with account disburses from the account', function () {
    $account = Account::factory()->for($this->user)->create(['balance' => '10000']);

    $this->postJson('/api/v1/loans', [
        'contact_name' => 'Ali',
        'direction' => 'lent',
        'amount' => '2000',
        'loaned_at' => '2026-07-01',
        'account_id' => $account->id,
    ])->assertCreated();

    expect((string) $account->fresh()->balance)->toBe('8000.00');
});

test('borrowed loan with account adds to the account', function () {
    $account = Account::factory()->for($this->user)->create(['balance' => '0']);

    $this->postJson('/api/v1/loans', [
        'contact_name' => 'Bank',
        'direction' => 'borrowed',
        'amount' => '3000',
        'loaned_at' => '2026-07-01',
        'account_id' => $account->id,
    ])->assertCreated();

    expect((string) $account->fresh()->balance)->toBe('3000.00');
});

test('validates loan input', function () {
    $this->postJson('/api/v1/loans', [
        'contact_name' => '',
        'direction' => 'stolen',
        'amount' => '-5',
        'loaned_at' => now()->addDay()->toDateString(),
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['contact_name', 'direction', 'amount', 'loaned_at']);
});

test('index filters by status and direction', function () {
    Loan::factory()->for($this->user)->create([
        'direction' => 'lent', 'status' => 'active', 'amount' => '100', 'remaining' => '100',
    ]);
    Loan::factory()->for($this->user)->create([
        'direction' => 'borrowed', 'status' => 'settled', 'amount' => '200', 'remaining' => '0',
    ]);

    $this->getJson('/api/v1/loans?status=active')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/loans?direction=borrowed')->assertOk()->assertJsonCount(1, 'data');
});

test('show includes payments and date extensions', function () {
    $loan = Loan::factory()->for($this->user)->create([
        'amount' => '1000', 'remaining' => '1000', 'status' => 'active',
    ]);

    $this->getJson("/api/v1/loans/{$loan->id}")
        ->assertOk()
        ->assertJsonStructure(['data' => ['id', 'payments', 'date_extensions', 'progress_percent', 'is_overdue']]);
});

test('editing amount preserves the web remaining recalculation', function () {
    $loan = Loan::factory()->for($this->user)->create([
        'contact_name' => 'Farukh', 'direction' => 'lent',
        'amount' => '1000', 'remaining' => '600', 'status' => 'active',
        'loaned_at' => '2026-07-01',
    ]);

    $this->putJson("/api/v1/loans/{$loan->id}", [
        'contact_name' => 'Farukh',
        'direction' => 'lent',
        'amount' => '1200',
        'loaned_at' => '2026-07-01',
    ])->assertOk();

    // Payments already made are preserved: alreadyPaid = oldAmount - oldRemaining
    // (1000 - 600 = 400), so new remaining = newAmount - alreadyPaid (1200 - 400).
    expect((string) $loan->fresh()->remaining)->toBe('800.00');
});

test('cannot touch other users loans', function () {
    $foreign = Loan::factory()->for(User::factory()->create())->create([
        'amount' => '100', 'remaining' => '100',
    ]);

    $this->getJson("/api/v1/loans/{$foreign->id}")->assertNotFound();
    $this->deleteJson("/api/v1/loans/{$foreign->id}")->assertNotFound();
});

test('deletes a loan', function () {
    $loan = Loan::factory()->for($this->user)->create(['amount' => '100', 'remaining' => '100']);

    $this->deleteJson("/api/v1/loans/{$loan->id}")->assertNoContent();
    $this->assertDatabaseMissing('loans', ['id' => $loan->id]);
});
