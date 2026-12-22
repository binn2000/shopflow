<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Support\Money;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OrderInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $money = fn (?int $state) => Money::format($state);

        return $schema->components([
            Section::make()->columns(4)->schema([
                TextEntry::make('code'),
                TextEntry::make('status')->badge()
                    ->formatStateUsing(fn (OrderStatus $state) => __(ucfirst($state->value)))
                    ->color(fn (OrderStatus $state) => $state === OrderStatus::Completed ? 'success' : 'gray'),
                TextEntry::make('created_at')->dateTime(),
                TextEntry::make('store.name')->label('Store'),
                TextEntry::make('customer.name')->label('Customer')->placeholder(__('Walk-in')),
                TextEntry::make('cashier.name')->label('Cashier'),
                TextEntry::make('discountApprover.name')->label('Discount approved by')->placeholder(__('—')),
                TextEntry::make('note')->placeholder(__('—')),
                TextEntry::make('subtotal')->formatStateUsing($money),
                TextEntry::make('order_discount')->formatStateUsing($money),
                TextEntry::make('total')->formatStateUsing($money)->weight('bold'),
                TextEntry::make('vat_total')->label('VAT included')->formatStateUsing($money),
                TextEntry::make('canceller.name')->label('Cancelled by')->placeholder(__('—')),
                TextEntry::make('cancelled_at')->dateTime()->placeholder(__('—')),
                TextEntry::make('cancel_reason')->placeholder(__('—'))->columnSpan(2),
            ]),
            Section::make()->columns(4)->visible(fn ($record) => ! empty($record->review_flags))->schema([
                TextEntry::make('review_flags')->label(__('Flags'))->badge()->color('warning'),
                TextEntry::make('reviewer.name')->label(__('Reviewed by'))->placeholder(__('—')),
                TextEntry::make('reviewed_at')->label(__('Reviewed at'))->dateTime()->placeholder(__('—')),
                TextEntry::make('review_note')->label(__('Review note'))->placeholder(__('—')),
            ]),
            RepeatableEntry::make('items')
                ->columns(6)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('product_name')->label('Product')
                        ->state(fn ($record) => $record->variant_name === 'Default'
                            ? $record->product_name
                            : "{$record->product_name} · {$record->variant_name}"),
                    TextEntry::make('sku')->label('SKU'),
                    TextEntry::make('unit_price')->label('Price')->formatStateUsing($money),
                    TextEntry::make('quantity')->label('Qty'),
                    TextEntry::make('line_discount')->label('Discount')->formatStateUsing($money),
                    TextEntry::make('total')->formatStateUsing($money),
                ]),
            RepeatableEntry::make('payments')
                ->columns(5)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('method')->formatStateUsing(fn (PaymentMethod $state) => __(str_replace('_', ' ', ucfirst($state->value)))),
                    TextEntry::make('amount')->formatStateUsing($money),
                    TextEntry::make('change')->formatStateUsing($money),
                    TextEntry::make('reference')->placeholder(__('—')),
                    TextEntry::make('status')->badge()
                        ->formatStateUsing(fn (PaymentStatus $state) => __(ucfirst($state->value)))
                        ->color(fn (PaymentStatus $state) => $state === PaymentStatus::Paid ? 'success' : 'gray'),
                ]),
        ]);
    }
}
