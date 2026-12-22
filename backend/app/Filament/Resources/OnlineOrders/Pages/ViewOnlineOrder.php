<?php

namespace App\Filament\Resources\OnlineOrders\Pages;

use App\Actions\Storefront\CancelOnlineOrder;
use App\Actions\Storefront\CompleteOnlineOrder;
use App\Enums\OnlineOrderStatus;
use App\Exceptions\InsufficientStockException;
use App\Filament\Resources\OnlineOrders\OnlineOrderResource;
use App\Models\OnlineOrder;
use App\Models\User;
use Filament\Actions\Action;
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
            Action::make('complete')
                ->label(__('Sell and take cash'))
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription(__('Use this when the customer has received the goods and paid: it records the sale and takes the stock.'))
                ->visible(fn () => $this->order()->status === OnlineOrderStatus::Pending && $this->user()->can('complete', $this->order()))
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
