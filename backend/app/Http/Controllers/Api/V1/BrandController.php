<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\DeleteCatalogLookup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Brands\StoreBrandRequest;
use App\Http\Requests\Brands\UpdateBrandRequest;
use App\Http\Requests\CatalogIndexRequest;
use App\Http\Resources\BrandResource;
use App\Models\Brand;
use App\Support\ApiResponse;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class BrandController extends Controller
{
    public function index(CatalogIndexRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Brand::class);

        $brands = Brand::query()
            ->forCompany(CompanyContext::id($request))
            ->nameContains($request->string('q')->toString())
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderBy('name')
            ->paginate($request->perPage());

        return ApiResponse::paginated($brands, BrandResource::class);
    }

    public function store(StoreBrandRequest $request): JsonResponse
    {
        $brand = new Brand($request->validated());
        $brand->company_id = CompanyContext::id($request);
        $brand->save();

        return ApiResponse::created(new BrandResource($brand->refresh()), 'Brand created');
    }

    public function show(Brand $brand): JsonResponse
    {
        Gate::authorize('view', $brand);

        return ApiResponse::success(new BrandResource($brand));
    }

    public function update(UpdateBrandRequest $request, Brand $brand): JsonResponse
    {
        $brand->update($request->validated());

        return ApiResponse::success(new BrandResource($brand), 'Brand updated');
    }

    public function destroy(Brand $brand, DeleteCatalogLookup $delete): JsonResponse
    {
        Gate::authorize('delete', $brand);

        $delete->execute($brand, 'brand');

        return ApiResponse::success(null, 'Brand deleted');
    }
}
