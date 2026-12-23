<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Thrown by InventoryService when a decrease would make stock negative (ADR-017).
 * Rendered as 409 with the shortages so the client can show "only N left".
 */
class InsufficientStockException extends RuntimeException
{
    /**
     * @param  list<array{product_variant_id: int, sku: string, available: int, requested: int, held: int}>  $shortages
     */
    public function __construct(public readonly array $shortages)
    {
        parent::__construct('Insufficient stock.');
    }

    public function render(Request $request): ?JsonResponse
    {
        if (! $request->is('api/*') && ! $request->expectsJson()) {
            return null;
        }

        return ApiResponse::error('Insufficient stock.', 409, ['stock' => $this->shortages]);
    }
}
