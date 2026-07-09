<?php

namespace App\Actions\Auth;

use App\Models\User;

class IssueDeviceToken
{
    /**
     * Issue a full-ability API token for a device, replacing any prior token
     * with the same device name so each device holds at most one token.
     */
    public function handle(User $user, string $deviceName): string
    {
        $user->tokens()->where('name', $deviceName)->delete();

        return $user->createToken($deviceName)->plainTextToken;
    }
}
