<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Products\CreateProduct;
use App\Actions\Products\UpdateProduct;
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
    private const LIST_RELATIONS = ['category:id,name', 'brand:id,name', 'unit:id,name', 'defaultVariant'];

    private const DETAIL_RELATIONS = [...self::LIST_RELATIONS, 'variants'];

    public function index(ProductIndexRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);

        $sort = $request->string('sort', 'name')->toString();
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        $products = Product::query()
            ->forCompany(CompanyContext::id($request))
            ->search($request->string('q')->toString())
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->when($request->has('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->has('brand_id'), fn ($q) => $q->where('brand_id', $request->integer('brand_id')))
            ->with(self::LIST_RELATIONS)
            ->withCount('variants')
            ->when(
                $column === 'price',
                fn ($q) => $q->orderByDefaultPrice($direction),
                fn ($q) => $q->orderBy($column, $direction),
            )
            ->orderBy('id')
            ->paginate($request->perPage());

        return ApiResponse::paginated($products, ProductResource::class);
    }

    public function store(StoreProductRequest $request, CreateProduct $create): JsonResponse
    {
        $product = $create->execute(CompanyContext::id($request), $request->validated());

        return ApiResponse::created(new ProductResource($product->load(self::DETAIL_RELATIONS)), 'Product created');
    }

    public function show(Product $product): JsonResponse
    {
        Gate::authorize('view', $product);

        return ApiResponse::success(new ProductResource($product->load(self::DETAIL_RELATIONS)));
    }

    public function update(UpdateProductRequest $request, Product $product, UpdateProduct $update): JsonResponse
    {
        $update->execute($product, $request->validated());

        return ApiResponse::success(
            new ProductResource($product->refresh()->load(self::DETAIL_RELATIONS)),
            'Product updated',
        );
    }

    public function destroy(Product $product): JsonResponse
    {
        Gate::authorize('delete', $product);

        // Soft delete: keeps history for future orders/inventory; variant SKUs stay reserved.
        $product->delete();

        return ApiResponse::success(null, 'Product deleted');
    }
}
