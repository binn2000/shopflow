<?php

namespace Tests\Feature\Api\V1\Users;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->user = $this->userWithRole(P::CASHIER, Company::factory()->create());
        $this->user->forceFill(['password' => 'old-password-1'])->save();
    }

    public function test_the_name_can_change_without_the_password(): void
    {
        Sanctum::actingAs($this->user);

        $this->patchJson('/api/v1/profile', ['name' => 'Nguyễn Văn An'])
            ->assertOk()->assertJsonPath('data.user.name', 'Nguyễn Văn An');
        $this->assertSame('Nguyễn Văn An', $this->user->fresh()->name);
    }

    public function test_changing_the_email_needs_the_current_password_and_a_free_address(): void
    {
        Sanctum::actingAs($this->user);
        User::factory()->create(['email' => 'taken@shopflow.test']);

        $this->patchJson('/api/v1/profile', ['email' => 'new@shopflow.test'])->assertStatus(422)->assertJsonValidationErrors(['current_password']);
        $this->patchJson('/api/v1/profile', ['email' => 'new@shopflow.test', 'current_password' => 'wrong'])->assertStatus(422)->assertJsonValidationErrors(['current_password']);
        $this->patchJson('/api/v1/profile', ['email' => 'taken@shopflow.test', 'current_password' => 'old-password-1'])->assertStatus(422)->assertJsonValidationErrors(['email']);

        $this->patchJson('/api/v1/profile', ['email' => 'New@ShopFlow.test', 'current_password' => 'old-password-1'])
            ->assertOk()->assertJsonPath('data.user.email', 'new@shopflow.test');
    }

    public function test_the_password_changes_and_other_devices_are_signed_out(): void
    {
        $other = $this->user->createToken('phone')->plainTextToken;
        $this->assertNotEmpty($other);
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/profile/password', ['current_password' => 'wrong', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])->assertStatus(422)->assertJsonValidationErrors(['current_password']);
        $this->postJson('/api/v1/profile/password', ['current_password' => 'old-password-1', 'password' => 'new-password-1', 'password_confirmation' => 'different'])->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->postJson('/api/v1/profile/password', ['current_password' => 'old-password-1', 'password' => 'old-password-1', 'password_confirmation' => 'old-password-1'])->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->postJson('/api/v1/profile/password', ['current_password' => 'old-password-1', 'password' => 'short', 'password_confirmation' => 'short'])->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->assertSame(1, $this->user->tokens()->count()); // nothing was revoked by the refused attempts

        $this->postJson('/api/v1/profile/password', ['current_password' => 'old-password-1', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])->assertOk();

        $this->assertSame(0, $this->user->tokens()->count()); // the phone's token is gone (actingAs keeps its fake one)
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.password_changed', 'user_id' => $this->user->id]);
        $this->assertStringNotContainsString('new-password-1', json_encode(AuditLog::all()->toArray()));

        $this->postJson('/api/v1/auth/login', ['email' => $this->user->email, 'password' => 'old-password-1'])->assertStatus(401);
        $this->postJson('/api/v1/auth/login', ['email' => $this->user->email, 'password' => 'new-password-1'])->assertOk();
    }

    public function test_the_profile_needs_a_signed_in_user(): void
    {
        $this->patchJson('/api/v1/profile', ['name' => 'x'])->assertUnauthorized();
        $this->postJson('/api/v1/profile/password', [])->assertUnauthorized();
    }
}
