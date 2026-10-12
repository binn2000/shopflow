<?php

namespace Tests\Feature\Admin;

use App\Actions\Orders\Checkout;
use App\Enums\InventoryTransactionType as T;
use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\RelationManagers\OrdersRelationManager;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Store;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Support\Str;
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

    public function test_purchase_history_shows_only_orders_of_the_users_stores(): void
    {
        $main = Store::factory()->for($this->company)->create(['name' => 'Main']);
        $branch = Store::factory()->for($this->company)->create(['name' => 'Branch']);
        $coke = Product::factory()->for($this->company)->create(['price' => 10000])->defaultVariant;
        $customer = Customer::factory()->for($this->company)->create();
        $cashier = $this->userWithRole(P::CASHIER, $this->company, [$main, $branch]);
        $orders = [];
        foreach ([$main, $branch] as $store) {
            app(InventoryService::class)->move($store, T::Purchase, [new StockLine($coke->id, 5)]);
            $orders[$store->id] = app(Checkout::class)->execute($store, $cashier, (string) Str::uuid(), [
                'lines' => [['product_variant_id' => $coke->id, 'quantity' => 1]],
                'customer_id' => $customer->id,
                'expected_total' => 10000,
                'payments' => [['method' => 'cash', 'amount' => 10000]],
            ])->order;
        }
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$main]));

        Livewire::test(OrdersRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => EditCustomer::class])
            ->assertCanSeeTableRecords([$orders[$main->id]])
            ->assertCanNotSeeTableRecords([$orders[$branch->id]]);
    }
}
