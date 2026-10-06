<?php

namespace Tests\Feature\Api\V1\Categories;

use App\Models\Category;
use App\Models\Company;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->company = Company::factory()->create();
    }

    private function actingAsRole(string $role): void
    {
        Sanctum::actingAs($this->userWithRole($role, $role === P::SUPER_ADMIN ? null : $this->company));
    }

    public function test_index_lists_only_own_company_categories_sorted_and_paginated(): void
    {
        Category::factory()->for($this->company)->create(['name' => 'Drinks', 'sort_order' => 2]);
        Category::factory()->for($this->company)->create(['name' => 'Snacks', 'sort_order' => 1]);
        Category::factory()->create(['name' => 'Foreign']);
        $this->actingAsRole(P::CASHIER);

        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.name', 'Snacks')
            ->assertJsonPath('data.items.1.name', 'Drinks')
            ->assertJsonPath('data.meta.total', 2)
            ->assertJsonPath('data.meta.current_page', 1);
    }

    public function test_index_filters_by_search_and_active_flag(): void
    {
        Category::factory()->for($this->company)->create(['name' => 'Coffee']);
        Category::factory()->for($this->company)->create(['name' => 'Tea', 'is_active' => false]);
        Category::factory()->for($this->company)->create(['name' => '100% Juice']);
        $this->actingAsRole(P::CASHIER);

        $this->getJson('/api/v1/categories?q=cof')->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.name', 'Coffee');
        $this->getJson('/api/v1/categories?is_active=0')->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.name', 'Tea');
        $this->getJson('/api/v1/categories?q=%25')->assertJsonCount(1, 'data.items'); // "%" is literal, not wildcard
        $this->getJson('/api/v1/categories?per_page=500')->assertUnprocessable();
    }

    public function test_owner_and_manager_can_create_category(): void
    {
        foreach ([P::OWNER => 'Bakery', P::MANAGER => 'Dairy'] as $role => $name) {
            $this->actingAsRole($role);

            $this->postJson('/api/v1/categories', ['name' => $name, 'sort_order' => 3])
                ->assertCreated()
                ->assertJsonPath('data.name', $name)
                ->assertJsonPath('data.is_active', true)
                ->assertJsonPath('data.sort_order', 3);
            $this->assertDatabaseHas('categories', ['name' => $name, 'company_id' => $this->company->id]);
        }
    }

    public function test_company_id_cannot_be_injected_on_create(): void
    {
        $other = Company::factory()->create();
        $this->actingAsRole(P::OWNER);

        $this->postJson('/api/v1/categories', ['name' => 'Sneaky', 'company_id' => $other->id])->assertCreated();

        $this->assertDatabaseHas('categories', ['name' => 'Sneaky', 'company_id' => $this->company->id]);
    }

    public function test_cashier_and_warehouse_cannot_create_update_or_delete(): void
    {
        $category = Category::factory()->for($this->company)->create(['name' => 'Locked']);

        foreach ([P::CASHIER, P::WAREHOUSE] as $role) {
            $this->actingAsRole($role);

            $this->postJson('/api/v1/categories', ['name' => 'X'])->assertForbidden()->assertJson(['success' => false]);
            $this->patchJson("/api/v1/categories/{$category->id}", ['name' => 'Y'])->assertForbidden();
            $this->deleteJson("/api/v1/categories/{$category->id}")->assertForbidden();
            $this->getJson("/api/v1/categories/{$category->id}")->assertOk();
        }
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Locked']);
    }

    public function test_name_is_required_and_unique_per_company(): void
    {
        Category::factory()->for($this->company)->create(['name' => 'Drinks']);
        Category::factory()->create(['name' => 'Snacks']); // other company: same name allowed
        $this->actingAsRole(P::OWNER);

        $this->postJson('/api/v1/categories', [])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->postJson('/api/v1/categories', ['name' => 'Drinks'])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->postJson('/api/v1/categories', ['name' => 'Snacks'])->assertCreated();
        $this->postJson('/api/v1/categories', ['name' => str_repeat('a', 121)])->assertUnprocessable();
    }

    public function test_update_category(): void
    {
        $category = Category::factory()->for($this->company)->create(['name' => 'Drinks']);
        Category::factory()->for($this->company)->create(['name' => 'Snacks']);
        $this->actingAsRole(P::MANAGER);

        $this->patchJson("/api/v1/categories/{$category->id}", ['name' => 'Drinks'])->assertOk(); // own name ok
        $this->patchJson("/api/v1/categories/{$category->id}", ['name' => 'Snacks'])->assertUnprocessable();
        $this->patchJson("/api/v1/categories/{$category->id}", ['name' => 'Beverages', 'is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.name', 'Beverages')
            ->assertJsonPath('data.is_active', false);
    }

    public function test_delete_category(): void
    {
        $category = Category::factory()->for($this->company)->create();
        $this->actingAsRole(P::OWNER);

        $this->deleteJson("/api/v1/categories/{$category->id}")->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    public function test_other_company_category_is_not_found_for_every_action(): void
    {
        $foreign = Category::factory()->create(['name' => 'Foreign']);
        $this->actingAsRole(P::OWNER);

        $this->getJson("/api/v1/categories/{$foreign->id}")->assertNotFound()->assertJson(['success' => false]);
        $this->patchJson("/api/v1/categories/{$foreign->id}", ['name' => 'Hacked'])->assertNotFound();
        $this->deleteJson("/api/v1/categories/{$foreign->id}")->assertNotFound();
        $this->assertDatabaseHas('categories', ['id' => $foreign->id, 'name' => 'Foreign']);
    }

    public function test_super_admin_needs_company_header(): void
    {
        Category::factory()->for($this->company)->create(['name' => 'Drinks']);
        $this->actingAsRole(P::SUPER_ADMIN);

        $this->getJson('/api/v1/categories')->assertForbidden();
        $this->getJson('/api/v1/categories', ['X-Company-Id' => '999999'])->assertForbidden();
        $this->getJson('/api/v1/categories', ['X-Company-Id' => (string) $this->company->id])
            ->assertOk()
            ->assertJsonPath('data.items.0.name', 'Drinks');
        $this->postJson('/api/v1/categories', ['name' => 'Admin made'], ['X-Company-Id' => (string) $this->company->id])
            ->assertCreated();
        $this->assertDatabaseHas('categories', ['name' => 'Admin made', 'company_id' => $this->company->id]);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/categories')->assertUnauthorized();
        $this->postJson('/api/v1/categories', ['name' => 'x'])->assertUnauthorized();
    }
}
