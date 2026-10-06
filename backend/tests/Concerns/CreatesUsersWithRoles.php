<?php

namespace Tests\Concerns;

use App\Models\Company;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

trait CreatesUsersWithRoles
{
    protected function seedRoles(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    /**
     * @param  list<Store>  $stores
     */
    protected function userWithRole(string $role, ?Company $company = null, array $stores = []): User
    {
        $user = User::factory()->create(['company_id' => $company?->id]);
        $user->company_id = $company?->id;
        $user->save();
        $user->roles()->attach(Role::where('name', $role)->firstOrFail());
        $user->stores()->attach(array_map(fn (Store $s) => $s->id, $stores));

        return $user->fresh();
    }
}
