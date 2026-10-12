<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\CatalogIndexRequest;
use App\Http\Requests\Customers\StoreCustomerRequest;
use App\Http\Requests\Customers\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\OrderResource;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\CompanyContext;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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

    /**
     * Purchase history (ADR-027): the customer's orders, newest first. Only orders of stores the user can
     * access are shown (a customer belongs to the company, their sales to its stores); needs orders.view too.
     */
    public function orders(Request $request, Customer $customer): JsonResponse
    {
        Gate::authorize('view', $customer);
        Gate::authorize('orders.view');
        $request->validate([
            'status' => ['sometimes', 'in:'.implode(',', array_column(OrderStatus::cases(), 'value'))],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $orders = $this->customerOrders($request, $customer)
            ->when($request->has('status'), fn (Builder $b) => $b->where('status', $request->string('status')->toString()))
            ->with(['store', 'customer', 'cashier:id,name'])
            ->withCount('items')
            ->withSum('returns', 'refund_amount')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::paginated($orders, OrderResource::class);
    }

    /** Totals over the same visible orders: spent = completed orders − refunds of returns. */
    public function summary(Request $request, Customer $customer): JsonResponse
    {
        Gate::authorize('view', $customer);
        Gate::authorize('orders.view');

        $orders = $this->customerOrders($request, $customer);
        $completed = (clone $orders)->where('status', OrderStatus::Completed);
        $count = (clone $completed)->count();
        $total = (int) (clone $completed)->sum('total');
        $returned = (int) DB::table('order_returns')
            ->whereIn('order_id', (clone $completed)->select('id'))
            ->sum('refund_amount');

        return ApiResponse::success([
            'orders_count' => $count,
            'cancelled_count' => (clone $orders)->where('status', OrderStatus::Cancelled)->count(),
            'total_spent' => $total - $returned,
            'returned_total' => $returned,
            'average_order_value' => $count > 0 ? intdiv($total, $count) : 0,
            'first_order_at' => (clone $orders)->min('created_at') ? Carbon::parse((clone $orders)->min('created_at'))->toIso8601String() : null,
            'last_order_at' => (clone $orders)->max('created_at') ? Carbon::parse((clone $orders)->max('created_at'))->toIso8601String() : null,
        ]);
    }

    /** @return Builder<Order> */
    private function customerOrders(Request $request, Customer $customer): Builder
    {
        /** @var User $user */
        $user = $request->user();

        return Order::query()
            ->where('customer_id', $customer->id)
            ->whereIn('store_id', $user->accessibleStores()->select('stores.id'));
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
