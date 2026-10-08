<?php

namespace Tests\Feature\Api\V1\Pos;

use App\Models\Company;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Pricing\DiscountPolicy;
use App\Support\Authorization\PermissionCatalog as P;
use App\Support\DiscountApproval;
use App\Support\SaleFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class PosTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Store $store;

    private int $variantId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->store = Store::factory()->for($this->company)->create();
        $this->variantId = Product::factory()->for($this->company)->create()->defaultVariant->id;
        RateLimiter::clear('manager@shopflow.test|127.0.0.1');
    }

    private function manager(string $email = 'manager@shopflow.test', ?Company $company = null): User
    {
        $m = $this->userWithRole(P::MANAGER, $company ?? $this->company);
        $m->forceFill(['email' => $email, 'password' => 'secret-pass'])->save();

        return $m;
    }

    /** The sale being approved (ADR-020): store, sale key and cart, plus the manager's credentials. */
    private function approval(string $email, string $password, array $overrides = []): array
    {
        return array_merge([
            'email' => $email,
            'password' => $password,
            'store_id' => $this->store->id,
            'sale_key' => (string) Str::uuid(),
            'lines' => [['product_variant_id' => $this->variantId, 'quantity' => 2, 'discount' => ['type' => 'percent', 'value' => 30]]],
            'order_discount' => null,
        ], $overrides);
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
        $cashier = $this->userWithRole(P::CASHIER, $this->company, [$this->store]);
        Sanctum::actingAs($cashier);
        $body = $this->approval('manager@shopflow.test', 'secret-pass');

        $res = $this->postJson('/api/v1/pos/discount-approvals', $body)
            ->assertOk()
            ->assertJsonPath('data.approver.id', $manager->id);

        $grant = DiscountApproval::verify(
            $res->json('data.token'), $this->company->id, $cashier->id, $this->store->id,
            $body['sale_key'], SaleFingerprint::cart($body['lines'], null),
        );
        $this->assertTrue($manager->is($grant?->approver));
    }

    public function test_approval_request_must_describe_a_sale_in_an_accessible_store(): void
    {
        $this->manager();
        Sanctum::actingAs($this->userWithRole(P::CASHIER, $this->company, [$this->store]));

        $this->postJson('/api/v1/pos/discount-approvals', ['email' => 'manager@shopflow.test', 'password' => 'secret-pass'])
            ->assertJsonValidationErrors(['store_id', 'sale_key', 'lines']);

        $other = Store::factory()->for($this->company)->create(); // not assigned
        $this->postJson('/api/v1/pos/discount-approvals', $this->approval('manager@shopflow.test', 'secret-pass', ['store_id' => $other->id]))
            ->assertForbidden();
    }

    public function test_bad_or_unauthorised_credentials_get_the_same_error(): void
    {
        $this->manager();
        $this->manager('other@shopflow.test', Company::factory()->create());
        $cashier2 = $this->userWithRole(P::CASHIER, $this->company);
        $cashier2->forceFill(['email' => 'cashier2@shopflow.test', 'password' => 'secret-pass'])->save();
        Sanctum::actingAs($this->userWithRole(P::CASHIER, $this->company, [$this->store]));

        foreach ([
            ['manager@shopflow.test', 'wrong'],       // wrong password
            ['cashier2@shopflow.test', 'secret-pass'], // no override permission
            ['other@shopflow.test', 'secret-pass'],    // manager of another company
            ['nobody@shopflow.test', 'secret-pass'],   // unknown
        ] as [$email, $password]) {
            $this->postJson('/api/v1/pos/discount-approvals', $this->approval($email, $password))
                ->assertUnprocessable()
                ->assertJsonPath('errors.email.0', 'These credentials cannot approve discounts.');
        }
    }

    public function test_approval_endpoint_is_throttled_and_needs_orders_create(): void
    {
        $this->manager();
        Sanctum::actingAs($this->userWithRole(P::WAREHOUSE, $this->company, [$this->store]));
        $this->postJson('/api/v1/pos/discount-approvals', $this->approval('manager@shopflow.test', 'x'))->assertForbidden();

        // The 403 above already counted: the limiter runs before authorisation (good: no free probing).
        Sanctum::actingAs($this->userWithRole(P::CASHIER, $this->company, [$this->store]));
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/v1/pos/discount-approvals', $this->approval('manager@shopflow.test', 'x'))->assertUnprocessable();
        }
        $this->postJson('/api/v1/pos/discount-approvals', $this->approval('manager@shopflow.test', 'x'))->assertStatus(429);
    }

    public function test_token_verification_rules(): void
    {
        $manager = $this->manager();
        $cashier = $this->userWithRole(P::CASHIER, $this->company);
        $c = $this->company->id;
        $s = $this->store->id;
        $key = (string) Str::uuid();
        $cart = SaleFingerprint::cart([['product_variant_id' => 1, 'quantity' => 2]], ['type' => 'percent', 'value' => 20]);
        $token = DiscountApproval::issue($manager, $c, $cashier->id, $s, $key, $cart)['token'];

        $this->assertNotNull(DiscountApproval::verify($token, $c, $cashier->id, $s, $key, $cart));
        $this->assertNull(DiscountApproval::verify($token, $c, $cashier->id + 1, $s, $key, $cart)); // other cashier
        $this->assertNull(DiscountApproval::verify($token, $c + 1, $cashier->id, $s, $key, $cart)); // other company
        $this->assertNull(DiscountApproval::verify($token, $c, $cashier->id, $s + 1, $key, $cart)); // other store
        $this->assertNull(DiscountApproval::verify($token, $c, $cashier->id, $s, (string) Str::uuid(), $cart)); // other sale
        $otherCart = SaleFingerprint::cart([['product_variant_id' => 1, 'quantity' => 3]], ['type' => 'percent', 'value' => 20]);
        $this->assertNull(DiscountApproval::verify($token, $c, $cashier->id, $s, $key, $otherCart)); // cart changed
        // Tampered: change the encrypted value inside the payload (the MAC must reject it).
        $payload = json_decode(base64_decode($token), true);
        $payload['value'] = base64_encode(strrev(base64_decode($payload['value'])));
        $this->assertNull(DiscountApproval::verify(base64_encode(json_encode($payload)), $c, $cashier->id, $s, $key, $cart));
        $this->assertNull(DiscountApproval::verify('not-a-token', $c, $cashier->id, $s, $key, $cart));
        $this->assertNull(DiscountApproval::verify(null, $c, $cashier->id, $s, $key, $cart));

        $this->travel(31)->minutes();
        $this->assertNull(DiscountApproval::verify($token, $c, $cashier->id, $s, $key, $cart)); // expired
        $this->travelBack();

        $manager->roles()->sync([Role::where('name', P::CASHIER)->value('id')]); // demoted
        $this->assertNull(DiscountApproval::verify($token, $c, $cashier->id, $s, $key, $cart));
    }

    public function test_cart_fingerprint_ignores_line_order_but_not_content(): void
    {
        $a = ['product_variant_id' => 1, 'quantity' => 2, 'discount' => ['type' => 'percent', 'value' => 5]];
        $b = ['product_variant_id' => 2, 'quantity' => 1];

        $this->assertSame(SaleFingerprint::cart([$a, $b], null), SaleFingerprint::cart([$b, $a], null));
        $this->assertNotSame(SaleFingerprint::cart([$a, $b], null), SaleFingerprint::cart([$a], null));
        $this->assertNotSame(
            SaleFingerprint::cart([$a, $b], null),
            SaleFingerprint::cart([$a, $b], ['type' => 'amount', 'value' => 1]),
        );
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
