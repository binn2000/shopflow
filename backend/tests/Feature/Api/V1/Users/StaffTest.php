<?php

namespace Tests\Feature\Api\V1\Users;

use App\Actions\Orders\Checkout;
use App\Enums\InventoryTransactionType as T;
use App\Models\Company;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class StaffTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    private Store $main;

    private Store $branch;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
        $this->main = Store::factory()->for($this->company)->create(['name' => 'Main']);
        $this->branch = Store::factory()->for($this->company)->create(['name' => 'Branch']);
        $this->owner = $this->userWithRole(P::OWNER, $this->company);
    }

    private function create(array $extra = [])
    {
        return $this->postJson('/api/v1/staff', [
            'name' => 'Lê Cường', 'email' => 'cuong@shopflow.test', 'password' => 'secret-pass-1',
            'roles' => [P::CASHIER], 'store_ids' => [$this->main->id], ...$extra,
        ]);
    }

    public function test_the_list_shows_this_companys_staff_with_roles_and_stores(): void
    {
        $cashier = $this->userWithRole(P::CASHIER, $this->company, [$this->main]);
        $cashier->forceFill(['name' => 'Zed Cashier'])->save();
        $this->userWithRole(P::CASHIER, Company::factory()->create()); // another company
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/staff')->assertOk()->assertJsonPath('data.meta.total', 2);
        $this->getJson('/api/v1/staff?role=cashier')->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.items.0.roles.0.name', 'cashier')
            ->assertJsonPath('data.items.0.stores.0.name', 'Main');
        $this->getJson('/api/v1/staff?q=Zed')->assertJsonPath('data.items.0.id', $cashier->id);
        $this->getJson('/api/v1/staff/roles')->assertOk()->assertJsonMissing(['name' => 'super_admin'])->assertJsonFragment(['name' => 'warehouse']);
    }

    public function test_an_owner_creates_staff_and_the_access_is_audited(): void
    {
        Sanctum::actingAs($this->owner);

        $id = $this->create()->assertCreated()
            ->assertJsonPath('data.email', 'cuong@shopflow.test')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.roles.0.name', 'cashier')
            ->assertJsonPath('data.stores.0.id', $this->main->id)
            ->json('data.id');

        $user = User::findOrFail($id);
        $this->assertSame($this->company->id, $user->company_id);
        $this->assertNotSame('secret-pass-1', $user->password); // hashed
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.access_changed', 'subject_id' => $id]);

        // The new account can sign in and acts as a cashier of Main only.
        $this->postJson('/api/v1/auth/login', ['email' => 'cuong@shopflow.test', 'password' => 'secret-pass-1'])->assertOk();
    }

    public function test_creation_rules(): void
    {
        $foreignStore = Store::factory()->create();
        Sanctum::actingAs($this->owner);

        $this->create(['roles' => ['super_admin']])->assertStatus(422)->assertJsonValidationErrors(['roles']);
        $this->create(['roles' => ['nonsense']])->assertStatus(422)->assertJsonValidationErrors(['roles']);
        $this->create(['store_ids' => [$foreignStore->id]])->assertStatus(422)->assertJsonValidationErrors(['store_ids']);
        $this->create(['password' => 'short'])->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->create(['email' => $this->owner->email])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->assertSame(1, User::where('company_id', $this->company->id)->count());
    }

    public function test_only_users_with_the_permissions_may_manage_staff(): void
    {
        $manager = $this->userWithRole(P::MANAGER, $this->company, [$this->main]); // users.view only
        $cashier = $this->userWithRole(P::CASHIER, $this->company, [$this->main]);
        $target = $this->userWithRole(P::WAREHOUSE, $this->company, [$this->main]);

        Sanctum::actingAs($manager);
        $this->getJson('/api/v1/staff')->assertOk();
        $this->create()->assertForbidden();
        $this->patchJson("/api/v1/staff/{$target->id}", ['name' => 'x'])->assertForbidden();
        $this->deleteJson("/api/v1/staff/{$target->id}")->assertForbidden();

        Sanctum::actingAs($cashier);
        $this->getJson('/api/v1/staff')->assertForbidden();

        Sanctum::actingAs($this->userWithRole(P::OWNER, Company::factory()->create()));
        $this->getJson("/api/v1/staff/{$target->id}")->assertNotFound();
        $this->patchJson("/api/v1/staff/{$target->id}", ['name' => 'x'])->assertNotFound();
    }

    public function test_roles_and_stores_change_and_a_password_reset_signs_the_user_out(): void
    {
        $user = $this->userWithRole(P::CASHIER, $this->company, [$this->main]);
        $user->createToken('phone');
        Sanctum::actingAs($this->owner);

        $this->patchJson("/api/v1/staff/{$user->id}", ['roles' => [P::WAREHOUSE], 'store_ids' => [$this->main->id, $this->branch->id]])
            ->assertOk()->assertJsonPath('data.roles.0.name', 'warehouse')->assertJsonCount(2, 'data.stores');
        $this->assertSame(1, $user->tokens()->count()); // an access change does not sign anyone out

        $this->patchJson("/api/v1/staff/{$user->id}", ['password' => 'brand-new-pass'])->assertOk();
        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.sessions_revoked', 'subject_id' => $user->id]);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'brand-new-pass'])->assertOk();
    }

    public function test_deactivating_blocks_sign_in_and_kills_existing_tokens(): void
    {
        $user = $this->userWithRole(P::CASHIER, $this->company, [$this->main]);
        $user->forceFill(['password' => 'cashier-pass-1'])->save();
        $plain = $user->createToken('phone')->plainTextToken;
        Sanctum::actingAs($this->owner);

        $this->patchJson("/api/v1/staff/{$user->id}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);

        $this->assertSame(0, $user->tokens()->count());
        // The same answer as a wrong password: the response does not reveal the account exists.
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'cashier-pass-1'])
            ->assertStatus(401)->assertJsonPath('message', 'Unauthenticated.');

        // Defence in depth: a token that somehow survived is refused too.
        $this->app['auth']->forgetGuards();
        $survivor = $user->createToken('late')->plainTextToken;
        $this->withHeader('Authorization', "Bearer {$survivor}")->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertNotEmpty($plain);

        // And it can be switched back on.
        Sanctum::actingAs($this->owner);
        $this->patchJson("/api/v1/staff/{$user->id}", ['is_active' => true])->assertOk();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'cashier-pass-1'])->assertOk();
    }

    public function test_nobody_locks_themselves_out(): void
    {
        Sanctum::actingAs($this->owner);

        $this->patchJson("/api/v1/staff/{$this->owner->id}", ['is_active' => false])->assertStatus(422)->assertJsonValidationErrors(['is_active']);
        $this->patchJson("/api/v1/staff/{$this->owner->id}", ['roles' => [P::CASHIER]])->assertStatus(422)->assertJsonValidationErrors(['roles']);
        $this->patchJson("/api/v1/staff/{$this->owner->id}", ['name' => 'Renamed Owner'])->assertOk(); // other changes are fine
        $this->deleteJson("/api/v1/staff/{$this->owner->id}")->assertForbidden();
        $this->assertTrue($this->owner->fresh()->is_active);
    }

    public function test_a_user_without_history_is_deleted_but_one_with_sales_is_kept(): void
    {
        $spare = $this->userWithRole(P::WAREHOUSE, $this->company, [$this->main]);
        $seller = $this->userWithRole(P::CASHIER, $this->company, [$this->main]);
        $coke = Product::factory()->for($this->company)->create(['price' => 10000])->defaultVariant;
        app(InventoryService::class)->move($this->main, T::Purchase, [new StockLine($coke->id, 5)]);
        app(Checkout::class)->execute($this->main, $seller, (string) Str::uuid(), [
            'lines' => [['product_variant_id' => $coke->id, 'quantity' => 1]],
            'expected_total' => 10000,
            'payments' => [['method' => 'cash', 'amount' => 10000]],
        ]);
        Sanctum::actingAs($this->owner);

        $this->deleteJson("/api/v1/staff/{$spare->id}")->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $spare->id]);

        $this->deleteJson("/api/v1/staff/{$seller->id}")->assertStatus(409);
        $this->assertDatabaseHas('users', ['id' => $seller->id]);
        $this->assertTrue($seller->fresh()->roles()->exists()); // the failed delete rolled back
    }
}
