<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CategoryRequest;
use App\Http\Resources\CategoryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CategoryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'type' => ['nullable', 'in:income,expense'],
        ]);

        return CategoryResource::collection(
            $request->user()->categories()
                ->when($validated['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
                ->orderBy('name')
                ->get(),
        );
    }

    public function store(CategoryRequest $request): JsonResponse
    {
        $category = $request->user()->categories()->create([
            ...$request->validated(),
            'is_system' => false,
        ]);

        return CategoryResource::make($category)->response()->setStatusCode(201);
    }

    public function update(CategoryRequest $request, int $id): CategoryResource
    {
        $category = $request->user()->categories()->findOrFail($id);
        $this->authorize('update', $category);

        $category->update($request->validated());

        return CategoryResource::make($category->refresh());
    }

    public function destroy(Request $request, int $id): Response
    {
        $category = $request->user()->categories()->findOrFail($id);
        $this->authorize('delete', $category);

        $category->delete();

        return response()->noContent();
    }
}
