<?php

namespace Tests\Feature\Api\V1\Customers;

use App\Models\Company;
use App\Models\Customer;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
    }

    private function as(string $role): void
    {
        Sanctum::actingAs($this->userWithRole($role, $role === P::SUPER_ADMIN ? null : $this->company));
    }

    public function test_cashier_creates_a_customer_at_the_till_with_normalised_phone(): void
    {
        $this->as(P::CASHIER);

        $res = $this->postJson('/api/v1/customers', [
            'name' => 'Nguyễn Văn An', 'phone' => '+84 912-345-678', 'email' => ' An@Example.COM ',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Nguyễn Văn An')
            ->assertJsonPath('data.phone', '0912345678')
            ->assertJsonPath('data.email', 'an@example.com')
            ->assertJsonPath('data.is_active', true);

        $this->assertMatchesRegularExpression('/^CUS-\d{6}$/', $res->json('data.code'));
        $this->assertDatabaseHas('customers', ['phone' => '0912345678', 'company_id' => $this->company->id]);
    }

    public function test_phone_and_email_are_unique_per_company_in_any_format(): void
    {
        Customer::factory()->for($this->company)->create(['phone' => '0912345678', 'email' => 'a@x.vn']);
        Customer::factory()->create(['phone' => '0987654321']); // other company
        $this->as(P::CASHIER);

        $this->postJson('/api/v1/customers', ['name' => 'Dup', 'phone' => '84912345678'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.phone.0', 'A customer with this phone number already exists.');
        $this->postJson('/api/v1/customers', ['name' => 'Dup', 'email' => 'A@X.VN'])->assertJsonValidationErrors(['email']);
        $this->postJson('/api/v1/customers', ['name' => 'Ok', 'phone' => '0987 654 321'])->assertCreated();
    }

    public function test_validation(): void
    {
        $this->as(P::MANAGER);

        $this->postJson('/api/v1/customers', [])->assertJsonValidationErrors(['name']);
        $this->postJson('/api/v1/customers', ['name' => 'X', 'phone' => '123'])->assertJsonValidationErrors(['phone']);
        $this->postJson('/api/v1/customers', ['name' => 'X', 'email' => 'not-an-email'])->assertJsonValidationErrors(['email']);
        $this->postJson('/api/v1/customers', ['name' => str_repeat('a', 121)])->assertJsonValidationErrors(['name']);
        $this->postJson('/api/v1/customers', ['name' => 'Walk-in only'])->assertCreated()->assertJsonPath('data.phone', null);
        $this->postJson('/api/v1/customers', ['name' => 'Second no phone', 'phone' => ''])->assertCreated(); // several NULL phones allowed
    }

    public function test_search_by_name_phone_digits_and_exact_phone_lookup(): void
    {
        Customer::factory()->for($this->company)->create(['name' => 'Trần Thị Bình', 'phone' => '0912345678', 'email' => 'binh@x.vn']);
        Customer::factory()->for($this->company)->create(['name' => 'Lê Văn Cường', 'phone' => '0987000111']);
        Customer::factory()->create(['name' => 'Foreign Bình', 'phone' => '0912345670']);
        $this->as(P::CASHIER);

        $this->getJson('/api/v1/customers?q=Bình')->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.phone', '0912345678');
        $this->getJson('/api/v1/customers?q=345 678')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/customers?q=%2B84%20987%20000')->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.name', 'Lê Văn Cường');
        $this->getJson('/api/v1/customers?q=binh@')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/customers?phone=%2B84987000111')->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.name', 'Lê Văn Cường');
        $this->getJson('/api/v1/customers?phone=0900000000')->assertJsonCount(0, 'data.items');
        $this->getJson('/api/v1/customers')->assertJsonCount(2, 'data.items');
    }

    public function test_cashier_cannot_update_or_delete_and_warehouse_has_no_access(): void
    {
        $customer = Customer::factory()->for($this->company)->create(['name' => 'Locked']);

        $this->as(P::CASHIER);
        $this->getJson("/api/v1/customers/{$customer->id}")->assertOk();
        $this->patchJson("/api/v1/customers/{$customer->id}", ['name' => 'X'])->assertForbidden();
        $this->deleteJson("/api/v1/customers/{$customer->id}")->assertForbidden();

        $this->as(P::WAREHOUSE);
        $this->getJson('/api/v1/customers')->assertForbidden();
        $this->postJson('/api/v1/customers', ['name' => 'X'])->assertForbidden();

        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'name' => 'Locked', 'deleted_at' => null]);
    }

    public function test_manager_updates_and_soft_deletes(): void
    {
        $customer = Customer::factory()->for($this->company)->create(['phone' => '0912345678']);
        Customer::factory()->for($this->company)->create(['phone' => '0987654321']);
        $this->as(P::MANAGER);

        $this->patchJson("/api/v1/customers/{$customer->id}", ['phone' => '0912 345 678'])->assertOk(); // own number
        $this->patchJson("/api/v1/customers/{$customer->id}", ['phone' => '+84987654321'])->assertJsonValidationErrors(['phone']);
        $this->patchJson("/api/v1/customers/{$customer->id}", ['address' => '1 Lê Lợi, Q1', 'phone' => null])
            ->assertOk()
            ->assertJsonPath('data.address', '1 Lê Lợi, Q1')
            ->assertJsonPath('data.phone', null);

        $this->deleteJson("/api/v1/customers/{$customer->id}")->assertOk();
        $this->assertSoftDeleted($customer);
        $this->getJson("/api/v1/customers/{$customer->id}")->assertNotFound();
    }

    public function test_deleted_customers_phone_stays_reserved(): void
    {
        Customer::factory()->for($this->company)->create(['phone' => '0912345678'])->delete();
        $this->as(P::OWNER);

        $this->postJson('/api/v1/customers', ['name' => 'Again', 'phone' => '0912345678'])->assertJsonValidationErrors(['phone']);
    }

    public function test_other_company_customer_is_not_found_and_company_id_cannot_be_injected(): void
    {
        $other = Company::factory()->create();
        $foreign = Customer::factory()->for($other)->create();
        $this->as(P::OWNER);

        $this->getJson("/api/v1/customers/{$foreign->id}")->assertNotFound();
        $this->patchJson("/api/v1/customers/{$foreign->id}", ['name' => 'X'])->assertNotFound();
        $this->deleteJson("/api/v1/customers/{$foreign->id}")->assertNotFound();

        $this->postJson('/api/v1/customers', ['name' => 'Mine', 'company_id' => $other->id])->assertCreated();
        $this->assertDatabaseHas('customers', ['name' => 'Mine', 'company_id' => $this->company->id]);
    }

    public function test_super_admin_uses_company_header(): void
    {
        $this->as(P::SUPER_ADMIN);

        $this->getJson('/api/v1/customers')->assertForbidden();
        $this->getJson('/api/v1/customers', ['X-Company-Id' => (string) $this->company->id])->assertOk();
    }
}
