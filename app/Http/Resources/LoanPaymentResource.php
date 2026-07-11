<?php

namespace App\Http\Resources;

use App\Models\LoanPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LoanPayment */
class LoanPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'amount' => $this->amount,
            'note' => $this->note,
            'paid_at' => $this->paid_at->toDateString(),
            'account_id' => $this->account_id,
            'created_at' => $this->created_at,
        ];
    }
}
