<?php

namespace Tests\Feature\Admin;

use App\Audit\Audit;
use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Resources\AuditLogs\Pages\ViewAuditLog;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Support\Authorization\PermissionCatalog as P;
use Livewire\Livewire;

class AuditLogAdminTest extends AdminTestCase
{
    public function test_the_owner_reads_the_trail_of_their_company_only(): void
    {
        $owner = $this->userWithRole(P::OWNER, $this->company);
        $mine = Audit::record('order.cancelled', 'My cancellation', null, $owner, companyId: $this->company->id, new: ['status' => 'cancelled']);
        $theirs = Audit::record('order.cancelled', 'Their cancellation', null, null, companyId: Company::factory()->create()->id);
        $this->loginToPanel($owner);

        Livewire::test(ListAuditLogs::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs]);
        Livewire::test(ViewAuditLog::class, ['record' => $mine->getRouteKey()])
            ->assertSee('My cancellation')
            ->assertSee('cancelled');
    }

    public function test_a_manager_has_no_access(): void
    {
        $manager = $this->userWithRole(P::MANAGER, $this->company);
        $this->loginToPanel($manager);

        $this->assertFalse(AuditLogResource::canViewAny());
    }

    public function test_the_trail_cannot_be_edited_from_the_panel(): void
    {
        $owner = $this->userWithRole(P::OWNER, $this->company);
        $log = Audit::record('order.cancelled', 'x', null, $owner, companyId: $this->company->id);
        $this->loginToPanel($owner);

        $this->assertFalse(AuditLogResource::canCreate());
        $this->assertFalse(AuditLogResource::canEdit($log));
        $this->assertFalse(AuditLogResource::canDelete($log));
    }

    public function test_changing_roles_and_stores_of_a_user_in_the_panel_is_recorded(): void
    {
        $store = Store::factory()->for($this->company)->create(['name' => 'Main']);
        $owner = $this->userWithRole(P::OWNER, $this->company);
        $this->loginToPanel($owner);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'New Cashier', 'email' => 'new@shopflow.test', 'password' => 'secret-123',
                'roles' => [Role::where('name', P::CASHIER)->value('id')], 'stores' => [$store->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();
        $granted = AuditLog::where('event', 'user.access_changed')->firstOrFail();
        $this->assertSame(['roles' => [], 'stores' => []], $granted->old_values);
        $this->assertSame(['roles' => ['cashier'], 'stores' => ['Main']], $granted->new_values);
        $this->assertSame($owner->id, $granted->user_id);

        $user = User::where('email', 'new@shopflow.test')->firstOrFail();
        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->fillForm(['roles' => [Role::where('name', P::MANAGER)->value('id')], 'stores' => [$store->id]])
            ->call('save')
            ->assertHasNoFormErrors();
        $changed = AuditLog::where('event', 'user.access_changed')->orderByDesc('id')->firstOrFail();
        $this->assertSame(['roles' => ['cashier'], 'stores' => ['Main']], $changed->old_values);
        $this->assertSame(['roles' => ['manager'], 'stores' => ['Main']], $changed->new_values);

        // Saving again without touching access adds no access entry.
        $before = AuditLog::where('event', 'user.access_changed')->count();
        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])->fillForm(['name' => 'Renamed'])->call('save');
        $this->assertSame($before, AuditLog::where('event', 'user.access_changed')->count());
        $this->assertDatabaseMissing('audit_logs', ['new_values' => 'secret-123']);
    }
}
