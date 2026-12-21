<?php

namespace App\Filament\Resources\StockTransfers\Pages;

use App\Actions\Inventory\SendStockTransfer;
use App\Exceptions\InsufficientStockException;
use App\Filament\Resources\StockTransfers\StockTransferResource;
use App\Models\Store;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateStockTransfer extends CreateRecord
{
    protected static string $resource = StockTransferResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();
        $stores = Store::query()->where('company_id', Filament::getTenant()?->getKey());
        $from = (clone $stores)->find($data['from_store_id']);
        $to = (clone $stores)->find($data['to_store_id']);
        // Server-side: the user must work in the source store (destination may be any company store).
        if ($from === null || $to === null || ! $user->canAccessStore($from)) {
            $this->fail(__('You cannot send stock from this store.'));
        }

        $items = array_values(array_map(fn (array $row) => [
            'product_variant_id' => (int) $row['product_variant_id'],
            'quantity' => (int) $row['quantity'],
        ], $data['items']));

        try {
            return app(SendStockTransfer::class)->execute($from, $to, $user, $data['note'] ?? null, $items);
        } catch (InsufficientStockException $e) {
            $this->fail(__('Insufficient stock.'), collect($e->shortages)
                ->map(fn (array $s) => __(':sku: available :available, requested :requested', ['sku' => $s['sku'], 'available' => $s['available'], 'requested' => $s['requested']]))->implode("\n"));
        } catch (ValidationException $e) {
            $this->fail(__((string) collect($e->errors())->flatten()->first()));
        }
    }

    private function fail(string $title, ?string $body = null): never
    {
        Notification::make()->danger()->title($title)->body($body)->persistent()->send();

        throw new Halt; // stops the create action; the form keeps its data
    }
}
