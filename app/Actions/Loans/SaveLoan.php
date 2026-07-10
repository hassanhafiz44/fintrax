<?php

namespace App\Actions\Loans;

use App\Models\Loan;
use App\Models\User;

class SaveLoan
{
    /**
     * Create or update a loan. On update, replicates the existing web
     * behavior exactly: apply the field changes first, then re-anchor
     * `remaining` to preserve payments already made. LoanObserver handles
     * the disbursement balance side-effects.
     *
     * @param  array{contact_name: string, direction: string, amount: string|float, loaned_at: string, due_date?: string|null, note?: string|null, account_id?: int|string|null}  $data
     */
    public function handle(User $user, array $data, ?Loan $existing = null): Loan
    {
        $dueDate = ($data['due_date'] ?? null) ?: null;
        $accountId = ($data['account_id'] ?? null) ?: null;

        if ($existing) {
            $existing->update([
                'contact_name' => $data['contact_name'],
                'direction' => $data['direction'],
                'amount' => $data['amount'],
                'loaned_at' => $data['loaned_at'],
                'due_date' => $dueDate,
                'note' => $data['note'] ?? null,
                'account_id' => $accountId,
            ]);

            $alreadyPaid = $existing->amount - $existing->remaining;
            $existing->update(['remaining' => max(0, $data['amount'] - $alreadyPaid)]);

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
