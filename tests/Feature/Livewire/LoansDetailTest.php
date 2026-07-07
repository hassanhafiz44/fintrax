<?php

use App\Models\Loan;
use App\Models\LoanDateExtension;
use App\Models\LoanPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

test('opening the detail modal loads the loan and its payments', function () {
    $user = User::factory()->create();
    $loan = Loan::factory()->for($user)->create(['contact_name' => 'Detail Dana', 'amount' => 1000, 'remaining' => 700]);
    LoanPayment::factory()->for($loan)->create(['amount' => 300, 'paid_at' => '2026-02-01', 'note' => 'First chunk']);

    Livewire::actingAs($user)
        ->test('pages::loans.detail')
        ->call('open', $loan->id)
        ->assertSet('showing', true)
        ->assertSee('Detail Dana')
        ->assertSee('First chunk');
});

test('a non-owner cannot open the detail modal', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $loan = Loan::factory()->for($owner)->create();

    expect(fn () => Livewire::actingAs($intruder)
        ->test('pages::loans.detail')
        ->call('open', $loan->id))->toThrow(ModelNotFoundException::class);
});

test('payments render newest first with a correct running balance', function () {
    $user = User::factory()->create();
    $loan = Loan::factory()->for($user)->create(['amount' => 1000, 'remaining' => 400]);

    // Created out of chronological order to prove sorting drives the running balance.
    LoanPayment::factory()->for($loan)->create(['amount' => 200, 'paid_at' => '2026-03-01']);
    LoanPayment::factory()->for($loan)->create(['amount' => 100, 'paid_at' => '2026-01-01']);
    LoanPayment::factory()->for($loan)->create(['amount' => 300, 'paid_at' => '2026-02-01']);

    $rows = Livewire::actingAs($user)
        ->test('pages::loans.detail')
        ->call('open', $loan->id)
        ->get('paymentRows');

    // Newest → oldest for display.
    expect($rows->pluck('amount')->all())->toBe([200.0, 300.0, 100.0]);

    // Running balance after each payment, oldest→newest: 900, 600, 400.
    // Displayed newest→oldest, so: 400, 600, 900.
    expect($rows->pluck('balance')->all())->toBe([400.0, 600.0, 900.0]);
});

test('running balance breaks paid_at ties by id', function () {
    $user = User::factory()->create();
    $loan = Loan::factory()->for($user)->create(['amount' => 1000, 'remaining' => 400]);

    $first = LoanPayment::factory()->for($loan)->create(['amount' => 100, 'paid_at' => '2026-02-01']);
    $second = LoanPayment::factory()->for($loan)->create(['amount' => 500, 'paid_at' => '2026-02-01']);

    $rows = Livewire::actingAs($user)
        ->test('pages::loans.detail')
        ->call('open', $loan->id)
        ->get('paymentRows');

    // Oldest→newest by id: first(100) → 900, second(500) → 400.
    // Displayed newest→oldest: second then first.
    expect($rows->pluck('id')->all())->toBe([$second->id, $first->id]);
    expect($rows->pluck('balance')->all())->toBe([400.0, 900.0]);
});

test('a loan with no payments shows the empty state', function () {
    $user = User::factory()->create();
    $loan = Loan::factory()->for($user)->create();

    Livewire::actingAs($user)
        ->test('pages::loans.detail')
        ->call('open', $loan->id)
        ->assertSee('No payments yet');
});

test('date extensions render inside the detail modal', function () {
    $user = User::factory()->create();
    $loan = Loan::factory()->for($user)->create();
    LoanDateExtension::factory()->for($loan)->create(['reason' => 'Needed more time']);

    Livewire::actingAs($user)
        ->test('pages::loans.detail')
        ->call('open', $loan->id)
        ->assertSee('Needed more time');
});

test('the modal empties gracefully if the loan is deleted while open', function () {
    $user = User::factory()->create();
    $loan = Loan::factory()->for($user)->create(['contact_name' => 'Vanishing Vera']);

    $component = Livewire::actingAs($user)
        ->test('pages::loans.detail')
        ->call('open', $loan->id)
        ->assertSee('Vanishing Vera');

    $loan->delete();

    // A refresh event must not throw (no findOrFail on a missing loan) and
    // the flyout should render empty rather than a 500.
    $component->call('refresh')
        ->assertOk()
        ->assertDontSee('Vanishing Vera');
});
