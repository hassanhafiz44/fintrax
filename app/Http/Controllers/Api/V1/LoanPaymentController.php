<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Loans\RecordLoanPayment;
use App\Http\Controllers\Controller;
use App\Http\Resources\LoanPaymentResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LoanPaymentController extends Controller
{
    public function __invoke(Request $request, int $loan, RecordLoanPayment $recorder): JsonResponse
    {
        $loanModel = $request->user()->loans()->findOrFail($loan);
        $this->authorize('update', $loanModel);

        abort_if($loanModel->status !== 'active', 403);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:'.$loanModel->remaining],
            'note' => ['nullable', 'string', 'max:255'],
            'paid_at' => ['required', 'date'],
            'account_id' => ['nullable', Rule::exists('accounts', 'id')->where('user_id', $request->user()->id)],
        ]);

        $payment = $recorder->handle($loanModel, $validated);

        return LoanPaymentResource::make($payment)->response()->setStatusCode(201);
    }
}
