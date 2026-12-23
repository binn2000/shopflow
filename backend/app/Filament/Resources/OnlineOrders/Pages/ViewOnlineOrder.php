<?php

namespace App\Filament\Resources\OnlineOrders\Pages;

use App\Actions\Storefront\CancelOnlineOrder;
use App\Actions\Storefront\CompleteOnlineOrder;
use App\Actions\Storefront\ConfirmOnlinePayment;
use App\Actions\Storefront\RecordOnlineRefund;
use App\Enums\OnlineOrderStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\InsufficientStockException;
use App\Filament\Resources\OnlineOrders\OnlineOrderResource;
use App\Models\OnlineOrder;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ViewOnlineOrder extends ViewRecord
{
    protected static string $resource = OnlineOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('confirmPayment')
                ->label(__('Confirm transfer'))
                ->icon('heroicon-o-check-badge')
                ->requiresConfirmation()
                ->modalDescription(__('Check the bank account first. A paid order keeps its goods until you handle it.'))
                // A cancelled order too: money can arrive late and then has to be paid back.
                ->visible(fn () => $this->order()->status !== OnlineOrderStatus::Completed && $this->order()->payment_method === PaymentMethod::BankTransfer
                    && $this->order()->paid_at === null && $this->user()->can('complete', $this->order()))
                ->action(function (Action $action) {
                    try {
                        app(ConfirmOnlinePayment::class)->execute($this->order(), $this->user());
                    } catch (ConflictHttpException $e) {
                        $this->failed($action, $e->getMessage());
                    }
                    Notification::make()->success()->title(__('Transfer confirmed'))->send();
                    $this->record->refresh();
                }),
            Action::make('complete')
                ->label(fn () => __($this->order()->payment_method === PaymentMethod::Cash ? 'Sell and take cash' : 'Hand over and record sale'))
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription(__('Use this when the customer has received the goods and paid: it records the sale and takes the stock.'))
                ->visible(fn () => $this->order()->status === OnlineOrderStatus::Pending && $this->user()->can('complete', $this->order())
                    && ($this->order()->payment_method === PaymentMethod::Cash || $this->order()->paid_at !== null))
                ->action(function (Action $action) {
                    try {
                        app(CompleteOnlineOrder::class)->execute($this->order(), $this->user());
                    } catch (ValidationException $e) {
                        $this->failed($action, (string) collect($e->errors())->flatten()->first());
                    } catch (InsufficientStockException|ConflictHttpException $e) {
                        $this->failed($action, $e->getMessage());
                    }
                    Notification::make()->success()->title(__('Sale recorded'))->send();
                    $this->record->refresh();
                }),
            Action::make('cancel')
                ->label(__('Cancel web order'))
                ->modalDescription(fn () => $this->order()->paid_at ? __('This order was paid: after cancelling, pay the customer back and record the refund.') : null)
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn () => $this->order()->status === OnlineOrderStatus::Pending && $this->user()->can('cancel', $this->order()))
                ->schema([Textarea::make('reason')->label(__('Reason'))->required()->maxLength(500)])
                ->action(function (array $data, Action $action) {
                    try {
                        app(CancelOnlineOrder::class)->execute($this->order(), $this->user(), $data['reason']);
                    } catch (ConflictHttpException $e) {
                        $this->failed($action, $e->getMessage());
                    }
                    Notification::make()->success()->title(__('Order cancelled'))->send();
                    $this->record->refresh();
                }),
            Action::make('refund')
                ->label(__('Record refund'))
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('warning')
                ->visible(fn () => $this->order()->refundDue() && $this->user()->can('refund', $this->order()))
                ->schema([
                    Select::make('method')->label(__('Payment'))->required()->default('bank_transfer')
                        ->options(['bank_transfer' => __('Bank transfer'), 'cash' => __('Cash')]),
                    Textarea::make('note')->label(__('Note'))->required()->maxLength(500)
                        ->helperText(__('For example the bank reference of the refund.')),
                ])
                ->action(function (array $data, Action $action) {
                    try {
                        app(RecordOnlineRefund::class)->execute($this->order(), $this->user(), PaymentMethod::from($data['method']), $data['note']);
                    } catch (ConflictHttpException $e) {
                        $this->failed($action, $e->getMessage());
                    }
                    Notification::make()->success()->title(__('Refund recorded'))->send();
                    $this->record->refresh();
                }),
        ];
    }

    private function failed(Action $action, string $message): void
    {
        Notification::make()->danger()->title(__($message))->send();
        $action->halt();
    }

    private function order(): OnlineOrder
    {
        /** @var OnlineOrder $order */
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
