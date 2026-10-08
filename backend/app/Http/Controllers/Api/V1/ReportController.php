<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Reports\DashboardCache;
use App\Reports\PurchaseReport;
use App\Reports\ReportPeriod;
use App\Reports\SalesReport;
use App\Reports\StockReport;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * /stores/{store}/dashboard and /stores/{store}/reports/* (behind store.access, reports.view).
 * Read-only aggregates; see App\Reports and ADR-022.
 */
class ReportController extends Controller
{
    public function dashboard(Store $store): JsonResponse
    {
        Gate::authorize('reports.view');

        return ApiResponse::success(DashboardCache::get($store));
    }

    public function sales(Request $request, Store $store): JsonResponse
    {
        Gate::authorize('reports.view');

        return ApiResponse::success(SalesReport::build($store, ReportPeriod::fromRequest($request)));
    }

    public function purchases(Request $request, Store $store): JsonResponse
    {
        Gate::authorize('reports.view');

        return ApiResponse::success(PurchaseReport::build($store, ReportPeriod::fromRequest($request)));
    }

    public function stock(Store $store): JsonResponse
    {
        Gate::authorize('reports.view');

        return ApiResponse::success(StockReport::build($store));
    }
}
