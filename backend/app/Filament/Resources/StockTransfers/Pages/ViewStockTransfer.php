<?php

namespace App\Filament\Resources\StockTransfers\Pages;

use App\Actions\Inventory\CancelStockTransfer;
use App\Actions\Inventory\ReceiveStockTransfer;
use App\Enums\StockTransferStatus;
use App\Filament\Resources\StockTransfers\StockTransferResource;
use App\Filament\Support\VariantPicker;
use App\Models\StockTransfer;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ViewStockTransfer extends ViewRecord
{
    protected static string $resource = StockTransferResource::class;

    protected function getHeaderActions(): array
    {
        return [$this->receiveAction(), $this->cancelAction()];
    }

    private function transfer(): StockTransfer
    {
        /** @var StockTransfer $transfer */
        $transfer = $this->getRecord();

        return $transfer;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    private function receiveAction(): Action
    {
        return Action::make('receive')
            ->icon('heroicon-o-inbox-arrow-down')
            ->color('success')
            ->visible(fn () => $this->transfer()->status === StockTransferStatus::InTransit
                && $this->user()->can('receive', $this->transfer()))
            ->fillForm(fn () => [
                'items' => $this->transfer()->items()->with('variant.product')->get()->map(fn ($item) => [
                    'product_variant_id' => $item->product_variant_id,
                    'label' => VariantPicker::label($item->variant),
                    'quantity_sent' => $item->quantity_sent,
                    'quantity_received' => $item->quantity_sent,
                ])->all(),
            ])
            ->schema([
                Repeater::make('items')
                    ->addable(false)
                    ->deletable(false)
                    ->reorderable(false)
                    ->columns(3)
                    ->schema([
                        Hidden::make('product_variant_id'),
                        TextInput::make('label')->label('Product')->disabled()->dehydrated(false),
                        TextInput::make('quantity_sent')->label('Sent')->disabled()->dehydrated(false),
                        TextInput::make('quantity_received')->label('Received')->integer()->required()->minValue(0)
                            ->maxValue(fn ($get) => (int) $get('quantity_sent')),
                    ]),
                Textarea::make('note')->label('Receiving note')->maxLength(500),
            ])
            ->action(function (array $data, Action $action) {
                $received = [];
                foreach ($data['items'] as $row) {
                    $received[(int) $row['product_variant_id']] = (int) $row['quantity_received'];
                }
                $this->run($action, fn () => app(ReceiveStockTransfer::class)
                    ->execute($this->transfer(), $this->user(), $received, $data['note'] ?? null), __('Transfer received'));
            });
    }

    private function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label('Cancel transfer')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription(__('All sent quantities go back into the source store.'))
            ->visible(fn () => $this->transfer()->status === StockTransferStatus::InTransit
                && $this->user()->can('cancel', $this->transfer()))
            ->schema([Textarea::make('note')->maxLength(500)])
            ->action(fn (array $data, Action $action) => $this->run(
                $action,
                fn () => app(CancelStockTransfer::class)->execute($this->transfer(), $this->user(), $data['note'] ?? null),
                __('Transfer cancelled'),
            ));
    }

    private function run(Action $action, callable $callback, string $success): void
    {
        try {
            $callback();
        } catch (ConflictHttpException|ValidationException $e) {
            $message = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();
            Notification::make()->danger()->title(__((string) $message))->send();
            $action->halt();
        }
        Notification::make()->success()->title(__($success))->send();
        $this->refreshFormData([]);
        $this->record->refresh();
    }
}
