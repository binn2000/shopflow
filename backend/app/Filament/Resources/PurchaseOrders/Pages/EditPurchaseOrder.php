<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Actions\Purchasing\UpdatePurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\Concerns\NotifiesFailures;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/** Drafts only (policy `update`); lines are replaced as a whole like PATCH in the API. */
class EditPurchaseOrder extends EditRecord
{
    use NotifiesFailures;

    protected static string $resource = PurchaseOrderResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var PurchaseOrder $order */
        $order = $this->getRecord();
        $data['items'] = $order->items->map(fn (PurchaseOrderItem $i) => [
            'product_variant_id' => $i->product_variant_id,
            'quantity' => $i->quantity_ordered,
            'unit_cost' => $i->unit_cost,
        ])->all();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var PurchaseOrder $record */
        $changes = [
            'expected_at' => $data['expected_at'] ?? null,
            'note' => $data['note'] ?? null,
            'items' => $this->lines($data['items']),
        ];
        $supplier = Supplier::query()->where('company_id', $record->company_id)->find($data['supplier_id']);
        if ($supplier !== null) {
            $changes['supplier'] = $supplier;
        }

        return $this->attempt(fn () => app(UpdatePurchaseOrder::class)->execute($record, $changes));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
