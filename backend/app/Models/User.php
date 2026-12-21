<?php

namespace App\Models;

use App\Models\Concerns\Audited;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\Authorization\PermissionCatalog;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'is_active', 'locale'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasLocalePreference, HasTenants
{
    /** @use HasFactory<UserFactory> */
    use Audited, HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /** Language of queued notifications and mail for this user (the app's own `locale` is the fallback). */
    public function preferredLocale(): ?string
    {
        return $this->locale;
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    /** @return BelongsToMany<Store, $this> */
    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class)->withTimestamps();
    }

    /** Private broadcast channel of this user's notifications (ADR-024): `private-user.{id}`. */
    public function receivesBroadcastNotificationsOn(): string
    {
        return "user.{$this->id}";
    }

    public function hasRole(string $role): bool
    {
        return $this->roleNames()->contains($role);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(PermissionCatalog::SUPER_ADMIN);
    }

    /**
     * Prefer Gate/Policy checks ($user->can(...)) in app code; this is the data source behind them.
     */
    public function hasPermission(string $permission): bool
    {
        return $this->permissionNames()->contains($permission);
    }

    /** @return Collection<int, string> */
    public function roleNames(): Collection
    {
        $this->loadMissing('roles');

        return $this->roles->pluck('name');
    }

    /** @return Collection<int, string> */
    public function permissionNames(): Collection
    {
        $this->loadMissing('roles.permissions');

        return $this->roles->flatMap(fn (Role $role) => $role->permissions->pluck('name'))->unique()->values();
    }

    /**
     * Store scope rule: Super Admin → any store; otherwise same company AND
     * (assigned via store_user OR has "stores.access_all").
     */
    public function canAccessStore(Store $store): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($this->company_id === null || $store->company_id !== $this->company_id) {
            return false;
        }

        return $this->hasPermission('stores.access_all')
            || $this->stores()->whereKey($store->getKey())->exists();
    }

    /**
     * Admin panel (Filament): Super Admin, or anyone with "admin.access" (Owner, Manager).
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && ($this->isSuperAdmin() || $this->hasPermission('admin.access'));
    }

    /**
     * Filament tenants = companies. Super Admin may switch between all of them.
     *
     * @return Collection<int, Company>
     */
    public function getTenants(Panel $panel): Collection
    {
        if ($this->isSuperAdmin()) {
            return Company::query()->orderBy('name')->get();
        }

        return Company::query()->whereKey($this->company_id)->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $this->isSuperAdmin()
            || ($tenant instanceof Company && $tenant->getKey() === $this->company_id);
    }

    /** @return Builder<Store> */
    public function accessibleStores(): Builder
    {
        if ($this->isSuperAdmin()) {
            return Store::query();
        }

        $query = Store::query()->where('company_id', $this->company_id);

        if (! $this->hasPermission('stores.access_all')) {
            $query->whereIn('id', $this->stores()->select('stores.id'));
        }

        return $query;
    }

    /**
     * @return list<string>
     */
    public function auditExcluded(): array
    {
        return ['created_at', 'updated_at', 'email_verified_at', 'remember_token'];
    }
}
