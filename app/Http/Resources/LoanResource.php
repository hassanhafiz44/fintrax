<?php

namespace App\Http\Resources;

use App\Models\Loan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Loan */
class LoanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'contact_name' => $this->contact_name,
            'direction' => $this->direction,
            'amount' => $this->amount,
            'remaining' => $this->remaining,
            'progress_percent' => $this->progress_percent,
            'loaned_at' => $this->loaned_at?->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'status' => $this->status,
            'is_overdue' => $this->isOverdue(),
            'note' => $this->note,
            'account_id' => $this->account_id,
            'account' => AccountResource::make($this->whenLoaded('account')),
            'payments' => LoanPaymentResource::collection($this->whenLoaded('payments')),
            'date_extensions' => LoanDateExtensionResource::collection($this->whenLoaded('dateExtensions')),
            'created_at' => $this->created_at,
        ];
    }
}
