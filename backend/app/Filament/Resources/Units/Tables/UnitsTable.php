<?php

namespace App\Filament\Resources\Units\Tables;

use App\Filament\Support\CatalogLookup;
use Filament\Tables\Table;

class UnitsTable
{
    public static function configure(Table $table): Table
    {
        return CatalogLookup::table($table, 'unit', withSortOrder: false);
    }
}
