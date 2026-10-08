<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Actions\Orders\CancelOrder;
use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('cancel')
                ->label('Cancel order')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription('All items go back into stock and the payments are marked refunded.')
                ->visible(fn () => $this->order()->status === OrderStatus::Completed
                    && $this->user()->can('cancel', $this->order()))
                ->schema([Textarea::make('reason')->required()->maxLength(500)])
                ->action(function (array $data, Action $action) {
                    try {
                        app(CancelOrder::class)->execute($this->order(), $this->user(), $data['reason']);
                    } catch (ConflictHttpException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title('Order cancelled')->send();
                    $this->record->refresh();
                }),
        ];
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
