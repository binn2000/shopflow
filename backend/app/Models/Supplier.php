<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToCompanyCatalog;
use App\Support\Phone;
use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Company-scoped supplier (TASK-018). Soft deleted so purchase orders keep their supplier.
 */
#[Fillable(['name', 'contact_name', 'phone', 'email', 'tax_code', 'address', 'note', 'is_active'])]
class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use Audited, HasFactory, SoftDeletes;

    use BelongsToCompanyCatalog;

    protected static function booted(): void
    {
        // SUP-000001 from the id, for every creation path (API, admin, seeders).
        static::created(function (Supplier $supplier) {
            if ($supplier->code === null) {
                $supplier->forceFill(['code' => 'SUP-'.str_pad((string) $supplier->id, 6, '0', STR_PAD_LEFT)])->saveQuietly();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return Attribute<string|null, string|null> */
    protected function phone(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => Phone::normalize($value));
    }

    /** @return Attribute<string|null, string|null> */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null || trim($value) === '' ? null : mb_strtolower(trim($value)));
    }

    /** @return HasMany<PurchaseOrder, $this> */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    /**
     * Name / code / contact / email / tax code contains the term, or the phone matches (digits).
     *
     * @param  Builder<Supplier>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);
        if ($term === '') {
            return;
        }
        $like = '%'.addcslashes($term, '%_\\').'%';
        $phone = Phone::normalizeForSearch($term);

        $query->where(fn (Builder $q) => $q
            ->where('name', 'like', $like)
            ->orWhere('code', 'like', $like)
            ->orWhere('contact_name', 'like', $like)
            ->orWhere('email', 'like', $like)
            ->orWhere('tax_code', 'like', $like)
            ->when($phone !== null && strlen($phone) >= 3, fn (Builder $w) => $w->orWhere('phone', 'like', '%'.$phone.'%')));
    }
}
