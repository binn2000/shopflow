<?php

namespace App\Filament\Resources\StockAdjustments\Schemas;

use App\Enums\StockAdjustmentReason;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class StockAdjustmentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->schema([
                TextEntry::make('code'),
                TextEntry::make('store.name')->label('Store'),
                TextEntry::make('reason')->formatStateUsing(fn (StockAdjustmentReason $state) => __($state->label()))->badge(),
                TextEntry::make('user.name')->label('By')->placeholder(__('—')),
                TextEntry::make('created_at')->dateTime(),
                TextEntry::make('note')->placeholder(__('—')),
            ]),
            RepeatableEntry::make('items')
                ->columns(6)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('variant.product.name')->label('Product'),
                    TextEntry::make('variant.sku')->label('SKU'),
                    TextEntry::make('counted_quantity')->label('Counted')->placeholder(__('—')),
                    TextEntry::make('quantity_change')->label('Change')
                        ->formatStateUsing(fn (int $state) => $state > 0 ? "+{$state}" : (string) $state)
                        ->color(fn (int $state) => $state > 0 ? 'success' : 'danger'),
                    TextEntry::make('quantity_before')->label('Before'),
                    TextEntry::make('quantity_after')->label('After'),
                ]),
        ]);
    }
}
