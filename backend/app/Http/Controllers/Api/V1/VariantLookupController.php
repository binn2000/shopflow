<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\VariantLookupResource;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\ApiResponse;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * GET /variants/lookup?code=… — exact barcode match first, then exact SKU (case-insensitive).
 * Only sellable items: active variant of an active, non-deleted product of the company.
 */
class VariantLookupController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $code = trim((string) $request->validate([
            'code' => ['required', 'string', 'max:64'],
        ])['code']);

        $variant = ProductVariant::query()
            ->where('company_id', CompanyContext::id($request))
            ->where('is_active', true)
            ->whereHas('product', fn (Builder $p) => $p->where('is_active', true))
            ->where(fn (Builder $q) => $q->where('barcode', $code)->orWhere('sku', $code))
            ->orderByRaw('CASE WHEN barcode = ? THEN 0 ELSE 1 END', [$code])
            ->with(['product.unit:id,name', 'product.category:id,name'])
            ->first();

        if ($variant === null) {
            throw new NotFoundHttpException; // rendered as the standard 404 envelope
        }

        return ApiResponse::success(new VariantLookupResource($variant));
    }
}
