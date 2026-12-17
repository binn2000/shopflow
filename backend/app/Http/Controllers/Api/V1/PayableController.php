<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Purchasing\RecordSupplierPayment;
use App\Actions\Purchasing\UpdateSupplierPayment;
use App\Actions\Purchasing\VoidSupplierPayment;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Purchasing\StoreSupplierPaymentRequest;
use App\Http\Requests\Purchasing\UpdateSupplierPaymentRequest;
use App\Http\Resources\SupplierPaymentResource;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Purchasing\Payables;
use App\Reports\ReportPeriod;
use App\Support\ApiResponse;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * What is owed to suppliers (ADR-027): company-wide, permission payables.view; paying needs payables.pay.
 */
class PayableController extends Controller
{
    /** Suppliers with a movement and their figures; `owing=1` keeps only those we still owe money. */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('payables.view');
        $request->validate(['owing' => ['sometimes', 'boolean']]);

        $rows = Payables::forCompany(CompanyContext::id($request));
        if ($request->boolean('owing')) {
            $rows = array_values(array_filter($rows, fn (array $r) => $r['balance'] > 0));
        }

        return ApiResponse::success([
            'suppliers' => $rows,
            'total_owed' => array_sum(array_map(fn (array $r) => max(0, $r['balance']), $rows)),
        ]);
    }

    public function show(Supplier $supplier): JsonResponse
    {
        Gate::authorize('payables.view');
        Gate::authorize('view', $supplier);

        return ApiResponse::success([
            'supplier' => ['id' => $supplier->id, 'code' => $supplier->code, 'name' => $supplier->name],
            ...Payables::forSupplier($supplier->id),
            'ledger' => Payables::ledger($supplier->id),
        ]);
    }

    public function pay(StoreSupplierPaymentRequest $request, Supplier $supplier, RecordSupplierPayment $record): JsonResponse
    {
        Gate::authorize('payables.pay');
        Gate::authorize('view', $supplier);
        /** @var User $user */
        $user = $request->user();

        $order = $request->filled('purchase_order_id')
            ? PurchaseOrder::query()->where('company_id', $supplier->company_id)->find($request->integer('purchase_order_id'))
            : null;
        if ($request->filled('purchase_order_id') && $order === null) {
            abort(422, 'Unknown purchase order.');
        }

        $payment = $record->execute(
            $supplier,
            $user,
            $request->integer('amount'),
            PaymentMethod::from($request->string('method')->toString()),
            $request->string('paid_at')->toString() ?: ReportPeriod::today()->toDateString(),
            $order,
            $request->input('reference'),
            $request->input('note'),
        );
        $payment->load(['purchaseOrder:id,code', 'creator:id,name']);

        return ApiResponse::created(new SupplierPaymentResource($payment), 'Payment recorded');
    }

    /** Corrects amount, method, date, reference or note of a payment of this supplier (ADR-029). */
    public function updatePayment(UpdateSupplierPaymentRequest $request, Supplier $supplier, SupplierPayment $payment, UpdateSupplierPayment $update): JsonResponse
    {
        Gate::authorize('payables.pay');
        Gate::authorize('view', $supplier);
        $this->assertOwnedBy($supplier, $payment);
        /** @var User $user */
        $user = $request->user();

        $payment = $update->execute($payment, $user, $request->validated());
        $payment->load(['purchaseOrder:id,code', 'creator:id,name']);

        return ApiResponse::success(new SupplierPaymentResource($payment), 'Payment updated');
    }

    /** Voids a payment: it stays in the ledger but no longer counts as paid. */
    public function voidPayment(Request $request, Supplier $supplier, SupplierPayment $payment, VoidSupplierPayment $void): JsonResponse
    {
        Gate::authorize('payables.pay');
        Gate::authorize('view', $supplier);
        $this->assertOwnedBy($supplier, $payment);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        /** @var User $user */
        $user = $request->user();

        $payment = $void->execute($payment, $user, $data['reason']);
        $payment->load(['purchaseOrder:id,code', 'creator:id,name']);

        return ApiResponse::success(new SupplierPaymentResource($payment), 'Payment voided');
    }

    private function assertOwnedBy(Supplier $supplier, SupplierPayment $payment): void
    {
        abort_if($payment->supplier_id !== $supplier->id, 404);
    }
}
