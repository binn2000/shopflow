<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Products\ManageVariants;
use App\Http\Controllers\Controller;
use App\Http\Requests\Variants\StoreVariantRequest;
use App\Http\Requests\Variants\UpdateVariantRequest;
use App\Http\Resources\ProductVariantResource;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Nested under /products/{product}; {variant} is scoped to the product (scopeBindings).
 * Reading needs products.view on the product, writing products.update.
 */
class ProductVariantController extends Controller
{
    public function index(Product $product): JsonResponse
    {
        Gate::authorize('view', $product);

        return ApiResponse::success(ProductVariantResource::collection($product->variants()->get()));
    }

    public function store(StoreVariantRequest $request, Product $product, ManageVariants $variants): JsonResponse
    {
        $variant = $variants->create($product, $request->validated());

        return ApiResponse::created(new ProductVariantResource($variant->refresh()), 'Variant created');
    }

    public function show(Product $product, ProductVariant $variant): JsonResponse
    {
        Gate::authorize('view', $product);

        return ApiResponse::success(new ProductVariantResource($variant));
    }

    public function update(UpdateVariantRequest $request, Product $product, ProductVariant $variant, ManageVariants $variants): JsonResponse
    {
        $variant = $variants->update($variant, $request->validated());

        return ApiResponse::success(new ProductVariantResource($variant->refresh()), 'Variant updated');
    }

    public function destroy(Product $product, ProductVariant $variant, ManageVariants $variants): JsonResponse
    {
        Gate::authorize('update', $product);

        $variants->delete($variant);

        return ApiResponse::success(null, 'Variant deleted');
    }
}
