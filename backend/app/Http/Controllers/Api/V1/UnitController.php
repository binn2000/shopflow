<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\DeleteCatalogLookup;
use App\Http\Controllers\Controller;
use App\Http\Requests\CatalogIndexRequest;
use App\Http\Requests\Units\StoreUnitRequest;
use App\Http\Requests\Units\UpdateUnitRequest;
use App\Http\Resources\UnitResource;
use App\Models\Unit;
use App\Support\ApiResponse;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class UnitController extends Controller
{
    public function index(CatalogIndexRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Unit::class);

        $units = Unit::query()
            ->forCompany(CompanyContext::id($request))
            ->nameContains($request->string('q')->toString())
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderBy('name')
            ->paginate($request->perPage());

        return ApiResponse::paginated($units, UnitResource::class);
    }

    public function store(StoreUnitRequest $request): JsonResponse
    {
        $unit = new Unit($request->validated());
        $unit->company_id = CompanyContext::id($request);
        $unit->save();

        return ApiResponse::created(new UnitResource($unit->refresh()), 'Unit created');
    }

    public function show(Unit $unit): JsonResponse
    {
        Gate::authorize('view', $unit);

        return ApiResponse::success(new UnitResource($unit));
    }

    public function update(UpdateUnitRequest $request, Unit $unit): JsonResponse
    {
        $unit->update($request->validated());

        return ApiResponse::success(new UnitResource($unit), 'Unit updated');
    }

    public function destroy(Unit $unit, DeleteCatalogLookup $delete): JsonResponse
    {
        Gate::authorize('delete', $unit);

        $delete->execute($unit, 'unit');

        return ApiResponse::success(null, 'Unit deleted');
    }
}
