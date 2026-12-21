<?php

namespace App\Filament\Resources\CashShifts\Schemas;

use App\Cash\ShiftSummary;
use App\Models\CashShift;
use App\Support\Money;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CashShiftInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $money = fn (?int $state) => $state === null ? '—' : Money::format($state);
        $summary = fn (string $key) => fn (CashShift $record) => ShiftSummary::for($record)[$key];

        return $schema->components([
            Section::make(__('Shift'))->columns(4)->schema([
                TextEntry::make('code'),
                TextEntry::make('store.name')->label('Store'),
                TextEntry::make('opener.name')->label('Opened by'),
                TextEntry::make('opened_at')->dateTime(),
                TextEntry::make('closer.name')->label('Closed by')->placeholder(__('Still open')),
                TextEntry::make('closed_at')->dateTime()->placeholder(__('—')),
                TextEntry::make('open_note')->placeholder(__('—')),
                TextEntry::make('close_note')->placeholder(__('—')),
            ]),
            Section::make(__('Cash in the drawer'))->columns(4)->schema([
                TextEntry::make('opening_float')->label('Opening float')->formatStateUsing($money),
                TextEntry::make('cash_sales')->label('Cash sales')->state($summary('cash_sales'))->formatStateUsing($money),
                TextEntry::make('cash_cancellations')->label('Given back (cancelled)')->state($summary('cash_cancellations'))->formatStateUsing($money),
                TextEntry::make('cash_returns')->label('Refunded (returns)')->state($summary('cash_returns'))->formatStateUsing($money),
                TextEntry::make('pay_in')->label('Paid in')->state($summary('pay_in'))->formatStateUsing($money),
                TextEntry::make('pay_out')->label('Paid out')->state($summary('pay_out'))->formatStateUsing($money),
                TextEntry::make('expected')->label('Expected')->state($summary('expected_cash'))->formatStateUsing($money)->weight('bold'),
                TextEntry::make('counted_cash')->label('Counted')->formatStateUsing($money)->weight('bold'),
                TextEntry::make('difference')
                    ->formatStateUsing(fn (?int $state) => $state === null ? '—' : ($state > 0 ? '+' : '').Money::format($state))
                    ->color(fn (?int $state) => $state === null || $state === 0 ? null : ($state < 0 ? 'danger' : 'warning'))
                    ->weight('bold'),
                TextEntry::make('card_sales')->label('Card sales (info)')->state($summary('card_sales'))->formatStateUsing($money),
                TextEntry::make('bank_transfer_sales')->label('Transfers (info)')->state($summary('bank_transfer_sales'))->formatStateUsing($money),
                TextEntry::make('orders_count')->label('Sales')->state($summary('orders_count')),
            ]),
            RepeatableEntry::make('movements')
                ->columnSpanFull()
                ->columns(4)
                ->schema([
                    TextEntry::make('type')->formatStateUsing(fn ($state) => $state->value === 'pay_in' ? 'Pay in' : 'Pay out')->badge(),
                    TextEntry::make('amount')->formatStateUsing($money),
                    TextEntry::make('reason'),
                    TextEntry::make('creator.name')->label('By'),
                ]),
        ]);
    }
}
