<?php

namespace App\Http\Resources;

use App\Models\LoanDateExtension;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LoanDateExtension */
class LoanDateExtensionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'previous_due_date' => $this->previous_due_date?->toDateString(),
            'new_due_date' => $this->new_due_date->toDateString(),
            'reason' => $this->reason,
            'extended_at' => $this->extended_at,
            'created_at' => $this->created_at,
        ];
    }
}
