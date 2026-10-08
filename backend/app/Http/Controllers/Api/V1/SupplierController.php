<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CatalogIndexRequest;
use App\Http\Requests\Suppliers\StoreSupplierRequest;
use App\Http\Requests\Suppliers\UpdateSupplierRequest;
use App\Http\Resources\SupplierResource;
use App\Models\Supplier;
use App\Support\ApiResponse;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Company-scoped suppliers (TASK-018). */
class SupplierController extends Controller
{
    /** q: name / code / contact / email / tax code contains, phone digits contained. */
    public function index(CatalogIndexRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Supplier::class);

        $suppliers = Supplier::query()
            ->forCompany(CompanyContext::id($request))
            ->search($request->string('q')->toString())
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($request->perPage());

        return ApiResponse::paginated($suppliers, SupplierResource::class);
    }

    public function store(StoreSupplierRequest $request): JsonResponse
    {
        $supplier = new Supplier($request->validated());
        $supplier->company_id = CompanyContext::id($request);
        $supplier->save(); // code SUP-000001 is assigned by the model

        return ApiResponse::created(new SupplierResource($supplier->refresh()), 'Supplier created');
    }

    public function show(Supplier $supplier): JsonResponse
    {
        Gate::authorize('view', $supplier);

        return ApiResponse::success(new SupplierResource($supplier));
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier): JsonResponse
    {
        $supplier->update($request->validated());

        return ApiResponse::success(new SupplierResource($supplier), 'Supplier updated');
    }

    public function destroy(Supplier $supplier): JsonResponse
    {
        Gate::authorize('delete', $supplier);

        // Soft delete: purchase orders keep their supplier; the name stays reserved (restore from admin).
        $supplier->delete();

        return ApiResponse::success(null, 'Supplier deleted');
    }
}
