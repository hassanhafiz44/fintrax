<?php

use App\Models\Loan;
use App\Models\LoanPayment;

test('progressPercent is zero when amount is zero', function () {
    $loan = Loan::factory()->create(['amount' => 0, 'remaining' => 0]);

    expect($loan->progressPercent)->toBe(0);
});

test('progressPercent reflects half-paid loan', function () {
    $loan = Loan::factory()->create(['amount' => 1000, 'remaining' => 500]);

    expect($loan->progressPercent)->toBe(50);
});

test('progressPercent is 100 when fully paid', function () {
    $loan = Loan::factory()->create(['amount' => 1000, 'remaining' => 0]);

    expect($loan->progressPercent)->toBe(100);
});

test('progressPercent clamps overpaid loan to 100', function () {
    $loan = Loan::factory()->create(['amount' => 1000, 'remaining' => -200]);

    expect($loan->progressPercent)->toBe(100);
});

test('lastPayment returns the newest payment by paid_at then id', function () {
    $loan = Loan::factory()->create(['amount' => 1000, 'remaining' => 400]);

    LoanPayment::factory()->for($loan)->create(['amount' => 100, 'paid_at' => '2026-01-01']);
    LoanPayment::factory()->for($loan)->create(['amount' => 200, 'paid_at' => '2026-03-01']);
    $sameDay = LoanPayment::factory()->for($loan)->create(['amount' => 300, 'paid_at' => '2026-03-01']);

    // sameDay shares paid_at with the prior payment but has a larger id, so it wins the tie-break.
    expect($loan->lastPayment()->id)->toBe($sameDay->id);
});

test('lastPayment is null when there are no payments', function () {
    $loan = Loan::factory()->create();

    expect($loan->lastPayment())->toBeNull();
});
