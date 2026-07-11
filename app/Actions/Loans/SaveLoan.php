<?php

namespace App\Actions\Loans;

use App\Models\Loan;
use App\Models\User;

class SaveLoan
{
    /**
     * Create or update a loan. On update, preserves payments already made:
     * the amount paid so far is derived from the *original* amount minus the
     * original remaining, then `remaining` is recomputed as the new amount
     * minus that already-paid total. LoanObserver handles the disbursement
     * balance side-effects.
     *
     * @param  array<string, mixed>  $data  Validated payload: contact_name, direction, amount, loaned_at, due_date?, note?, account_id?
     */
    public function handle(User $user, array $data, ?Loan $existing = null): Loan
    {
        $dueDate = ($data['due_date'] ?? null) ?: null;
        $accountId = ($data['account_id'] ?? null) ?: null;

        if ($existing) {
            $alreadyPaid = (float) $existing->amount - (float) $existing->remaining;

            $existing->update([
                'contact_name' => $data['contact_name'],
                'direction' => $data['direction'],
                'amount' => $data['amount'],
                'loaned_at' => $data['loaned_at'],
                'due_date' => $dueDate,
                'note' => $data['note'] ?? null,
                'account_id' => $accountId,
                'remaining' => max(0, (float) $data['amount'] - $alreadyPaid),
            ]);

            return $existing->refresh();
        }

        return $user->loans()->create([
            ...$data,
            'due_date' => $dueDate,
            'account_id' => $accountId,
            'remaining' => $data['amount'],
            'status' => 'active',
        ]);
    }
}
