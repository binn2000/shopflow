<?php

namespace Tests\Feature\Api\V1\Products;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\Unit;
use App\Support\Authorization\PermissionCatalog as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class LookupDeletionGuardTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    public function test_category_brand_and_unit_in_use_cannot_be_deleted(): void
    {
        $this->seedRoles();
        $company = Company::factory()->create();
        $category = Category::factory()->for($company)->create();
        $brand = Brand::factory()->for($company)->create();
        $unit = Unit::factory()->for($company)->create();
        Product::factory()->for($company)->create([
            'category_id' => $category->id, 'brand_id' => $brand->id, 'unit_id' => $unit->id,
        ]);
        Sanctum::actingAs($this->userWithRole(P::OWNER, $company));

        foreach (['categories' => [$category, 'category'], 'brands' => [$brand, 'brand'], 'units' => [$unit, 'unit']] as $path => [$model, $label]) {
            $this->deleteJson("/api/v1/{$path}/{$model->id}")
                ->assertStatus(409)
                ->assertJson([
                    'success' => false,
                    'message' => "This {$label} is used by products and cannot be deleted.",
                ]);
            $this->assertDatabaseHas($path, ['id' => $model->id]);
        }
    }

    public function test_soft_deleted_products_still_block_deletion(): void
    {
        $this->seedRoles();
        $company = Company::factory()->create();
        $category = Category::factory()->for($company)->create();
        Product::factory()->for($company)->create(['category_id' => $category->id])->delete();
        Sanctum::actingAs($this->userWithRole(P::OWNER, $company));

        $this->deleteJson("/api/v1/categories/{$category->id}")->assertStatus(409);
    }

    public function test_unused_lookup_can_be_deleted(): void
    {
        $this->seedRoles();
        $company = Company::factory()->create();
        $category = Category::factory()->for($company)->create();
        Sanctum::actingAs($this->userWithRole(P::OWNER, $company));

        $this->deleteJson("/api/v1/categories/{$category->id}")->assertOk();
    }
}
