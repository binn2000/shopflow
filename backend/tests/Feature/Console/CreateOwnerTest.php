<?php

namespace Tests\Feature\Console;

use App\Models\User;
use App\Support\Authorization\PermissionCatalog as P;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class CreateOwnerTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    public function test_it_creates_company_store_and_an_owner_who_can_sign_in(): void
    {
        $this->seedRoles();
        putenv('SHOPFLOW_OWNER_PASSWORD=a-long-secret-passphrase');

        $this->artisan('shopflow:create-owner', ['--company' => 'Acme', '--store' => 'HQ', '--name' => 'Ann', '--email' => 'Ann@Acme.test'])
            ->assertSuccessful();
        putenv('SHOPFLOW_OWNER_PASSWORD');

        $user = User::query()->where('email', 'ann@acme.test')->firstOrFail();
        $this->assertTrue($user->hasRole(P::OWNER));
        $this->assertSame(1, $user->stores()->count());
        $this->postJson('/api/v1/auth/login', ['email' => 'ann@acme.test', 'password' => 'a-long-secret-passphrase'])->assertOk();
    }

    public function test_a_short_password_or_a_taken_email_is_refused_and_nothing_is_created(): void
    {
        $this->seedRoles();
        User::factory()->create(['email' => 'taken@acme.test']);
        $before = User::count();

        putenv('SHOPFLOW_OWNER_PASSWORD=short');
        $this->artisan('shopflow:create-owner', ['--company' => 'Acme', '--store' => 'HQ', '--name' => 'Ann', '--email' => 'new@acme.test'])->assertFailed();
        putenv('SHOPFLOW_OWNER_PASSWORD=a-long-secret-passphrase');
        $this->artisan('shopflow:create-owner', ['--company' => 'Acme', '--store' => 'HQ', '--name' => 'Ann', '--email' => 'taken@acme.test'])->assertFailed();
        putenv('SHOPFLOW_OWNER_PASSWORD');

        $this->assertSame($before, User::count());
        $this->assertDatabaseCount('companies', 0);
    }

    public function test_the_demo_seeder_creates_no_accounts_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->run(); // `db:seed` itself refuses in production

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('companies', 0);
        $this->assertDatabaseHas('roles', ['name' => P::OWNER]); // permissions are still synced
    }
}
