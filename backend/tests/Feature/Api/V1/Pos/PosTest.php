<?php

namespace Tests\Feature\Api\V1\Pos;

use App\Models\Company;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Pricing\DiscountPolicy;
use App\Support\Authorization\PermissionCatalog as P;
use App\Support\DiscountApproval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class PosTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        RateLimiter::clear('manager@shopflow.test|127.0.0.1');
    }

    private function manager(string $email = 'manager@shopflow.test', ?Company $company = null): User
    {
        $m = $this->userWithRole(P::MANAGER, $company ?? $this->company);
        $m->forceFill(['email' => $email, 'password' => 'secret-pass'])->save();

        return $m;
    }

    public function test_config_reflects_role(): void
    {
        Sanctum::actingAs($this->userWithRole(P::CASHIER, $this->company));
        $this->getJson('/api/v1/pos/config')->assertOk()
            ->assertJsonPath('data.vat_rates', [0, 5, 8, 10])
            ->assertJsonPath('data.prices_include_vat', true)
            ->assertJsonPath('data.cashier_max_discount_percent', 10)
            ->assertJsonPath('data.can_override_discount', false);

        Sanctum::actingAs($this->userWithRole(P::MANAGER, $this->company));
        $this->getJson('/api/v1/pos/config')->assertJsonPath('data.can_override_discount', true);
    }

    public function test_manager_credentials_issue_an_approval_token(): void
    {
        $manager = $this->manager();
        $cashier = $this->userWithRole(P::CASHIER, $this->company);
        Sanctum::actingAs($cashier);

        $res = $this->postJson('/api/v1/pos/discount-approvals', ['email' => 'manager@shopflow.test', 'password' => 'secret-pass'])
            ->assertOk()
            ->assertJsonPath('data.approver.id', $manager->id);

        $this->assertTrue($manager->is(DiscountApproval::verify($res->json('data.token'), $this->company->id, $cashier->id)));
    }

    public function test_bad_or_unauthorised_credentials_get_the_same_error(): void
    {
        $this->manager();
        $this->manager('other@shopflow.test', Company::factory()->create());
        $cashier2 = $this->userWithRole(P::CASHIER, $this->company);
        $cashier2->forceFill(['email' => 'cashier2@shopflow.test', 'password' => 'secret-pass'])->save();
        Sanctum::actingAs($this->userWithRole(P::CASHIER, $this->company));

        foreach ([
            ['manager@shopflow.test', 'wrong'],       // wrong password
            ['cashier2@shopflow.test', 'secret-pass'], // no override permission
            ['other@shopflow.test', 'secret-pass'],    // manager of another company
            ['nobody@shopflow.test', 'secret-pass'],   // unknown
        ] as [$email, $password]) {
            $this->postJson('/api/v1/pos/discount-approvals', compact('email', 'password'))
                ->assertUnprocessable()
                ->assertJsonPath('errors.email.0', 'These credentials cannot approve discounts.');
        }
    }

    public function test_approval_endpoint_is_throttled_and_needs_orders_create(): void
    {
        $this->manager();
        Sanctum::actingAs($this->userWithRole(P::WAREHOUSE, $this->company));
        $this->postJson('/api/v1/pos/discount-approvals', ['email' => 'manager@shopflow.test', 'password' => 'x'])->assertForbidden();

        // The 403 above already counted: the limiter runs before authorisation (good: no free probing).
        Sanctum::actingAs($this->userWithRole(P::CASHIER, $this->company));
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/v1/pos/discount-approvals', ['email' => 'manager@shopflow.test', 'password' => 'x'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/pos/discount-approvals', ['email' => 'manager@shopflow.test', 'password' => 'x'])->assertStatus(429);
    }

    public function test_token_verification_rules(): void
    {
        $manager = $this->manager();
        $cashier = $this->userWithRole(P::CASHIER, $this->company);
        $token = DiscountApproval::issue($manager, $this->company->id, $cashier->id)['token'];

        $this->assertNotNull(DiscountApproval::verify($token, $this->company->id, $cashier->id));
        $this->assertNull(DiscountApproval::verify($token, $this->company->id, $cashier->id + 1)); // other cashier
        $this->assertNull(DiscountApproval::verify($token, $this->company->id + 1, $cashier->id)); // other company
        // Tampered: change the encrypted value inside the payload (the MAC must reject it).
        $payload = json_decode(base64_decode($token), true);
        $payload['value'] = base64_encode(strrev(base64_decode($payload['value'])));
        $this->assertNull(DiscountApproval::verify(base64_encode(json_encode($payload)), $this->company->id, $cashier->id));
        $this->assertNull(DiscountApproval::verify('not-a-token', $this->company->id, $cashier->id));
        $this->assertNull(DiscountApproval::verify(null, $this->company->id, $cashier->id));

        $this->travel(31)->minutes();
        $this->assertNull(DiscountApproval::verify($token, $this->company->id, $cashier->id)); // expired
        $this->travelBack();

        $manager->roles()->sync([Role::where('name', P::CASHIER)->value('id')]); // demoted
        $this->assertNull(DiscountApproval::verify($token, $this->company->id, $cashier->fresh()->id));
    }

    public function test_discount_limit_compares_amounts_as_percent(): void
    {
        $this->assertFalse(DiscountPolicy::exceedsLimit(1000, 10000));  // exactly 10%
        $this->assertTrue(DiscountPolicy::exceedsLimit(1001, 10000));   // 10.01%
        $this->assertFalse(DiscountPolicy::exceedsLimit(0, 0));
        $this->assertTrue(DiscountPolicy::exceedsLimit(1, 0));
    }

    public function test_products_carry_a_vat_rate(): void
    {
        Sanctum::actingAs($this->userWithRole(P::OWNER, $this->company));

        $this->postJson('/api/v1/products', ['name' => 'Rice', 'sku' => 'RICE', 'price' => 20000, 'vat_rate' => 5])
            ->assertCreated()->assertJsonPath('data.vat_rate', 5);
        $this->postJson('/api/v1/products', ['name' => 'X', 'sku' => 'X', 'price' => 1])
            ->assertCreated()->assertJsonPath('data.vat_rate', 10); // default
        $this->postJson('/api/v1/products', ['name' => 'Y', 'sku' => 'Y', 'price' => 1, 'vat_rate' => 7])
            ->assertJsonValidationErrors(['vat_rate']);

        Product::factory()->for($this->company)->create(['sku' => 'MILK', 'barcode' => '8930000000033']);
        $this->getJson('/api/v1/variants/lookup?code=MILK')->assertJsonPath('data.product.vat_rate', 10);
    }
}
