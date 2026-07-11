<?php

namespace App\Actions\Accounts;

use App\Exceptions\AccountHasTransactionsException;
use App\Models\Account;

class DeleteAccount
{
    /**
     * @throws AccountHasTransactionsException
     */
    public function handle(Account $account): void
    {
        if ($account->hasTransactions()) {
            throw new AccountHasTransactionsException;
        }

        $account->delete();
    }
}
