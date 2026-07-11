<?php

namespace App\Actions\Auth;

use App\Models\User;

class IssueDeviceToken
{
    /**
     * Number of days before an issued device token expires and the user must
     * re-authenticate. Set per-token so it does not affect the short-lived
     * 2FA challenge token (whose own expiry is set at issue time).
     */
    private const EXPIRY_DAYS = 30;

    /**
     * Issue a full-ability API token for a device, replacing any prior token
     * with the same device name so each device holds at most one token.
     */
    public function handle(User $user, string $deviceName): string
    {
        $user->tokens()->where('name', $deviceName)->delete();

        return $user->createToken($deviceName, ['*'], now()->addDays(self::EXPIRY_DAYS))->plainTextToken;
    }
}
