<?php

namespace App\Filament\Resources\StockAdjustments\Pages;

use App\Actions\Inventory\CreateStockAdjustment as CreateStockAdjustmentAction;
use App\Enums\StockAdjustmentReason;
use App\Exceptions\InsufficientStockException;
use App\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use App\Models\Store;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateStockAdjustment extends CreateRecord
{
    protected static string $resource = StockAdjustmentResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();
        // Server-side store check: the option list is scoped, but the posted id must be re-checked.
        $store = Store::query()->where('company_id', Filament::getTenant()?->getKey())->find($data['store_id']);
        if ($store === null || ! $user->canAccessStore($store)) {
            $this->fail(__('You cannot adjust stock in this store.'));
        }

        $items = array_values(array_map(fn (array $row) => [
            'product_variant_id' => (int) $row['product_variant_id'],
            ...($row['mode'] === 'count'
                ? ['counted_quantity' => (int) $row['quantity']]
                : ['quantity_change' => (int) $row['quantity']]),
        ], $data['items']));

        try {
            return app(CreateStockAdjustmentAction::class)->execute(
                $store, $user, StockAdjustmentReason::from($data['reason']), $data['note'] ?? null, $items,
            );
        } catch (InsufficientStockException $e) {
            $lines = collect($e->shortages)->map(fn (array $s) => __(':sku: available :available, requested :requested', ['sku' => $s['sku'], 'available' => $s['available'], 'requested' => $s['requested']]));
            $this->fail(__('Insufficient stock.'), $lines->implode("\n"));
        } catch (ValidationException $e) {
            $this->fail(__((string) collect($e->errors())->flatten()->first()));
        }
    }

    /**
     * Shows a danger notification and stops (form stays filled in).
     */
    private function fail(string $title, ?string $body = null): never
    {
        Notification::make()->danger()->title($title)->body($body)->persistent()->send();
        throw new Halt; // stops the create action; the form keeps its data
    }
}
