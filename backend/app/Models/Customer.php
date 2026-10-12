<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToCompanyCatalog;
use App\Support\Phone;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Company-scoped customer. phone is stored normalised (App\Support\Phone), email lower-cased.
 */
#[Fillable(['name', 'phone', 'email', 'address', 'note', 'is_active'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use Audited, HasFactory, SoftDeletes;

    use BelongsToCompanyCatalog;

    protected static function booted(): void
    {
        // CUS-000001 from the id, for every creation path (API, admin, seeders).
        static::created(fn (Customer $customer) => $customer->assignCode());
    }

    /** Sets CUS-000001 from the id when missing (idempotent). */
    public function assignCode(): void
    {
        if ($this->code === null) {
            $this->forceFill(['code' => 'CUS-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT)])->saveQuietly();
        }
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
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

    /**
     * Name / code / email contains the term, or the phone matches (digits, any formatting).
     *
     * @param  Builder<Customer>  $query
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
            ->orWhere('email', 'like', $like)
            ->when($phone !== null && strlen($phone) >= 3, fn (Builder $w) => $w->orWhere('phone', 'like', '%'.$phone.'%')));
    }
}
