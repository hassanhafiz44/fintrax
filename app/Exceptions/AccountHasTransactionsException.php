<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountHasTransactionsException extends Exception
{
    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => __('This account has transactions. Delete or move them before removing the account.'),
            'code' => 'account_has_transactions',
        ], 409);
    }
}
