<?php

namespace App\Filament\Resources\Brands\Schemas;

use App\Filament\Support\CatalogLookup;
use Filament\Schemas\Schema;

class BrandForm
{
    public static function configure(Schema $schema): Schema
    {
        return CatalogLookup::form($schema, withSortOrder: false);
    }
}
