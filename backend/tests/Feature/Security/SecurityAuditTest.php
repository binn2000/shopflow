<?php

namespace Tests\Feature\Security;

use App\Models\Company;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

/**
 * TASK-032: regression checks that hold for the whole API surface, not for one endpoint.
 */
class SecurityAuditTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    /** Routes that are public on purpose (no bearer token). */
    private const PUBLIC = ['api/v1/health', 'api/v1/health/ready', 'api/v1/auth/login', 'api/v1/exports/{export}/download', 'api/v1/webhooks/sepay'];

    /** @return list<LaravelRoute> */
    private function apiRoutes(): array
    {
        return array_values(array_filter(
            Route::getRoutes()->getRoutes(),
            fn (LaravelRoute $r) => str_starts_with($r->uri(), 'api/v1/') && ! in_array($r->uri(), self::PUBLIC, true),
        ));
    }

    private function concrete(LaravelRoute $route, int $id = 1): string
    {
        return '/'.preg_replace('/\{[^}]+\}/', (string) $id, $route->uri());
    }

    private function methodOf(LaravelRoute $route): string
    {
        return collect($route->methods())->first(fn ($m) => ! in_array($m, ['HEAD', 'OPTIONS'], true));
    }

    public function test_every_api_route_except_the_public_ones_rejects_guests(): void
    {
        $this->seedRoles();
        $checked = 0;
        foreach ($this->apiRoutes() as $route) {
            $res = $this->json($this->methodOf($route), $this->concrete($route));
            $this->assertSame(401, $res->getStatusCode(), "{$this->methodOf($route)} {$route->uri()} answered {$res->getStatusCode()} to a guest");
            $this->assertFalse($res->json('success'), $route->uri());
            $checked++;
        }
        $this->assertGreaterThan(80, $checked, 'The route list looks too short — is the filter wrong?');
    }

    public function test_every_public_route_is_on_the_allow_list_and_nothing_else_is_unauthenticated(): void
    {
        $open = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (LaravelRoute $r) => str_starts_with($r->uri(), 'api/v1/'))
            ->filter(fn (LaravelRoute $r) => ! collect($r->gatherMiddleware())->contains(fn ($m) => is_string($m) && (str_starts_with($m, 'auth') || $m === 'signed')))
            ->map(fn (LaravelRoute $r) => $r->uri())->unique()->values()->all();

        // The channel auth route is behind auth:sanctum; the export download
        // is protected by `signed`, which the filter above already excludes.
        $this->assertEqualsCanonicalizing(['api/v1/health', 'api/v1/health/ready', 'api/v1/auth/login', 'api/v1/webhooks/sepay'], $open);
    }

    public function test_store_routes_hide_other_companies_and_unassigned_stores(): void
    {
        $this->seedRoles();
        $mine = Company::factory()->create();
        $theirs = Company::factory()->create();
        $myStore = Store::factory()->for($mine)->create();
        $otherStore = Store::factory()->for($theirs)->create();
        $unassigned = Store::factory()->for($mine)->create();
        // A Cashier has no `stores.access_all`, unlike Owner/Manager, so only assigned stores are reachable.
        Sanctum::actingAs($this->userWithRole(P::CASHIER, $mine, [$myStore]));

        $storeRoutes = array_filter($this->apiRoutes(), fn (LaravelRoute $r) => str_contains($r->uri(), 'stores/{store}'));
        $this->assertNotEmpty($storeRoutes);
        foreach ($storeRoutes as $route) {
            foreach ([$otherStore, $unassigned] as $store) {
                $uri = '/'.str_replace('{store}', (string) $store->id, preg_replace('/\{(?!store\})[^}]+\}/', '1', $route->uri()));
                $status = $this->json($this->methodOf($route), $uri)->getStatusCode();
                $this->assertContains($status, [403, 404], "{$this->methodOf($route)} {$route->uri()} let a user into store {$store->id} (HTTP {$status})");
            }
        }
    }

    public function test_company_scoped_resources_of_another_company_are_not_found(): void
    {
        $this->seedRoles();
        $mine = Company::factory()->create();
        $theirs = Company::factory()->create();
        Sanctum::actingAs($this->userWithRole(P::OWNER, $mine, [Store::factory()->for($mine)->create()]));
        $foreign = Product::factory()->for($theirs)->create();

        $this->getJson("/api/v1/products/{$foreign->id}")->assertNotFound();
        $this->patchJson("/api/v1/products/{$foreign->id}", ['name' => 'Hacked'])->assertNotFound();
        $this->deleteJson("/api/v1/products/{$foreign->id}")->assertNotFound();
        $this->assertDatabaseMissing('products', ['name' => 'Hacked']);
    }

    public function test_company_id_and_privileged_fields_in_the_body_are_ignored(): void
    {
        $this->seedRoles();
        $mine = Company::factory()->create();
        $theirs = Company::factory()->create();
        $store = Store::factory()->for($mine)->create();
        $cashier = $this->userWithRole(P::CASHIER, $mine, [$store]);
        Sanctum::actingAs($cashier);

        $this->patchJson('/api/v1/profile', ['name' => 'New Name', 'company_id' => $theirs->id, 'is_active' => false, 'roles' => [P::OWNER]])
            ->assertStatus(200);
        $cashier->refresh();
        $this->assertSame($mine->id, $cashier->company_id);
        $this->assertTrue((bool) $cashier->is_active);
        $this->assertSame([P::CASHIER], $cashier->roles()->pluck('name')->all());
    }

    public function test_a_deactivated_user_loses_access_with_an_existing_token(): void
    {
        $this->seedRoles();
        $company = Company::factory()->create();
        $user = $this->userWithRole(P::MANAGER, $company, [Store::factory()->for($company)->create()]);
        $token = $user->createToken('t')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        $user->forceFill(['is_active' => false])->save();
        $this->app['auth']->forgetGuards(); // a new request, not the cached user of the previous one
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_login_is_throttled_and_never_says_which_half_was_wrong(): void
    {
        $this->seedRoles();
        User::factory()->create(['email' => 'known@shopflow.test', 'password' => 'correct-password']);

        $wrongPassword = $this->postJson('/api/v1/auth/login', ['email' => 'known@shopflow.test', 'password' => 'nope-nope-nope']);
        $unknownEmail = $this->postJson('/api/v1/auth/login', ['email' => 'nobody@shopflow.test', 'password' => 'nope-nope-nope']);
        $this->assertSame($wrongPassword->getStatusCode(), $unknownEmail->getStatusCode());
        $this->assertSame($wrongPassword->json('message'), $unknownEmail->json('message'));

        for ($i = 0; $i < 6; $i++) {
            $last = $this->postJson('/api/v1/auth/login', ['email' => 'known@shopflow.test', 'password' => 'nope-nope-nope']);
        }
        $last->assertStatus(429);
        // Even the right password is refused while throttled.
        $this->postJson('/api/v1/auth/login', ['email' => 'known@shopflow.test', 'password' => 'correct-password'])->assertStatus(429);
    }

    public function test_an_unexpected_error_never_leaks_internals_even_with_debug_on(): void
    {
        config(['app.debug' => true]);
        Route::middleware('api')->get('api/v1/_boom', fn () => throw new \RuntimeException('SQLSTATE[HY000] secret-table password=hunter2 at /var/www/app.php'));

        $res = $this->getJson('/api/v1/_boom')->assertStatus(500);
        $body = $res->getContent();
        foreach (['SQLSTATE', 'hunter2', 'secret-table', '/var/www', 'trace', 'RuntimeException', 'vendor/'] as $needle) {
            $this->assertStringNotContainsString($needle, $body, "500 response leaks '{$needle}'");
        }
        $this->assertFalse($res->json('success'));
    }

    public function test_responses_never_contain_password_hashes_or_tokens(): void
    {
        $this->seedRoles();
        $company = Company::factory()->create();
        $owner = $this->userWithRole(P::OWNER, $company, [Store::factory()->for($company)->create()]);
        Sanctum::actingAs($owner);

        foreach (['/api/v1/auth/me', '/api/v1/staff'] as $url) {
            $body = $this->getJson($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('"password"', $body, $url);
            $this->assertStringNotContainsString('remember_token', $body, $url);
            $this->assertStringNotContainsString($owner->password, $body, $url);
        }
    }

    public function test_malformed_input_is_rejected_not_crashed(): void
    {
        $this->seedRoles();
        $company = Company::factory()->create();
        $store = Store::factory()->for($company)->create();
        Sanctum::actingAs($this->userWithRole(P::MANAGER, $company, [$store]));

        $this->getJson("/api/v1/stores/{$store->id}/inventory?per_page=-1&q[]=x&sort=name;drop table users")->assertStatus(422);
        $this->getJson('/api/v1/products?q='.urlencode("' OR 1=1 --"))->assertOk();
        $this->getJson("/api/v1/stores/{$store->id}/reports/sales?from=not-a-date&to=2026-01-01")->assertStatus(422);
        $this->postJson("/api/v1/stores/{$store->id}/stock-adjustments", ['items' => 'x'])->assertStatus(422);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_api_responses_carry_defensive_headers(): void
    {
        foreach ([$this->getJson('/api/v1/health'), $this->getJson('/api/v1/auth/me'), $this->getJson('/api/v1/nope')] as $res) {
            $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
            $this->assertSame('no-referrer', $res->headers->get('Referrer-Policy'));
            $this->assertSame('DENY', $res->headers->get('X-Frame-Options'));
            $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        }
    }
}
