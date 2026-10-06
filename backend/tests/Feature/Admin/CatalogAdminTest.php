<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Support\Authorization\PermissionCatalog as P;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

class CatalogAdminTest extends AdminTestCase
{
    public function test_product_list_is_scoped_to_the_tenant(): void
    {
        $mine = Product::factory()->for($this->company)->count(2)->create();
        $foreign = Product::factory()->create();
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        Livewire::test(ListProducts::class)
            ->assertCanSeeTableRecords($mine)
            ->assertCanNotSeeTableRecords([$foreign]);
    }

    public function test_create_product_belongs_to_tenant_with_integer_price(): void
    {
        $category = Category::factory()->for($this->company)->create();
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company));

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Coke', 'sku' => 'COKE-1', 'price' => 12000, 'category_id' => $category->id,
                'track_inventory' => true, 'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::where('name', 'Coke')->firstOrFail();
        $this->assertSame($this->company->id, $product->company_id);
        $this->assertSame($category->id, $product->category_id);
        $this->assertDatabaseHas('product_variants', [
            'product_id' => $product->id, 'sku' => 'COKE-1', 'price' => 12000, 'is_default' => true, 'company_id' => $this->company->id,
        ]);
    }

    public function test_create_product_validation_matches_api_rules(): void
    {
        Product::factory()->for($this->company)->create(['sku' => 'TAKEN']);
        Product::factory()->for($this->company)->create(['sku' => 'DELETED'])->delete();
        $foreignCategory = Category::factory()->for(Company::factory())->create();
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        $form = fn (array $data) => Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'X', 'sku' => 'NEW-1', 'price' => 1000, ...$data])
            ->call('create');

        $form(['sku' => 'TAKEN'])->assertHasFormErrors(['sku']);
        $form(['sku' => 'DELETED'])->assertHasFormErrors(['sku']); // soft-deleted SKU stays reserved
        $form(['sku' => 'bad sku'])->assertHasFormErrors(['sku']);
        $form(['price' => -1])->assertHasFormErrors(['price']);
        $form(['price' => 10.5])->assertHasFormErrors(['price']);
        $form(['category_id' => $foreignCategory->id])->assertHasFormErrors(['category_id']);
        $this->assertDatabaseMissing('product_variants', ['sku' => 'NEW-1']);
    }

    public function test_sku_of_another_company_is_allowed(): void
    {
        Product::factory()->create(['sku' => 'SHARED']);
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'X', 'sku' => 'SHARED', 'price' => 1000])
            ->call('create')
            ->assertHasNoFormErrors();
    }

    public function test_deleting_product_is_soft(): void
    {
        $product = Product::factory()->for($this->company)->create();
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->callAction(DeleteAction::class);

        $this->assertSoftDeleted($product);
    }

    public function test_category_in_use_cannot_be_deleted_from_admin(): void
    {
        $used = Category::factory()->for($this->company)->create();
        $unused = Category::factory()->for($this->company)->create();
        Product::factory()->for($this->company)->create(['category_id' => $used->id]);
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        Livewire::test(ListCategories::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($used))
            ->assertNotified('This category is used by products and cannot be deleted.');
        $this->assertDatabaseHas('categories', ['id' => $used->id]);

        Livewire::test(ListCategories::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($unused));
        $this->assertDatabaseMissing('categories', ['id' => $unused->id]);
    }
}
