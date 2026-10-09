<?php

namespace Tests\Feature\Api\V1\Audit;

use App\Audit\Audit;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class AuditLogApiTest extends TestCase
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

    private function log(string $event, string $summary, ?Store $store = null, ?User $actor = null, ?Company $company = null, array $new = []): AuditLog
    {
        return Audit::record($event, $summary, null, $actor ?? $this->owner, $store?->id, ($company ?? $this->company)->id, new: $new);
    }

    public function test_only_users_with_audit_view_can_read_the_trail(): void
    {
        $this->log('order.cancelled', 'Cancelled ORD-1');

        foreach ([P::MANAGER, P::CASHIER, P::WAREHOUSE] as $role) {
            Sanctum::actingAs($this->userWithRole($role, $this->company, [$this->main]));
            $this->getJson('/api/v1/audit-logs')->assertForbidden();
            $this->getJson('/api/v1/audit-logs/events')->assertForbidden();
        }

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/audit-logs?event=order.cancelled')->assertOk()->assertJsonPath('data.meta.total', 1);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/audit-logs')->assertUnauthorized();
    }

    public function test_lists_newest_first_with_the_full_entry(): void
    {
        $this->log('product_variant.updated', 'Updated Variant “COKE” (price)', $this->main, new: ['price' => 13000]);
        $second = $this->log('order.cancelled', 'Cancelled ORD-9', $this->main);
        Sanctum::actingAs($this->owner);

        $res = $this->getJson('/api/v1/audit-logs')->assertOk()
            ->assertJsonPath('data.items.0.id', $second->id)
            ->assertJsonPath('data.items.0.event', 'order.cancelled')
            ->assertJsonPath('data.items.0.store.name', 'Main')
            ->assertJsonPath('data.items.0.actor.id', $this->owner->id)
            ->assertJsonPath('data.items.1.new_values.price', 13000);

        $this->assertStringContainsString($this->owner->email, $res->json('data.items.0.actor.label'));
        $this->getJson("/api/v1/audit-logs/{$second->id}")->assertOk()->assertJsonPath('data.summary', 'Cancelled ORD-9');
    }

    public function test_filters(): void
    {
        $other = $this->userWithRole(P::MANAGER, $this->company, [$this->main]);
        $a = $this->log('order.cancelled', 'Cancelled ORD-1 (duplicate)', $this->main);
        $b = $this->log('customer.deleted', 'Deleted Customer “An”', null, $other);
        $c = $this->log('order.cancelled', 'Cancelled ORD-2', $this->branch, $other);
        AuditLog::query()->whereKey($a->id)->toBase()->update(['created_at' => now()->subDays(10)]);
        Sanctum::actingAs($this->owner);

        $ids = fn (string $query) => collect($this->getJson("/api/v1/audit-logs?{$query}")->assertOk()->json('data.items'))->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$a->id, $c->id], $ids('event=order.cancelled'));
        $this->assertSame([$c->id, $b->id], $ids('user_id='.$other->id));
        $this->assertSame([$c->id], $ids('store_id='.$this->branch->id));
        $this->assertSame([$a->id], $ids('q=duplicate'));
        $this->assertSame([$c->id, $b->id], $ids('from='.now(config('reports.timezone'))->toDateString()));
        $this->assertSame([$a->id], $ids('to='.now(config('reports.timezone'))->subDays(5)->toDateString()));
        $this->assertSame([$a->id], $ids('per_page=2&page=2')); // pagination
        $this->getJson('/api/v1/audit-logs?per_page=2')->assertJsonPath('data.meta.last_page', 2);
        $this->getJson('/api/v1/audit-logs?from=2026-10-09&to=2026-10-01')->assertJsonValidationErrors(['to']);
    }

    public function test_other_companies_are_invisible(): void
    {
        $foreign = Company::factory()->create();
        $theirs = $this->log('order.cancelled', 'Their entry', null, null, $foreign);
        $mine = $this->log('order.cancelled', 'My entry');
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/audit-logs')->assertJsonPath('data.meta.total', 1);
        $this->getJson("/api/v1/audit-logs/{$mine->id}")->assertOk();
        $this->getJson("/api/v1/audit-logs/{$theirs->id}")->assertNotFound();
    }

    public function test_entries_without_a_company_belong_to_nobody_except_a_super_admin_choosing_one(): void
    {
        $orphan = Audit::record('auth.login_failed', 'Failed sign-in attempt', null, null, context: ['email' => 'x@y.z']);
        $this->assertNull($orphan->company_id);
        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/audit-logs')->assertJsonPath('data.meta.total', 0);
        $this->getJson("/api/v1/audit-logs/{$orphan->id}")->assertNotFound();
    }

    public function test_users_who_cannot_see_every_store_only_see_their_stores_and_company_wide_entries(): void
    {
        // Give the Manager role the permission for this test (by default only the Owner has it).
        Role::where('name', P::MANAGER)->firstOrFail()->permissions()->attach(Permission::where('name', 'audit.view')->firstOrFail());
        $manager = $this->userWithRole(P::MANAGER, $this->company, [$this->main]);
        $inMain = $this->log('order.cancelled', 'In main', $this->main);
        $inBranch = $this->log('order.cancelled', 'In branch', $this->branch);
        $wide = $this->log('user.access_changed', 'Company-wide');
        Sanctum::actingAs($manager);

        $ids = collect($this->getJson('/api/v1/audit-logs')->assertOk()->json('data.items'))->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$inMain->id, $wide->id], $ids);
        $this->getJson("/api/v1/audit-logs/{$inBranch->id}")->assertNotFound();
        $this->getJson('/api/v1/audit-logs?store_id='.$this->branch->id)->assertJsonPath('data.meta.total', 0);
    }

    public function test_the_event_list_covers_deliberate_and_automatic_events(): void
    {
        Sanctum::actingAs($this->owner);

        $values = collect($this->getJson('/api/v1/audit-logs/events')->assertOk()->json('data'))->pluck('value');

        $this->assertTrue($values->contains('order.cancelled'));
        $this->assertTrue($values->contains('discount.approved'));
        $this->assertTrue($values->contains('product_variant.updated'));
        $this->assertTrue($values->contains('customer.deleted'));
        $this->assertSame($values->count(), $values->unique()->count());
    }

    public function test_nothing_in_the_api_can_change_the_trail(): void
    {
        $log = $this->log('order.cancelled', 'x');
        Sanctum::actingAs($this->owner);

        $this->patchJson("/api/v1/audit-logs/{$log->id}", ['summary' => 'edited'])->assertStatus(405);
        $this->deleteJson("/api/v1/audit-logs/{$log->id}")->assertStatus(405);
        $this->postJson('/api/v1/audit-logs', ['event' => 'x'])->assertStatus(405);
        $this->assertSame('x', $log->fresh()->summary);
    }
}
