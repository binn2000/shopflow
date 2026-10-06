<?php

namespace App\Filament\Resources\Categories\Tables;

use App\Filament\Support\CatalogLookup;
use Filament\Tables\Table;

class CategoriesTable
{
    public static function configure(Table $table): Table
    {
        return CatalogLookup::table($table, 'category', withSortOrder: true);
    }
}
