<?php

namespace Tests\Feature\Api\V1\Units;

use App\Models\Company;
use App\Models\Unit;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class UnitTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
    }

    public function test_owner_crud_and_company_scoping(): void
    {
        $foreign = Unit::factory()->create(['name' => 'Foreign']);
        Sanctum::actingAs($this->userWithRole(P::OWNER, $this->company));

        $id = $this->postJson('/api/v1/units', ['name' => 'Bottle'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/units', ['name' => 'Bottle'])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->getJson('/api/v1/units')->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.name', 'Bottle');
        $this->patchJson("/api/v1/units/{$id}", ['name' => 'Box'])->assertOk()->assertJsonPath('data.name', 'Box');
        $this->getJson("/api/v1/units/{$foreign->id}")->assertNotFound();
        $this->deleteJson("/api/v1/units/{$id}")->assertOk();
        $this->assertDatabaseMissing('units', ['id' => $id]);
    }

    public function test_cashier_is_read_only(): void
    {
        $unit = Unit::factory()->for($this->company)->create();
        Sanctum::actingAs($this->userWithRole(P::CASHIER, $this->company));

        $this->getJson("/api/v1/units/{$unit->id}")->assertOk();
        $this->postJson('/api/v1/units', ['name' => 'X'])->assertForbidden();
        $this->deleteJson("/api/v1/units/{$unit->id}")->assertForbidden();
    }
}
