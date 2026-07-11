<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\IssueDeviceToken;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function store(Request $request, IssueDeviceToken $issuer): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:255'],
        ]);

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        if ($user->two_factor_secret && $user->two_factor_confirmed_at) {
            $user->tokens()->where('name', '2fa-challenge')->delete();

            return response()->json([
                'two_factor' => true,
                'challenge_token' => $user->createToken(
                    '2fa-challenge',
                    ['two-factor-challenge'],
                    now()->addMinutes(5),
                )->plainTextToken,
            ]);
        }

        return response()->json([
            'token' => $issuer->handle($user, $request->device_name),
            'user' => UserResource::make($user),
        ]);
    }
}
