<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Models\Company;
use App\Models\Customer;
use App\Support\Authorization\PermissionCatalog as P;
use Livewire\Livewire;

class CustomerAdminTest extends AdminTestCase
{
    public function test_create_normalises_phone_and_assigns_code(): void
    {
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company));

        Livewire::test(CreateCustomer::class)
            ->fillForm(['name' => 'An', 'phone' => '+84 912 345 678', 'email' => 'An@X.vn'])
            ->call('create')
            ->assertHasNoFormErrors();

        $c = Customer::firstOrFail();
        $this->assertSame('0912345678', $c->phone);
        $this->assertSame('an@x.vn', $c->email);
        $this->assertSame($this->company->id, $c->company_id);
        $this->assertSame('CUS-'.str_pad((string) $c->id, 6, '0', STR_PAD_LEFT), $c->code);
    }

    public function test_duplicate_phone_in_another_format_and_trashed_are_rejected(): void
    {
        Customer::factory()->for($this->company)->create(['phone' => '0912345678']);
        Customer::factory()->for($this->company)->create(['phone' => '0987654321'])->delete();
        Customer::factory()->for(Company::factory())->create(['phone' => '0911111111']);
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        foreach (['84912345678', '0987 654 321'] as $phone) {
            Livewire::test(CreateCustomer::class)->fillForm(['name' => 'X', 'phone' => $phone])->call('create')->assertHasFormErrors(['phone']);
        }
        Livewire::test(CreateCustomer::class)->fillForm(['name' => 'X', 'phone' => '123'])->call('create')->assertHasFormErrors(['phone']);
        Livewire::test(CreateCustomer::class)->fillForm(['name' => 'Ok', 'phone' => '0911111111'])->call('create')->assertHasNoFormErrors();
    }

    public function test_edit_keeps_own_phone_and_list_is_tenant_scoped(): void
    {
        $mine = Customer::factory()->for($this->company)->create(['phone' => '0912345678']);
        $foreign = Customer::factory()->for(Company::factory())->create();
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        Livewire::test(EditCustomer::class, ['record' => $mine->getRouteKey()])
            ->fillForm(['name' => 'Renamed', 'phone' => '0912.345.678'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('Renamed', $mine->fresh()->name);

        Livewire::test(ListCustomers::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$foreign]);
    }
}
