<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PosCatalogResource;
use App\Models\ProductVariant;
use App\Support\ApiResponse;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * GET /pos/catalog?page&per_page — every sellable variant of the company (active variant of an active product),
 * paged by id, for the till's offline copy (ADR-035). Needs the permission to sell.
 */
class PosCatalogController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('orders.create');
        $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $variants = ProductVariant::query()
            ->where('company_id', CompanyContext::id($request))
            ->where('is_active', true)
            ->whereHas('product', fn (Builder $p) => $p->where('is_active', true))
            ->with(['product.unit:id,name', 'product.category:id,name'])
            ->orderBy('id')
            ->paginate($request->integer('per_page', 200));

        return ApiResponse::paginated($variants, PosCatalogResource::class);
    }
}
