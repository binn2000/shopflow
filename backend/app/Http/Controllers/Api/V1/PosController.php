<?php

namespace App\Http\Controllers\Api\V1;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\DiscountApprovalRequest;
use App\Models\Store;
use App\Models\User;
use App\Pricing\DiscountPolicy;
use App\Support\ApiResponse;
use App\Support\CompanyContext;
use App\Support\DiscountApproval;
use App\Support\SaleFingerprint;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * POS helpers: pricing rules for the app and manager approval of large discounts (ADR-019).
 */
class PosController extends Controller
{
    public function config(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success([
            'vat_rates' => config('pos.vat_rates'),
            'prices_include_vat' => true,
            'cashier_max_discount_percent' => DiscountPolicy::maxPercent(),
            'can_override_discount' => DiscountPolicy::canOverride($user),
            'discount_approval_ttl_minutes' => (int) config('pos.discount_approval_ttl_minutes'),
            'shift_required' => (bool) config('pos.require_open_shift'),
            'offline_max_hours' => (int) config('pos.offline_max_hours'),
            'offline_max_orders' => (int) config('pos.offline_max_orders'),
        ]);
    }

    /**
     * A Manager/Owner of the same company types their credentials on the cashier's device.
     * Wrong credentials and users without orders.discount_override get the same 422 (no account probing).
     * The token covers exactly this sale (store + sale key + cart fingerprint) and is single-use (ADR-020).
     */
    public function approveDiscount(DiscountApprovalRequest $request): JsonResponse
    {
        /** @var User $cashier */
        $cashier = $request->user();
        $companyId = CompanyContext::id($request);

        $store = Store::query()->where('company_id', $companyId)->find($request->integer('store_id'));
        if ($store === null || ! $cashier->canAccessStore($store)) {
            throw new AuthorizationException('You cannot sell in this store.');
        }

        $approver = User::where('email', $request->string('email')->toString())->first();
        $ok = $approver !== null
            && Hash::check($request->string('password')->toString(), $approver->password)
            && ($approver->isSuperAdmin() || $approver->company_id === $companyId)
            && DiscountPolicy::canOverride($approver);

        if (! $ok) {
            Audit::record(
                AuditEvent::DiscountApprovalFailed,
                "{$cashier->name} tried to get a discount approved with credentials that cannot approve",
                null,
                $cashier,
                $store->id,
                context: ['attempted_email' => mb_strtolower(mb_substr($request->string('email')->toString(), 0, 255))],
            );

            throw ValidationException::withMessages([
                'email' => 'These credentials cannot approve discounts.',
            ]);
        }

        Audit::record(
            AuditEvent::DiscountApprovalIssued,
            "{$approver->name} approved a discount for {$cashier->name}",
            null,
            $cashier,
            $store->id,
            context: ['approver_id' => $approver->id, 'approver_name' => $approver->name, 'sale_key' => $request->string('sale_key')->toString()],
        );

        return ApiResponse::success(DiscountApproval::issue(
            $approver,
            $companyId,
            $cashier->id,
            $store->id,
            $request->string('sale_key')->toString(),
            SaleFingerprint::cart($request->validated('lines'), $request->validated('order_discount')),
        ), 'Discount approved');
    }
}
