<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Stores\Pages\ListStores;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Company;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Support\Authorization\PermissionCatalog as P;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

class UserAdminTest extends AdminTestCase
{
    private function roleId(string $name): int
    {
        return Role::where('name', $name)->value('id');
    }

    public function test_owner_creates_cashier_assigned_to_a_store(): void
    {
        $store = Store::factory()->for($this->company)->create();
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'New Cashier', 'email' => 'new@shopflow.test', 'password' => 'secret-123',
                'roles' => [$this->roleId(P::CASHIER)], 'stores' => [$store->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'new@shopflow.test')->firstOrFail();
        $this->assertSame($this->company->id, $user->company_id);
        $this->assertTrue($user->hasRole(P::CASHIER));
        $this->assertTrue($user->canAccessStore($store));
        $this->assertTrue(Hash::check('secret-123', $user->password));
    }

    public function test_super_admin_role_cannot_be_granted(): void
    {
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Evil', 'email' => 'evil@shopflow.test', 'password' => 'secret-123',
                'roles' => [$this->roleId(P::SUPER_ADMIN)],
            ])
            ->call('create')
            ->assertHasFormErrors(['roles']);

        $this->assertDatabaseMissing('users', ['email' => 'evil@shopflow.test']);
    }

    public function test_store_of_another_company_cannot_be_assigned(): void
    {
        $foreignStore = Store::factory()->for(Company::factory())->create();
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'X', 'email' => 'x@shopflow.test', 'password' => 'secret-123',
                'roles' => [$this->roleId(P::CASHIER)], 'stores' => [$foreignStore->id],
            ])
            ->call('create')
            ->assertHasFormErrors(['stores']);

        $this->assertDatabaseMissing('users', ['email' => 'x@shopflow.test']);
        $this->assertDatabaseMissing('store_user', ['store_id' => $foreignStore->id]);
    }

    public function test_user_list_only_shows_tenant_users(): void
    {
        $owner = $this->userWithRole(P::OWNER, $this->company);
        $colleague = $this->userWithRole(P::CASHIER, $this->company);
        $foreign = $this->userWithRole(P::OWNER, Company::factory()->create());
        $superAdmin = $this->userWithRole(P::SUPER_ADMIN);
        $this->loginToPanel($owner);

        Livewire::test(ListUsers::class)
            ->assertCanSeeTableRecords([$owner, $colleague])
            ->assertCanNotSeeTableRecords([$foreign, $superAdmin]);
    }

    public function test_blank_password_on_edit_keeps_current_password(): void
    {
        $cashier = $this->userWithRole(P::CASHIER, $this->company);
        $hash = $cashier->password;
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        Livewire::test(EditUser::class, ['record' => $cashier->getRouteKey()])
            ->fillForm(['name' => 'Renamed', 'password' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $cashier->refresh();
        $this->assertSame('Renamed', $cashier->name);
        $this->assertSame($hash, $cashier->password);
    }

    public function test_deactivating_a_user_in_the_panel_signs_them_out_everywhere(): void
    {
        $manager = $this->userWithRole(P::MANAGER, $this->company);
        $manager->createToken('phone');
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        Livewire::test(EditUser::class, ['record' => $manager->getRouteKey()])
            ->fillForm(['is_active' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $manager->refresh();
        $this->assertFalse($manager->is_active);
        $this->assertSame(0, $manager->tokens()->count());
        $this->assertFalse($manager->canAccessPanel(Filament::getCurrentPanel())); // and no admin access either
    }

    public function test_owner_cannot_delete_themselves(): void
    {
        $owner = $this->userWithRole(P::OWNER, $this->company);
        $this->loginToPanel($owner);

        $this->assertFalse($owner->can('delete', $owner));
    }

    public function test_manager_only_sees_assigned_stores(): void
    {
        $assigned = Store::factory()->for($this->company)->create();
        $other = Store::factory()->for($this->company)->create();
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$assigned]));

        Livewire::test(ListStores::class)
            ->assertCanSeeTableRecords([$assigned])
            ->assertCanNotSeeTableRecords([$other]);
    }
}
