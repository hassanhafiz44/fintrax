<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Accounts\DeleteAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AccountRequest;
use App\Http\Resources\AccountResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class AccountController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return AccountResource::collection(
            $request->user()->accounts()->orderByDesc('is_default')->orderBy('name')->get(),
        );
    }

    public function store(AccountRequest $request): JsonResponse
    {
        $account = $request->user()->accounts()->create([
            ...$request->safe()->except('is_default'),
            'is_default' => false,
        ]);

        return AccountResource::make($account)->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id): AccountResource
    {
        return AccountResource::make($request->user()->accounts()->findOrFail($id));
    }

    public function update(AccountRequest $request, int $id): AccountResource
    {
        $account = $request->user()->accounts()->findOrFail($id);
        $this->authorize('update', $account);

        DB::transaction(function () use ($request, $account): void {
            // `is_default` is only ever *promoted* through this endpoint: passing
            // it true clears the flag on every other account and sets this one.
            // We never write a false through, so a client can't unset the last
            // default and leave the user with zero default accounts.
            $data = $request->safe()->except('is_default');

            if ($request->boolean('is_default')) {
                $request->user()->accounts()->update(['is_default' => false]);
                $data['is_default'] = true;
            }

            $account->update($data);
        });

        return AccountResource::make($account->refresh());
    }

    public function destroy(Request $request, int $id, DeleteAccount $deleter): Response
    {
        $account = $request->user()->accounts()->findOrFail($id);
        $this->authorize('delete', $account);

        $deleter->handle($account);

        return response()->noContent();
    }
}
