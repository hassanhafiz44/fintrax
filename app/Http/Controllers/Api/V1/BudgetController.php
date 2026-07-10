<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BudgetRequest;
use App\Http\Resources\BudgetResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class BudgetController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return BudgetResource::collection(
            $request->user()->budgets()->with('category')->orderBy('start_date')->get(),
        );
    }

    public function store(BudgetRequest $request): JsonResponse
    {
        $budget = $request->user()->budgets()->create($this->payload($request));

        return BudgetResource::make($budget->load('category'))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id): BudgetResource
    {
        return BudgetResource::make(
            $request->user()->budgets()->with('category')->findOrFail($id),
        );
    }

    public function update(BudgetRequest $request, int $id): BudgetResource
    {
        $budget = $request->user()->budgets()->findOrFail($id);
        $this->authorize('update', $budget);

        $budget->update($this->payload($request));

        return BudgetResource::make($budget->refresh()->load('category'));
    }

    public function destroy(Request $request, int $id): Response
    {
        $budget = $request->user()->budgets()->findOrFail($id);
        $this->authorize('delete', $budget);

        $budget->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(BudgetRequest $request): array
    {
        $validated = $request->validated();

        return [
            ...$validated,
            'category_id' => ($validated['category_id'] ?? null) ?: null,
            'end_date' => ($validated['end_date'] ?? null) ?: null,
        ];
    }
}
