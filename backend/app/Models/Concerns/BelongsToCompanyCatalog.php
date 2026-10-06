<?php

namespace App\Models\Concerns;

use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Shared behaviour of company-scoped catalog models (categories, brands, ...).
 */
trait BelongsToCompanyCatalog
{
    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeForCompany(Builder $query, int $companyId): void
    {
        $query->where($this->qualifyColumn('company_id'), $companyId);
    }

    /**
     * Case-insensitive "name contains"; % and _ in the term are literal.
     *
     * @param  Builder<static>  $query
     */
    public function scopeNameContains(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);
        if ($term !== '') {
            $query->where($this->qualifyColumn('name'), 'like', '%'.addcslashes($term, '%_\\').'%');
        }
    }
}
