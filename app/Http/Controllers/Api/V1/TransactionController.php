<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Transactions\SaveTransaction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\TransactionRequest;
use App\Http\Resources\TransactionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class TransactionController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string'],
            'type' => ['nullable', 'in:income,expense,transfer'],
            'account_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'sort' => ['nullable', 'in:note,account,transacted_at,amount'],
            'direction' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $sort = $validated['sort'] ?? 'transacted_at';
        $direction = $validated['direction'] ?? 'desc';

        $transactions = $request->user()->transactions()
            ->with(['category', 'account', 'toAccount'])
            ->when($validated['search'] ?? null, fn ($q, $search) => $q->where('note', 'like', "%{$search}%"))
            ->when($validated['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($validated['account_id'] ?? null, fn ($q, $id) => $q->where('account_id', $id))
            ->when($validated['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($validated['date_from'] ?? null, fn ($q, $date) => $q->where('transacted_at', '>=', $date))
            ->when($validated['date_to'] ?? null, fn ($q, $date) => $q->where('transacted_at', '<=', $date))
            ->when(
                $sort === 'account',
                fn ($q) => $q->join('accounts', 'accounts.id', '=', 'transactions.account_id')
                    ->orderBy('accounts.name', $direction)
                    ->select('transactions.*'),
                fn ($q) => $q->orderBy($sort, $direction),
            )
            ->orderBy('transactions.id', $direction)
            ->paginate($validated['per_page'] ?? 15);

        return TransactionResource::collection($transactions);
    }

    public function store(TransactionRequest $request, SaveTransaction $saver): JsonResponse
    {
        $transaction = $saver->handle($request->user(), $request->validated());

        return TransactionResource::make($transaction->load(['account', 'toAccount', 'category']))
            ->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id): TransactionResource
    {
        return TransactionResource::make(
            $request->user()->transactions()->with(['account', 'toAccount', 'category'])->findOrFail($id),
        );
    }

    public function update(TransactionRequest $request, int $id, SaveTransaction $saver): JsonResponse
    {
        $existing = $request->user()->transactions()->findOrFail($id);
        $this->authorize('update', $existing);

        $transaction = $saver->handle($request->user(), $request->validated(), $existing);

        // The action deletes + recreates, so the model's wasRecentlyCreated flag
        // is true and JsonResource would otherwise auto-calculate a 201 status.
        // A PUT that replaces a resource in place should report 200.
        return TransactionResource::make($transaction->load(['account', 'toAccount', 'category']))
            ->response()->setStatusCode(200);
    }

    public function destroy(Request $request, int $id): Response
    {
        $transaction = $request->user()->transactions()->findOrFail($id);
        $this->authorize('delete', $transaction);

        $transaction->delete();

        return response()->noContent();
    }
}
