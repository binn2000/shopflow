<?php

namespace App\Http\Requests\Products;

use App\Http\Requests\CatalogIndexRequest;

class ProductIndexRequest extends CatalogIndexRequest
{
    public const SORTS = ['name', '-name', 'price', '-price', 'created_at', '-created_at'];

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'category_id' => ['sometimes', 'integer'],
            'brand_id' => ['sometimes', 'integer'],
            'sort' => ['sometimes', 'in:'.implode(',', self::SORTS)],
        ];
    }
}
