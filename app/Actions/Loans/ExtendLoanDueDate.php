<?php

namespace App\Actions\Loans;

use App\Models\Loan;
use App\Models\LoanDateExtension;
use Illuminate\Support\Facades\DB;

class ExtendLoanDueDate
{
    /**
     * Extend a loan's due date, recording the change history. Wrapped in a
     * transaction so the extension record and the loan update commit together.
     *
     * @param  Loan  $loan  The loan whose due date is being extended
     * @param  string  $newDueDate  The new due date (Y-m-d)
     * @param  string|null  $reason  Optional reason for the extension
     */
    public function handle(Loan $loan, string $newDueDate, ?string $reason = null): LoanDateExtension
    {
        return DB::transaction(function () use ($loan, $newDueDate, $reason): LoanDateExtension {
            $extension = $loan->dateExtensions()->create([
                'previous_due_date' => $loan->due_date,
                'new_due_date' => $newDueDate,
                'reason' => $reason,
            ]);

            $loan->update(['due_date' => $newDueDate]);

            return $extension;
        });
    }
}
