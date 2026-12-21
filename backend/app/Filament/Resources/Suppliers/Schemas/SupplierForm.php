<?php

namespace App\Filament\Resources\Suppliers\Schemas;

use App\Models\Supplier;
use App\Support\Phone;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

/** Mirrors App\Http\Requests\Suppliers\SupplierRules (name unique in the tenant incl. soft-deleted). */
class SupplierForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->disabled()->dehydrated(false)->placeholder(__('Assigned automatically'))->visibleOn('edit'),
            TextInput::make('name')
                ->required()
                ->maxLength(160)
                ->rule(fn (?Supplier $record) => function (string $attribute, mixed $value, Closure $fail) use ($record) {
                    $taken = Supplier::withTrashed()
                        ->where('company_id', Filament::getTenant()?->getKey())
                        ->where('name', trim((string) $value))
                        ->when($record, fn ($q) => $q->whereKeyNot($record->id))
                        ->exists();
                    if ($taken) {
                        $fail(__('A supplier with this name already exists.'));
                    }
                }),
            TextInput::make('contact_name')->maxLength(120),
            TextInput::make('phone')
                ->tel()
                ->maxLength(30)
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                    $n = Phone::normalize(is_string($value) ? $value : null);
                    if ($n !== null && ! Phone::isValid($n)) {
                        $fail(__('The phone number is not valid.'));
                    }
                }),
            TextInput::make('email')->email()->maxLength(255),
            TextInput::make('tax_code')->maxLength(32)->regex('/^[0-9A-Za-z-]+$/'),
            TextInput::make('address')->maxLength(255)->columnSpanFull(),
            Textarea::make('note')->maxLength(500)->columnSpanFull(),
            Toggle::make('is_active')->default(true),
        ]);
    }
}
