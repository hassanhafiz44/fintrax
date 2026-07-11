<?php

use App\Models\Account;
use App\Models\Loan;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user, ['*']);
    $this->loan = Loan::factory()->for($this->user)->create([
        'direction' => 'lent', 'amount' => '1000', 'remaining' => '1000',
        'status' => 'active', 'loaned_at' => '2026-07-01',
    ]);
});

test('records a payment and decrements remaining', function () {
    $this->postJson("/api/v1/loans/{$this->loan->id}/payments", [
        'amount' => '400',
        'paid_at' => '2026-07-05',
        'note' => 'first installment',
    ])->assertCreated()->assertJsonPath('data.amount', '400.00');

    expect((string) $this->loan->fresh()->remaining)->toBe('600.00')
        ->and($this->loan->fresh()->status)->toBe('active');
});

test('full payment auto-settles the loan', function () {
    $this->postJson("/api/v1/loans/{$this->loan->id}/payments", [
        'amount' => '1000',
        'paid_at' => '2026-07-05',
    ])->assertCreated();

    expect($this->loan->fresh()->status)->toBe('settled');
});

test('payment above remaining is rejected', function () {
    $this->postJson("/api/v1/loans/{$this->loan->id}/payments", [
        'amount' => '1500',
        'paid_at' => '2026-07-05',
    ])->assertUnprocessable()->assertJsonValidationErrors(['amount']);
});

test('payment with account credits it for a lent loan', function () {
    $account = Account::factory()->for($this->user)->create(['balance' => '0']);

    $this->postJson("/api/v1/loans/{$this->loan->id}/payments", [
        'amount' => '250',
        'paid_at' => '2026-07-05',
        'account_id' => $account->id,
    ])->assertCreated();

    expect((string) $account->fresh()->balance)->toBe('250.00');
});

test('extends the due date and records history', function () {
    $this->loan->update(['due_date' => '2026-08-01']);

    $this->postJson("/api/v1/loans/{$this->loan->id}/extensions", [
        'new_due_date' => '2026-09-01',
        'reason' => 'asked for more time',
    ])->assertCreated()
        ->assertJsonPath('data.previous_due_date', '2026-08-01')
        ->assertJsonPath('data.new_due_date', '2026-09-01');

    expect($this->loan->fresh()->due_date->toDateString())->toBe('2026-09-01');
    $this->assertDatabaseCount('loan_date_extensions', 1);
});

test('new due date must be after the current one', function () {
    $this->loan->update(['due_date' => '2026-08-01']);

    $this->postJson("/api/v1/loans/{$this->loan->id}/extensions", [
        'new_due_date' => '2026-07-15',
    ])->assertUnprocessable()->assertJsonValidationErrors(['new_due_date']);
});

test('cannot extend a settled loan', function () {
    $this->loan->update(['status' => 'settled']);

    $this->postJson("/api/v1/loans/{$this->loan->id}/extensions", [
        'new_due_date' => '2026-09-01',
    ])->assertForbidden();
});

test('cannot pay other users loans', function () {
    $foreign = Loan::factory()->for(User::factory()->create())->create([
        'amount' => '100', 'remaining' => '100', 'status' => 'active',
    ]);

    $this->postJson("/api/v1/loans/{$foreign->id}/payments", [
        'amount' => '50', 'paid_at' => '2026-07-05',
    ])->assertNotFound();
});
