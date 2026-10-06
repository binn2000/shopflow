<?php

namespace App\Http\Middleware;

use App\Models\Store;
use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Guards every route with a {store} parameter: the user must be allowed to work in that store.
 * Other company's store → 404 (don't reveal it exists); same company, not assigned → 403.
 */
class EnsureStoreAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $store = $request->route('store');
        /** @var User $user */
        $user = $request->user();

        if ($store instanceof Store && ! $user->canAccessStore($store)) {
            if (! $user->isSuperAdmin() && $store->company_id !== $user->company_id) {
                throw new NotFoundHttpException;
            }

            throw new AuthorizationException;
        }

        return $next($request);
    }
}
