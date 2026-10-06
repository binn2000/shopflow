<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Products\ProductIndexRequest;
use App\Http\Requests\Products\StoreProductRequest;
use App\Http\Requests\Products\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Support\ApiResponse;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ProductController extends Controller
{
    private const RELATIONS = ['category:id,name', 'brand:id,name', 'unit:id,name'];

    public function index(ProductIndexRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);

        $sort = $request->string('sort', 'name')->toString();

        $products = Product::query()
            ->forCompany(CompanyContext::id($request))
            ->search($request->string('q')->toString())
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->when($request->has('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->has('brand_id'), fn ($q) => $q->where('brand_id', $request->integer('brand_id')))
            ->with(self::RELATIONS)
            ->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->orderBy('id')
            ->paginate($request->perPage());

        return ApiResponse::paginated($products, ProductResource::class);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = new Product($request->validated());
        $product->company_id = CompanyContext::id($request);
        $product->save();

        return ApiResponse::created(
            new ProductResource($product->refresh()->load(self::RELATIONS)),
            'Product created',
        );
    }

    public function show(Product $product): JsonResponse
    {
        Gate::authorize('view', $product);

        return ApiResponse::success(new ProductResource($product->load(self::RELATIONS)));
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $product->update($request->validated());

        return ApiResponse::success(new ProductResource($product->load(self::RELATIONS)), 'Product updated');
    }

    public function destroy(Product $product): JsonResponse
    {
        Gate::authorize('delete', $product);

        // Soft delete: keeps history for future orders/inventory; SKU stays reserved.
        $product->delete();

        return ApiResponse::success(null, 'Product deleted');
    }
}
