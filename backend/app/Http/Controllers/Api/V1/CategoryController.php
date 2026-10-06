<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Categories\StoreCategoryRequest;
use App\Http\Requests\Categories\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Support\ApiResponse;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Category::class);

        $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $categories = Category::query()
            ->forCompany(CompanyContext::id($request))
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%'.addcslashes($request->string('q')->toString(), '%_\\').'%'))
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::paginated($categories, CategoryResource::class);
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = new Category($request->validated());
        $category->company_id = CompanyContext::id($request);
        $category->save();

        return ApiResponse::created(new CategoryResource($category->refresh()), 'Category created');
    }

    public function show(Category $category): JsonResponse
    {
        Gate::authorize('view', $category);

        return ApiResponse::success(new CategoryResource($category));
    }

    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $category->update($request->validated());

        return ApiResponse::success(new CategoryResource($category), 'Category updated');
    }

    public function destroy(Category $category): JsonResponse
    {
        Gate::authorize('delete', $category);

        // TASK-006: block deleting a category that still has products (FK restrict + 409).
        $category->delete();

        return ApiResponse::success(null, 'Category deleted');
    }
}
