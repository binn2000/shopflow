<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\DeleteCatalogLookup;
use App\Http\Controllers\Controller;
use App\Http\Requests\CatalogIndexRequest;
use App\Http\Requests\Categories\StoreCategoryRequest;
use App\Http\Requests\Categories\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Support\ApiResponse;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    public function index(CatalogIndexRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Category::class);

        $categories = Category::query()
            ->forCompany(CompanyContext::id($request))
            ->nameContains($request->string('q')->toString())
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate($request->perPage());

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

    public function destroy(Category $category, DeleteCatalogLookup $delete): JsonResponse
    {
        Gate::authorize('delete', $category);

        $delete->execute($category, 'category');

        return ApiResponse::success(null, 'Category deleted');
    }
}
