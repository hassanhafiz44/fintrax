<?php

namespace App\Actions\Transactions;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaveTransaction
{
    /**
     * Create a transaction, or replace an existing one (delete + recreate) so
     * TransactionObserver stays the single source of truth for balance
     * side-effects. Runs in one DB transaction: a mid-sequence failure must
     * never leave account balances drifted.
     *
     * @param  array<string, mixed>  $data  Validated payload: type, amount, account_id, to_account_id?, category_id?, note?, transacted_at
     */
    public function handle(User $user, array $data, ?Transaction $existing = null): Transaction
    {
        return DB::transaction(function () use ($user, $data, $existing): Transaction {
            $existing?->delete();

            return $user->transactions()->create([
                ...$data,
                'category_id' => ($data['category_id'] ?? null) ?: null,
                'to_account_id' => ($data['to_account_id'] ?? null) ?: null,
            ]);
        });
    }
}
