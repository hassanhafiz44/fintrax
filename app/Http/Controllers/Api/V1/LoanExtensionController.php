<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Loans\ExtendLoanDueDate;
use App\Http\Controllers\Controller;
use App\Http\Resources\LoanDateExtensionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoanExtensionController extends Controller
{
    public function __invoke(Request $request, int $loan, ExtendLoanDueDate $extender): JsonResponse
    {
        $loanModel = $request->user()->loans()->findOrFail($loan);
        $this->authorize('update', $loanModel);

        abort_if($loanModel->status !== 'active', 403);

        $validated = $request->validate([
            'new_due_date' => array_filter([
                'required',
                'date',
                $loanModel->due_date ? 'after:'.$loanModel->due_date->format('Y-m-d') : null,
            ]),
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $extension = $extender->handle($loanModel, $validated['new_due_date'], $validated['reason'] ?? null);

        return LoanDateExtensionResource::make($extension)->response()->setStatusCode(201);
    }
}
