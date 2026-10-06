<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Filament\Support\CatalogLookup;
use Filament\Schemas\Schema;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return CatalogLookup::form($schema, withSortOrder: true);
    }
}
