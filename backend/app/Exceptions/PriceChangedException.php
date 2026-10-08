<?php

namespace App\Exceptions;

use App\Pricing\PricingResult;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Checkout recalculated a different total than the one the cashier showed and collected (ADR-020),
 * e.g. a price changed after the item was scanned. Rendered as 409 with the server pricing so the app
 * can refresh the cart; nothing is written.
 */
class PriceChangedException extends RuntimeException
{
    public function __construct(public readonly int $expectedTotal, public readonly PricingResult $pricing)
    {
        parent::__construct('Prices changed. Check the cart and collect the new total.');
    }

    public function render(Request $request): ?JsonResponse
    {
        if (! $request->is('api/*') && ! $request->expectsJson()) {
            return null;
        }

        $pricing = $this->pricing->toArray();
        $pricing['vat_by_rate'] = (object) $pricing['vat_by_rate'];

        return ApiResponse::error($this->getMessage(), 409, [
            'pricing' => ['expected_total' => $this->expectedTotal] + $pricing,
        ]);
    }
}
