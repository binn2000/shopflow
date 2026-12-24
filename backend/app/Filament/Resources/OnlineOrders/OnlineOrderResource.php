<?php

namespace App\Filament\Resources\OnlineOrders;

use App\Enums\Fulfilment;
use App\Enums\OnlineOrderStatus;
use App\Enums\PaymentMethod;
use App\Filament\Concerns\TranslatesResourceLabels;
use App\Filament\Resources\OnlineOrders\Pages\ListOnlineOrders;
use App\Filament\Resources\OnlineOrders\Pages\ViewOnlineOrder;
use App\Filament\Support\StoreScope;
use App\Models\OnlineOrder;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Orders from the public shop (TASK-038): staff sell them (Checkout) or cancel them.
 *
 * @extends resource<OnlineOrder>
 */
class OnlineOrderResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = OnlineOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'code';

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Online order'))->columns(3)->columnSpanFull()->schema([
                TextEntry::make('code'),
                TextEntry::make('status')->badge()->formatStateUsing(fn (OnlineOrderStatus $state) => __($state->label())),
                TextEntry::make('created_at')->dateTime(),
                TextEntry::make('customer_name')->label(__('Customer')),
                TextEntry::make('phone')->label(__('Phone')),
                TextEntry::make('store.name')->label(__('Store')),
                TextEntry::make('email')->label(__('Email'))->placeholder('—'),
                TextEntry::make('fulfilment')->label(__('Receiving'))->formatStateUsing(fn (Fulfilment $state) => __($state->label())),
                TextEntry::make('address')->label(__('Address'))->placeholder('—'),
                TextEntry::make('delivery_area')->label(__('Delivery area'))->placeholder('—'),
                TextEntry::make('payment_method')->label(__('Payment'))->formatStateUsing(fn (PaymentMethod $state) => __($state === PaymentMethod::Cash ? 'Cash' : 'Bank transfer')),
                TextEntry::make('paid_at')->label(__('Payment received at'))->dateTime()->placeholder('—'),
                TextEntry::make('expires_at')->label(__('Held until'))->dateTime()->placeholder('—')
                    ->visible(fn (OnlineOrder $record) => $record->status === OnlineOrderStatus::Pending && $record->paid_at === null),
                TextEntry::make('note')->label(__('Note'))->placeholder('—'),
                TextEntry::make('total')->label(__('Goods total'))->formatStateUsing(fn (int $state) => Money::format($state)),
                TextEntry::make('delivery_fee')->label(__('Delivery fee'))->formatStateUsing(fn (int $state) => Money::format($state)),
                TextEntry::make('amount_due')->label(__('Total'))->state(fn (OnlineOrder $record) => Money::format($record->amountDue())),
                TextEntry::make('order.code')->label(__('Sale'))->placeholder('—'),
                TextEntry::make('handler.name')->label(__('Handled by'))->placeholder('—'),
                TextEntry::make('cancel_reason')->label(__('Reason'))->placeholder('—'),
            ]),
            Section::make(__('Refund'))->columns(3)->columnSpanFull()
                ->visible(fn (OnlineOrder $record) => $record->refunded_at !== null || $record->refundDue() || $record->isOverdue())
                ->schema([
                    TextEntry::make('follow_up')->hiddenLabel()->badge()->color('danger')->columnSpanFull()
                        ->visible(fn (OnlineOrder $record) => $record->refundDue() || $record->isOverdue())
                        ->state(fn (OnlineOrder $record) => __($record->refundDue() ? 'Refund due' : 'Paid and overdue: hand it over, or cancel and refund it.')),
                    TextEntry::make('refunded_at')->label(__('Refunded at'))->dateTime()->placeholder('—'),
                    TextEntry::make('refund_method')->label(__('Payment'))->placeholder('—')->formatStateUsing(fn (string $state) => __($state === 'cash' ? 'Cash' : 'Bank transfer')),
                    TextEntry::make('refund_note')->label(__('Note'))->placeholder('—'),
                ]),
            RepeatableEntry::make('holdEvents')->label(__('Hold journal'))->columns(5)->columnSpanFull()->schema([
                TextEntry::make('effective_at')->label(__('Time'))->dateTime(),
                TextEntry::make('type')->label(__('Event'))->formatStateUsing(fn (string $state) => __(['held' => 'Held', 'released' => 'Released', 'sold' => 'Sold'][$state] ?? $state)),
                TextEntry::make('variant.sku')->label('SKU'),
                TextEntry::make('quantity')->label(__('Quantity')),
                TextEntry::make('user.name')->label(__('By'))->placeholder(__('System')),
            ]),
            RepeatableEntry::make('items')->label(__('Items'))->columns(3)->columnSpanFull()->schema([
                TextEntry::make('product_name')->label(__('Product')),
                TextEntry::make('quantity')->label(__('Quantity')),
                TextEntry::make('total')->label(__('Total'))->formatStateUsing(fn (int $state) => Money::format($state)),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->searchable(),
                TextColumn::make('store.name')->label(__('Store')),
                TextColumn::make('customer_name')->label(__('Customer'))->searchable(),
                TextColumn::make('phone')->label(__('Phone'))->searchable(),
                TextColumn::make('total')->label(__('Total'))->state(fn (OnlineOrder $record) => Money::format($record->amountDue())),
                TextColumn::make('fulfilment')->label(__('Receiving'))->formatStateUsing(fn (Fulfilment $state) => __($state->label())),
                TextColumn::make('paid_at')->label(__('Payment received at'))->dateTime()->placeholder('—'),
                TextColumn::make('status')->badge()->formatStateUsing(fn (OnlineOrderStatus $state) => __($state->label())),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('follow_up')->label(__('Needs follow-up'))
                    ->options(fn () => ['overdue' => __('Paid and overdue'), 'refund_due' => __('Refund due')])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'overdue' => $query->whereIn('id', OnlineOrder::query()->overdue()->select('id')),
                        'refund_due' => $query->whereIn('id', OnlineOrder::query()->refundDue()->select('id')),
                        default => $query,
                    }),
                SelectFilter::make('status')->options(fn () => collect(OnlineOrderStatus::cases())->mapWithKeys(fn (OnlineOrderStatus $s) => [$s->value => __($s->label())])),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([ViewAction::make()]);
    }

    /** @return Builder<OnlineOrder> */
    public static function getEloquentQuery(): Builder
    {
        return StoreScope::apply(parent::getEloquentQuery(), 'store_id');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOnlineOrders::route('/'),
            'view' => ViewOnlineOrder::route('/{record}'),
        ];
    }
}
