<?php

namespace App\Filament\Resources\AuditLogs\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AuditLogInfolist
{
    public static function configure(Schema $schema): Schema
    {
        // Values are escaped before being shown as preformatted JSON.
        $json = fn (string $column) => fn ($record) => '<pre style="white-space: pre-wrap">'.e((string) json_encode($record->{$column} ?? new \stdClass, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)).'</pre>';

        return $schema->components([
            Section::make()->columns(3)->schema([
                TextEntry::make('created_at')->label('When')->dateTime(),
                TextEntry::make('event')->badge(),
                TextEntry::make('actor_label')->label('By')->placeholder(__('—')),
                TextEntry::make('summary')->columnSpanFull(),
                TextEntry::make('store.name')->label('Store')->placeholder(__('—')),
                TextEntry::make('subject_type')->label('Subject')->placeholder(__('—')),
                TextEntry::make('subject_id')->label('Subject id')->placeholder(__('—')),
                TextEntry::make('ip_address')->label('IP')->placeholder(__('—')),
                TextEntry::make('user_agent')->label('Device')->placeholder(__('—'))->columnSpan(2),
            ]),
            Section::make(__('Before'))->schema([TextEntry::make('old_values')->hiddenLabel()->state($json('old_values'))->html()])->collapsible(),
            Section::make(__('After'))->schema([TextEntry::make('new_values')->hiddenLabel()->state($json('new_values'))->html()])->collapsible(),
            Section::make(__('Details'))->schema([TextEntry::make('context')->hiddenLabel()->state($json('context'))->html()])->collapsible(),
        ]);
    }
}
