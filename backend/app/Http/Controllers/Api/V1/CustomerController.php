<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CatalogIndexRequest;
use App\Http\Requests\Customers\StoreCustomerRequest;
use App\Http\Requests\Customers\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Support\ApiResponse;
use App\Support\CompanyContext;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CustomerController extends Controller
{
    /** q: name / code / email contains, phone digits contained. phone: exact (normalised) match for the till. */
    public function index(CatalogIndexRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Customer::class);
        $request->validate(['phone' => ['sometimes', 'string', 'max:30']]);

        $customers = Customer::query()
            ->forCompany(CompanyContext::id($request))
            ->search($request->string('q')->toString())
            ->when($request->filled('phone'), fn ($q) => $q->where('phone', Phone::normalize($request->string('phone')->toString())))
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($request->perPage());

        return ApiResponse::paginated($customers, CustomerResource::class);
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $customer = new Customer($request->validated());
        $customer->company_id = CompanyContext::id($request);
        $customer->save(); // code CUS-000001 is assigned by the model

        return ApiResponse::created(new CustomerResource($customer->refresh()), 'Customer created');
    }

    public function show(Customer $customer): JsonResponse
    {
        Gate::authorize('view', $customer);

        return ApiResponse::success(new CustomerResource($customer));
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): JsonResponse
    {
        $customer->update($request->validated());

        return ApiResponse::success(new CustomerResource($customer), 'Customer updated');
    }

    public function destroy(Customer $customer): JsonResponse
    {
        Gate::authorize('delete', $customer);

        // Soft delete: orders keep their customer; phone/email stay reserved (restore from admin).
        $customer->delete();

        return ApiResponse::success(null, 'Customer deleted');
    }
}
