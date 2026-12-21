<?php

namespace App\Filament\Resources\PurchaseOrders\Schemas;

use App\Enums\PurchaseOrderStatus;
use App\Filament\Resources\PurchaseOrders\Tables\PurchaseOrdersTable;
use App\Filament\Support\VariantPicker;
use App\Support\Money;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PurchaseOrderInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $money = fn (?int $state) => Money::format($state);

        return $schema->components([
            Section::make()->columns(4)->schema([
                TextEntry::make('code'),
                TextEntry::make('status')->badge()
                    ->formatStateUsing(fn (PurchaseOrderStatus $state) => PurchaseOrdersTable::label($state))
                    ->color(fn (PurchaseOrderStatus $state) => PurchaseOrdersTable::color($state)),
                TextEntry::make('supplier.name')->label('Supplier'),
                TextEntry::make('store.name')->label('Receiving store'),
                TextEntry::make('expected_at')->date()->placeholder(__('—')),
                TextEntry::make('total')->formatStateUsing($money),
                TextEntry::make('creator.name')->label('Created by')->placeholder(__('—')),
                TextEntry::make('ordered_at')->dateTime()->placeholder(__('—')),
                TextEntry::make('note')->placeholder(__('—'))->columnSpan(2),
                TextEntry::make('status_reason')->label('Cancel / close reason')->placeholder(__('—'))->columnSpan(2),
            ]),
            RepeatableEntry::make('items')
                ->columns(5)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('product')->label('Product')->state(fn ($record) => VariantPicker::label($record->variant)),
                    TextEntry::make('quantity_ordered')->label('Ordered'),
                    TextEntry::make('quantity_received')->label('Received'),
                    TextEntry::make('remaining')->label('Remaining')->state(fn ($record) => $record->remaining()),
                    TextEntry::make('unit_cost')->formatStateUsing($money),
                ]),
            RepeatableEntry::make('receipts')
                ->label('Goods receipts')
                ->columns(4)
                ->columnSpanFull()
                ->placeholder(__('Nothing received yet'))
                ->schema([
                    TextEntry::make('code'),
                    TextEntry::make('created_at')->dateTime(),
                    TextEntry::make('receiver.name')->label('Received by')->placeholder(__('—')),
                    TextEntry::make('total')->formatStateUsing($money),
                ]),
        ]);
    }
}
