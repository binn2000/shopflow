<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompanyCatalog;
use App\Models\Concerns\HasCatalogProducts;
use Database\Factories\BrandFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'description', 'is_active'])]
class Brand extends Model
{
    use BelongsToCompanyCatalog, HasCatalogProducts;

    /** @use HasFactory<BrandFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
