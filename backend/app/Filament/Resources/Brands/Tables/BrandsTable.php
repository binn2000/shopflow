<?php

namespace App\Filament\Resources\Brands\Tables;

use App\Filament\Support\CatalogLookup;
use Filament\Tables\Table;

class BrandsTable
{
    public static function configure(Table $table): Table
    {
        return CatalogLookup::table($table, 'brand', withSortOrder: false);
    }
}
