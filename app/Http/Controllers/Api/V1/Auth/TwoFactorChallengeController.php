<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\IssueDeviceToken;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

class TwoFactorChallengeController extends Controller
{
    public function store(Request $request, IssueDeviceToken $issuer): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['nullable', 'required_without:recovery_code', 'string'],
            'recovery_code' => ['nullable', 'required_without:code', 'string'],
            'device_name' => ['required', 'string', 'max:255'],
        ]);

        $user = $request->user();

        if (! $this->verify($user, $validated)) {
            throw ValidationException::withMessages([
                'code' => __('The provided two factor authentication code was invalid.'),
            ]);
        }

        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'token' => $issuer->handle($user, $validated['device_name']),
            'user' => UserResource::make($user),
        ]);
    }

    /**
     * @param  array{code?: string|null, recovery_code?: string|null}  $validated
     */
    private function verify(User $user, array $validated): bool
    {
        if (! empty($validated['code'])) {
            return app(TwoFactorAuthenticationProvider::class)->verify(
                decrypt($user->two_factor_secret),
                $validated['code'],
            );
        }

        $recoveryCode = $validated['recovery_code'] ?? null;

        if ($recoveryCode === null) {
            return false;
        }

        $codes = json_decode(decrypt($user->two_factor_recovery_codes), true) ?? [];

        if (! in_array($recoveryCode, $codes, true)) {
            return false;
        }

        $user->forceFill([
            'two_factor_recovery_codes' => encrypt(json_encode(
                array_values(array_diff($codes, [$recoveryCode])),
            )),
        ])->save();

        return true;
    }
}
