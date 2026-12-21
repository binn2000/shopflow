<?php

namespace App\Actions\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Deletes a category/brand/unit unless products still reference it (→ 409 Conflict).
 * The row is locked so the "in use" check and the delete are atomic; the FK
 * (restrictOnDelete) remains the last line of defence.
 */
class DeleteCatalogLookup
{
    /**
     * @throws ConflictHttpException
     */
    public function execute(Category|Brand|Unit $model, string $label): void
    {
        DB::transaction(function () use ($model, $label) {
            $model->newQuery()->whereKey($model->getKey())->lockForUpdate()->first();

            if ($model->isUsedByProducts()) {
                throw new ConflictHttpException(__('This :label is used by products and cannot be deleted.', ['label' => __($label)]));
            }

            $model->delete();
        });
    }
}
