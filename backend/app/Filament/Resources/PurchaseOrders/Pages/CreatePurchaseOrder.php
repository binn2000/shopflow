<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Actions\Purchasing\CreatePurchaseOrder as CreatePurchaseOrderAction;
use App\Filament\Resources\PurchaseOrders\Pages\Concerns\NotifiesFailures;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreatePurchaseOrder extends CreateRecord
{
    use NotifiesFailures;

    protected static string $resource = PurchaseOrderResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();
        $tenant = Filament::getTenant()?->getKey();
        $store = Store::query()->where('company_id', $tenant)->find($data['store_id']);
        $supplier = Supplier::query()->where('company_id', $tenant)->find($data['supplier_id']);
        // Server-side: the user must work in the receiving store.
        if ($store === null || $supplier === null || ! $user->canAccessStore($store)) {
            Notification::make()->danger()->title(__('You cannot order for this store.'))->send();

            throw new Halt;
        }

        return $this->attempt(fn () => app(CreatePurchaseOrderAction::class)->execute($store, $supplier, $user, [
            'expected_at' => $data['expected_at'] ?? null,
            'note' => $data['note'] ?? null,
            'items' => $this->lines($data['items']),
        ]));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
