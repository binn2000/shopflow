<?php

namespace App\Filament\Resources\StockTransfers\Schemas;

use App\Enums\StockTransferStatus;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class StockTransferInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->schema([
                TextEntry::make('code'),
                TextEntry::make('status')->badge()
                    ->formatStateUsing(fn (StockTransferStatus $state) => __(str_replace('_', ' ', $state->value)))
                    ->color(fn (StockTransferStatus $state) => match ($state) {
                        StockTransferStatus::InTransit => 'warning',
                        StockTransferStatus::Received => 'success',
                        StockTransferStatus::Cancelled => 'gray',
                    }),
                TextEntry::make('fromStore.name')->label('From'),
                TextEntry::make('toStore.name')->label('To'),
                TextEntry::make('sender.name')->label('Sent by')->placeholder(__('—')),
                TextEntry::make('sent_at')->dateTime(),
                TextEntry::make('receiver.name')->label('Received by')->placeholder(__('—')),
                TextEntry::make('received_at')->dateTime()->placeholder(__('—')),
                TextEntry::make('cancelled_at')->dateTime()->placeholder(__('—')),
                TextEntry::make('note')->placeholder(__('—')),
                TextEntry::make('receive_note')->label('Receiving note')->placeholder(__('—')),
            ]),
            RepeatableEntry::make('items')
                ->columns(5)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('variant.product.name')->label('Product'),
                    TextEntry::make('variant.sku')->label('SKU'),
                    TextEntry::make('quantity_sent')->label('Sent'),
                    TextEntry::make('quantity_received')->label('Received')->placeholder(__('—')),
                    TextEntry::make('shortage')->label('Short')
                        ->state(fn ($record) => $record->shortage())
                        ->placeholder(__('—'))
                        ->color(fn (?int $state) => $state ? 'danger' : null),
                ]),
        ]);
    }
}
