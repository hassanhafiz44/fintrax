<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Fortify\CreateNewUser;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RegisterController extends Controller
{
    public function store(Request $request, CreateNewUser $creator): JsonResponse
    {
        $request->validate([
            'device_name' => ['required', 'string', 'max:255'],
        ]);

        $user = $creator->create($request->all());

        event(new Registered($user));

        return response()->json([
            'token' => $user->createToken($request->device_name)->plainTextToken,
            'user' => UserResource::make($user),
        ], 201);
    }
}
