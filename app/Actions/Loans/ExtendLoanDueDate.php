<?php

namespace App\Actions\Loans;

use App\Models\Loan;
use App\Models\LoanDateExtension;
use Illuminate\Support\Facades\DB;

class ExtendLoanDueDate
{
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
