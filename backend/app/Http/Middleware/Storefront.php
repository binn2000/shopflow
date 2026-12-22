<?php

namespace App\Http\Middleware;

use App\Models\Store;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public shop: 404 unless an online store is configured and active. Vietnamese by default,
 * `?lang=en` switches and is remembered for the visit.
 */
class Storefront
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = config('storefront.store_id');
        $store = $id ? Store::query()->where('is_active', true)->find($id) : null;
        abort_if($store === null, 404);

        if (($lang = SetLocale::supported($request->query('lang'))) !== null) {
            $request->session()->put('shop_locale', $lang);
        }
        app()->setLocale($request->session()->get('shop_locale', 'vi'));

        $request->attributes->set('shop', $store);
        View::share('shop', $store);
        View::share('cartCount', array_sum($request->session()->get('cart', [])));

        return $next($request);
    }
}
