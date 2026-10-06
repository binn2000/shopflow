<?php

namespace App\Filament\Resources\Stores\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

/**
 * Mirrors UpdateStoreRequest (code unique per company, alpha_dash).
 */
class StoreForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(255),
            TextInput::make('code')->required()->maxLength(32)->alphaDash()->scopedUnique(),
            TextInput::make('address')->maxLength(255),
            TextInput::make('phone')->tel()->maxLength(32),
            Toggle::make('is_active'),
        ]);
    }
}
