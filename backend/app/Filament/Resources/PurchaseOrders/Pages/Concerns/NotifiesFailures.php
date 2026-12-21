<?php

namespace App\Filament\Resources\PurchaseOrders\Pages\Concerns;

use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

trait NotifiesFailures
{
    /**
     * Runs an Action; business-rule failures become a danger notification and stop the page action.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    protected function attempt(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException|ConflictHttpException $e) {
            $message = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();
            Notification::make()->danger()->title(__((string) $message))->persistent()->send();

            throw new Halt;
        }
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $rows
     * @return list<array{product_variant_id: int, quantity: int, unit_cost: int}>
     */
    protected function lines(array $rows): array
    {
        return array_values(array_map(fn (array $row) => [
            'product_variant_id' => (int) $row['product_variant_id'],
            'quantity' => (int) $row['quantity'],
            'unit_cost' => (int) $row['unit_cost'],
        ], $rows));
    }
}
