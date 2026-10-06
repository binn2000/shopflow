<?php

namespace App\Filament\Resources\Units\Schemas;

use App\Filament\Support\CatalogLookup;
use Filament\Schemas\Schema;

class UnitForm
{
    public static function configure(Schema $schema): Schema
    {
        return CatalogLookup::form($schema, withSortOrder: false);
    }
}
