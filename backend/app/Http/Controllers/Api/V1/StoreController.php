<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stores\UpdateStoreRequest;
use App\Http\Resources\StoreResource;
use App\Models\Store;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StoreController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Store::class);
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            StoreResource::collection($user->accessibleStores()->orderBy('name')->get())
        );
    }

    public function show(Store $store): JsonResponse
    {
        Gate::authorize('view', $store);

        return ApiResponse::success(new StoreResource($store));
    }

    public function update(UpdateStoreRequest $request, Store $store): JsonResponse
    {
        $store->update($request->validated());

        return ApiResponse::success(new StoreResource($store), 'Store updated');
    }
}
