<?php

namespace App\Filament\Resources\OnlineOrders;

use App\Enums\OnlineOrderStatus;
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
                TextEntry::make('address')->label(__('Address'))->placeholder('—'),
                TextEntry::make('note')->label(__('Note'))->placeholder('—'),
                TextEntry::make('total')->label(__('Total'))->formatStateUsing(fn (int $state) => Money::format($state)),
                TextEntry::make('order.code')->label(__('Sale'))->placeholder('—'),
                TextEntry::make('handler.name')->label(__('Handled by'))->placeholder('—'),
                TextEntry::make('cancel_reason')->label(__('Reason'))->placeholder('—'),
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
                TextColumn::make('total')->label(__('Total'))->formatStateUsing(fn (int $state) => Money::format($state)),
                TextColumn::make('status')->badge()->formatStateUsing(fn (OnlineOrderStatus $state) => __($state->label())),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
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
