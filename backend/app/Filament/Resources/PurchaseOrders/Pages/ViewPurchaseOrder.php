<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Actions\Purchasing\ChangePurchaseOrderStatus;
use App\Actions\Purchasing\ReceivePurchaseOrder;
use App\Actions\Purchasing\ReturnToSupplier;
use App\Enums\PurchaseOrderStatus;
use App\Filament\Resources\PurchaseOrders\Pages\Concerns\NotifiesFailures;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Support\VariantPicker;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewPurchaseOrder extends ViewRecord
{
    use NotifiesFailures;

    protected static string $resource = PurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        $status = fn () => $this->order()->status;

        return [
            EditAction::make()->visible(fn () => $status() === PurchaseOrderStatus::Draft && $this->user()->can('update', $this->order())),
            Action::make('place')
                ->label('Place order')
                ->icon('heroicon-o-paper-airplane')
                ->requiresConfirmation()
                ->modalDescription(__('Lines can no longer be edited once the order is placed.'))
                ->visible(fn () => $status() === PurchaseOrderStatus::Draft && $this->user()->can('place', $this->order()))
                ->action(fn () => $this->done(
                    fn () => app(ChangePurchaseOrderStatus::class)->place($this->order(), $this->user()),
                    __('Purchase order placed'),
                )),
            Action::make('receive')
                ->label('Receive goods')
                ->icon('heroicon-o-inbox-arrow-down')
                ->color('success')
                ->visible(fn () => $status()->canReceive() && $this->user()->can('receive', $this->order()))
                ->fillForm(fn () => [
                    'items' => $this->order()->items()->with('variant.product')->get()
                        ->filter(fn (PurchaseOrderItem $i) => $i->remaining() > 0)
                        ->map(fn (PurchaseOrderItem $i) => [
                            'product_variant_id' => $i->product_variant_id,
                            'label' => VariantPicker::label($i->variant),
                            'remaining' => $i->remaining(),
                            'quantity' => $i->remaining(),
                            'unit_cost' => $i->unit_cost,
                        ])->values()->all(),
                ])
                ->schema([
                    Repeater::make('items')
                        ->addable(false)
                        ->reorderable(false)
                        ->columns(4)
                        ->schema([
                            Hidden::make('product_variant_id'),
                            TextInput::make('label')->label('Product')->disabled()->dehydrated(false),
                            TextInput::make('remaining')->label('Still expected')->disabled()->dehydrated(false),
                            TextInput::make('quantity')->label('Received now')->integer()->required()->minValue(0)
                                ->maxValue(fn ($get) => (int) $get('remaining')),
                            TextInput::make('unit_cost')->label('Unit cost (VND)')->integer()->required()->minValue(0)->maxValue(Money::MAX),
                        ]),
                    Textarea::make('note')->maxLength(500),
                ])
                ->action(function (array $data) {
                    // Lines received as 0 are not part of this delivery.
                    $items = array_values(array_filter(array_map(fn (array $r) => [
                        'product_variant_id' => (int) $r['product_variant_id'],
                        'quantity' => (int) $r['quantity'],
                        'unit_cost' => (int) $r['unit_cost'],
                    ], $data['items'] ?? []), fn (array $r) => $r['quantity'] > 0));
                    if ($items === []) {
                        Notification::make()->warning()->title(__('Nothing to receive.'))->send();

                        return;
                    }
                    $this->done(
                        fn () => app(ReceivePurchaseOrder::class)->execute($this->order(), $this->user(), $items, $data['note'] ?? null),
                        __('Goods received'),
                    );
                }),
            Action::make('returnGoods')
                ->label('Return goods to supplier')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('warning')
                ->modalDescription(__('The goods leave this store\'s stock and the amount owed to the supplier shrinks.'))
                ->visible(fn () => $this->user()->can('returnGoods', $this->order())
                    && $this->order()->items()->get()->contains(fn (PurchaseOrderItem $i) => $i->returnable() > 0))
                ->fillForm(fn () => [
                    'items' => $this->order()->items()->with('variant.product')->get()
                        ->filter(fn (PurchaseOrderItem $i) => $i->returnable() > 0)
                        ->map(fn (PurchaseOrderItem $i) => [
                            'product_variant_id' => $i->product_variant_id,
                            'label' => VariantPicker::label($i->variant),
                            'returnable' => $i->returnable(),
                            'quantity' => 0,
                        ])->values()->all(),
                ])
                ->schema([
                    Repeater::make('items')
                        ->addable(false)
                        ->reorderable(false)
                        ->deletable(false)
                        ->columns(3)
                        ->schema([
                            Hidden::make('product_variant_id'),
                            TextInput::make('label')->label('Product')->disabled()->dehydrated(false),
                            TextInput::make('returnable')->label('Can be returned')->disabled()->dehydrated(false),
                            TextInput::make('quantity')->label('Return now')->integer()->required()->minValue(0)
                                ->maxValue(fn ($get) => (int) $get('returnable')),
                        ]),
                    Textarea::make('reason')->required()->maxLength(500),
                ])
                ->action(function (array $data) {
                    $items = array_values(array_filter(array_map(fn (array $r) => [
                        'product_variant_id' => (int) $r['product_variant_id'],
                        'quantity' => (int) $r['quantity'],
                    ], $data['items'] ?? []), fn (array $r) => $r['quantity'] > 0));
                    if ($items === []) {
                        Notification::make()->warning()->title(__('Nothing to return.'))->send();

                        return;
                    }
                    $this->done(
                        fn () => app(ReturnToSupplier::class)->execute($this->order(), $this->user(), $items, $data['reason']),
                        __('Goods returned to the supplier'),
                    );
                }),
            Action::make('cancel')
                ->label('Cancel order')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn () => in_array($status(), [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Ordered], true)
                    && $this->user()->can('cancel', $this->order()))
                ->schema([Textarea::make('reason')->required()->maxLength(500)])
                ->action(fn (array $data) => $this->done(
                    fn () => app(ChangePurchaseOrderStatus::class)->cancel($this->order(), $this->user(), $data['reason']),
                    __('Purchase order cancelled'),
                )),
            Action::make('close')
                ->label('Close order')
                ->icon('heroicon-o-lock-closed')
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription(__('The quantities still expected will no longer be received.'))
                ->visible(fn () => $status() === PurchaseOrderStatus::PartiallyReceived && $this->user()->can('cancel', $this->order()))
                ->schema([Textarea::make('reason')->required()->maxLength(500)])
                ->action(fn (array $data) => $this->done(
                    fn () => app(ChangePurchaseOrderStatus::class)->close($this->order(), $this->user(), $data['reason']),
                    __('Purchase order closed'),
                )),
        ];
    }

    private function done(callable $callback, string $success): void
    {
        $this->attempt($callback);
        Notification::make()->success()->title($success)->send();
        $this->record->refresh();
    }

    private function order(): PurchaseOrder
    {
        /** @var PurchaseOrder $order */
        $order = $this->getRecord();

        return $order;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
