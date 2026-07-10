<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransactionRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $ownedAccount = Rule::exists('accounts', 'id')->where('user_id', $this->user()->id);

        return [
            'type' => ['required', 'in:income,expense,transfer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'account_id' => ['required', $ownedAccount],
            'to_account_id' => ['nullable', 'required_if:type,transfer', $ownedAccount, 'different:account_id'],
            'category_id' => ['nullable', Rule::exists('categories', 'id')->where('user_id', $this->user()->id)],
            'note' => ['nullable', 'string', 'max:255'],
            'transacted_at' => ['required', 'date'],
        ];
    }
}
