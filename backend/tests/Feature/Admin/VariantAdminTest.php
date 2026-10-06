<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\RelationManagers\VariantsRelationManager;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Authorization\PermissionCatalog as P;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

class VariantAdminTest extends AdminTestCase
{
    private function manager(Product $product): mixed
    {
        return Livewire::test(VariantsRelationManager::class, ['ownerRecord' => $product, 'pageClass' => EditProduct::class]);
    }

    public function test_edit_page_shows_default_variant_fields_and_updates_them(): void
    {
        $product = Product::factory()->for($this->company)->create(['sku' => 'A-1', 'price' => 1000]);
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->assertSchemaStateSet(['sku' => 'A-1', 'price' => 1000])
            ->fillForm(['price' => 1500])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(1500, $product->defaultVariant->fresh()->price);
    }

    public function test_add_variant_and_make_it_default(): void
    {
        $product = Product::factory()->for($this->company)->create(['sku' => 'A-1']);
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company));

        $this->manager($product)
            ->callAction(TestAction::make(CreateAction::class)->table(), [
                'name' => 'Big', 'sku' => 'A-BIG', 'price' => 5000, 'is_default' => true, 'is_active' => true,
            ])
            ->assertHasNoFormErrors();

        $this->assertSame(['A-BIG'], ProductVariant::where('product_id', $product->id)->where('is_default', true)->pluck('sku')->all());
        $this->assertSame(2, $product->variants()->count());
    }

    public function test_duplicate_sku_is_rejected(): void
    {
        $product = Product::factory()->for($this->company)->create(['sku' => 'A-1']);
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        $this->manager($product)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['name' => 'Dup', 'sku' => 'A-1', 'price' => 1])
            ->assertHasFormErrors(['sku']);
    }

    public function test_unsetting_the_default_is_refused_with_a_notification(): void
    {
        $product = Product::factory()->for($this->company)->create(['sku' => 'A-1']);
        $default = $product->defaultVariant;
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        $this->manager($product)
            ->callAction(TestAction::make(EditAction::class)->table($default), ['is_default' => false])
            ->assertNotified('A product needs a default variant. Mark another variant as default instead.');

        $this->assertTrue($default->fresh()->is_default);
    }

    public function test_product_table_sorts_and_searches_by_default_variant(): void
    {
        $cheap = Product::factory()->for($this->company)->create(['sku' => 'CHEAP', 'price' => 1000]);
        $pricey = Product::factory()->for($this->company)->create(['sku' => 'PRICEY', 'price' => 9000]);
        ProductVariant::factory()->for($cheap)->create(['sku' => 'CHEAP-XL', 'price' => 99000]);
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        Livewire::test(ListProducts::class)
            ->sortTable('defaultVariant.price', 'desc')
            ->assertCanSeeTableRecords([$pricey, $cheap], inOrder: true)
            ->searchTable('CHEAP-XL')
            ->assertCanSeeTableRecords([$cheap])
            ->assertCanNotSeeTableRecords([$pricey]);
    }

    public function test_admin_validates_barcode_check_digit_and_uniqueness(): void
    {
        $product = Product::factory()->for($this->company)->create(['sku' => 'A-1', 'barcode' => '8934588012112']);
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));

        $this->manager($product)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['name' => 'Bad', 'sku' => 'A-2', 'price' => 1, 'barcode' => '8934588012113'])
            ->assertHasFormErrors(['barcode']);
        $this->manager($product)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['name' => 'Dup', 'sku' => 'A-3', 'price' => 1, 'barcode' => '8934588012112'])
            ->assertHasFormErrors(['barcode']);
        $this->manager($product)
            ->callAction(TestAction::make(CreateAction::class)->table(), ['name' => 'Ok', 'sku' => 'A-4', 'price' => 1, 'barcode' => '8934588063053'])
            ->assertHasNoFormErrors();
        $this->assertDatabaseHas('product_variants', ['sku' => 'A-4', 'barcode' => '8934588063053']);
    }
}
