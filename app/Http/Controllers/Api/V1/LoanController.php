<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Loans\SaveLoan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoanRequest;
use App\Http\Resources\LoanResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class LoanController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'status' => ['nullable', 'in:active,settled'],
            'direction' => ['nullable', 'in:lent,borrowed'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $loans = $request->user()->loans()
            ->when($validated['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($validated['direction'] ?? null, fn ($q, $direction) => $q->where('direction', $direction))
            ->orderBy('due_date')
            ->orderBy('id')
            ->paginate($validated['per_page'] ?? 15);

        return LoanResource::collection($loans);
    }

    public function store(LoanRequest $request, SaveLoan $saver): JsonResponse
    {
        $loan = $saver->handle($request->user(), $request->validated());

        return LoanResource::make($loan)->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id): LoanResource
    {
        return LoanResource::make(
            $request->user()->loans()
                ->with(['account', 'payments', 'dateExtensions'])
                ->findOrFail($id),
        );
    }

    public function update(LoanRequest $request, int $id, SaveLoan $saver): LoanResource
    {
        $loan = $request->user()->loans()->findOrFail($id);
        $this->authorize('update', $loan);

        return LoanResource::make($saver->handle($request->user(), $request->validated(), $loan));
    }

    public function destroy(Request $request, int $id): Response
    {
        $loan = $request->user()->loans()->findOrFail($id);
        $this->authorize('delete', $loan);

        $loan->delete();

        return response()->noContent();
    }
}
