<?php

namespace App\Filament\Resources\AuditLogs\Tables;

use App\Enums\AuditEvent;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AuditLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('event')->badge()->searchable(),
                TextColumn::make('summary')->wrap()->searchable(),
                TextColumn::make('actor_label')->label('By')->placeholder(__('—'))->searchable(),
                TextColumn::make('store.name')->label('Store')->placeholder(__('—')),
                TextColumn::make('ip_address')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('event')->options(collect(AuditEvent::cases())->mapWithKeys(fn (AuditEvent $e) => [$e->value => __($e->label())])->all())->searchable(),
                SelectFilter::make('store')->relationship('store', 'name'),
            ])
            ->recordActions([ViewAction::make()]);
    }
}
