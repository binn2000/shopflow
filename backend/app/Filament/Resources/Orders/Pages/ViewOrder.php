<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Actions\Orders\CancelOrder;
use App\Actions\Orders\CreateOrderReturn;
use App\Actions\Orders\ReviewOrder;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Models\User;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Print receipt')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->url(fn () => route('receipts.show', $this->order()), shouldOpenInNewTab: true),
            Action::make('review')
                ->label(__('Mark as reviewed'))
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn () => $this->order()->needs_review && $this->user()->can('review', $this->order()))
                ->schema([Textarea::make('note')->label(__('Review note'))->maxLength(500)])
                ->action(function (array $data, Action $action) {
                    try {
                        app(ReviewOrder::class)->execute($this->order(), $this->user(), $data['note'] ?? null);
                    } catch (ConflictHttpException $e) {
                        Notification::make()->danger()->title(__($e->getMessage()))->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title(__('Order reviewed'))->send();
                    $this->record->refresh();
                }),
            Action::make('return')
                ->label('Return items')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('warning')
                ->modalDescription(__('Partial return: the customer gets back the share of what they paid for these items.'))
                ->visible(fn () => $this->order()->status === OrderStatus::Completed
                    && $this->user()->can('refund', $this->order())
                    && $this->returnableOptions() !== [])
                ->schema([
                    Repeater::make('lines')
                        ->schema([
                            Select::make('order_item_id')->label('Item')->options(fn () => $this->returnableOptions())->required()->distinct(),
                            TextInput::make('quantity')->numeric()->integer()->minValue(1)->default(1)->required(),
                        ])
                        ->columns(2)->minItems(1)->defaultItems(1)->addActionLabel('Add item'),
                    Select::make('refund_method')->label('Refund paid back by')
                        ->options(['cash' => __('Cash'), 'bank_transfer' => __('Bank transfer'), 'card' => __('Card')])->default('cash')->required(),
                    Toggle::make('restock')->label('Put the goods back on the shelf')->default(true),
                    Textarea::make('reason')->required()->maxLength(500),
                ])
                ->action(function (array $data, Action $action) {
                    try {
                        $result = app(CreateOrderReturn::class)->execute(
                            $this->order(),
                            $this->user(),
                            array_map(fn (array $l) => ['order_item_id' => (int) $l['order_item_id'], 'quantity' => (int) $l['quantity']], $data['lines']),
                            $data['reason'],
                            PaymentMethod::from($data['refund_method']),
                            (bool) $data['restock'],
                        );
                        Notification::make()->success()->title(__('Return :code: refund :amount', ['code' => $result->return->code, 'amount' => Money::format($result->return->refund_amount)]))->send();
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title(__(collect($e->errors())->flatten()->first()))->send();
                        $action->halt();
                    } catch (ConflictHttpException $e) {
                        Notification::make()->danger()->title(__($e->getMessage()))->send();
                        $action->halt();
                    }
                    $this->record->refresh();
                }),
            Action::make('cancel')
                ->label('Cancel order')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription(__('All items go back into stock and the payments are marked refunded.'))
                ->visible(fn () => $this->order()->status === OrderStatus::Completed
                    && $this->user()->can('cancel', $this->order()))
                ->schema([Textarea::make('reason')->required()->maxLength(500)])
                ->action(function (array $data, Action $action) {
                    try {
                        app(CancelOrder::class)->execute($this->order(), $this->user(), $data['reason']);
                    } catch (ConflictHttpException $e) {
                        Notification::make()->danger()->title(__($e->getMessage()))->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title(__('Order cancelled'))->send();
                    $this->record->refresh();
                }),
        ];
    }

    /** @return array<int, string> order item id => label with what can still be returned */
    private function returnableOptions(): array
    {
        $returned = $this->order()->returnedQuantities();
        $options = [];
        foreach ($this->order()->items as $item) {
            $left = $item->quantity - ($returned[$item->id] ?? 0);
            if ($left > 0) {
                $options[$item->id] = "{$item->product_name} ({$item->sku}) — {$left} left";
            }
        }

        return $options;
    }

    private function order(): Order
    {
        /** @var Order $order */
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
