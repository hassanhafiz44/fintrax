<?php

namespace App\Actions\Loans;

use App\Models\Loan;
use App\Models\LoanPayment;
use Illuminate\Support\Facades\DB;

class RecordLoanPayment
{
    /**
     * Record a payment against a loan. LoanPaymentObserver decrements the
     * remaining balance, auto-settles the loan, and applies the optional
     * account balance effect — wrapped so it all commits atomically.
     *
     * @param  array{amount: string|float, paid_at: string, note?: string|null, account_id?: int|string|null}  $data
     */
    public function handle(Loan $loan, array $data): LoanPayment
    {
        return DB::transaction(fn (): LoanPayment => $loan->payments()->create([
            'amount' => $data['amount'],
            'note' => $data['note'] ?? null,
            'paid_at' => $data['paid_at'],
            'account_id' => ($data['account_id'] ?? null) ?: null,
        ]));
    }
}
