<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\Reports\SalesReportPage;
use App\Filament\Pages\Reports\StockReportPage;
use App\Filament\Resources\Suppliers\Pages\ListSuppliers;
use App\Models\Store;
use App\Models\Supplier;
use App\Support\Authorization\PermissionCatalog as P;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Livewire\Livewire;

/** The admin panel follows the signed-in user's language (ADR-034, TASK-041). */
class AdminLocaleTest extends AdminTestCase
{
    public function test_every_resource_and_page_label_has_a_vietnamese_translation(): void
    {
        $translations = json_decode((string) file_get_contents(lang_path('vi.json')), true);
        $panel = Filament::getPanel('admin');
        $labels = [];
        app()->setLocale('vi');
        foreach ($panel->getResources() as $resource) {
            $labels[] = $resource::getModelLabel();
            $labels[] = $resource::getPluralModelLabel();
            $labels[] = (string) $resource::getNavigationLabel();
        }
        foreach ($panel->getPages() as $page) {
            if ($page === Dashboard::class) {
                continue; // translated by Filament itself
            }
            $labels[] = (string) $page::getNavigationLabel();
        }

        $missing = array_values(array_filter(array_unique($labels), fn ($l) => ! in_array(lcfirst($l), array_map(lcfirst(...), $translations), true)));

        $this->assertSame([], $missing, 'Add these labels to lang/vi.json');
    }

    public function test_report_pages_speak_vietnamese(): void
    {
        $main = Store::factory()->for($this->company)->create(['name' => 'Main']);
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company, [$main]));
        app()->setLocale('vi');

        Livewire::test(SalesReportPage::class)
            ->assertSee('Doanh thu')
            ->assertSee('Không có doanh số trong kỳ này.')
            ->assertDontSee('No sales in this period.')
            ->set('from', '2026-10-09')->set('to', '2026-10-01')
            ->assertSee('Ngày kết thúc không được trước ngày bắt đầu.');
        Livewire::test(StockReportPage::class)->assertSee('Giá trị tồn kho theo giá vốn');
    }

    public function test_tables_and_titles_follow_the_language(): void
    {
        $main = Store::factory()->for($this->company)->create();
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company, [$main]));
        Supplier::factory()->for($this->company)->create(['name' => 'Acme']);

        app()->setLocale('vi');
        Livewire::test(ListSuppliers::class)->assertSee('Acme')->assertSee('Đang hoạt động')->assertSee('Điện thoại');

        app()->setLocale('en');
        Livewire::test(ListSuppliers::class)->assertSee('Acme')->assertSee('Active')->assertSee('Phone');
    }

    public function test_navigation_groups_and_items_are_translated(): void
    {
        $main = Store::factory()->for($this->company)->create();
        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company, [$main]));
        app()->setLocale('vi');

        $groups = collect(Filament::getNavigation());
        $labels = $groups->map(fn ($g) => (string) $g->getLabel())->filter()->all();
        $items = $groups->flatMap(fn ($g) => $g->getItems())->map(fn ($i) => (string) $i->getLabel())->all();

        $this->assertContains('Bán hàng', $labels);
        $this->assertContains('Nhập hàng', $labels);
        $this->assertContains('Nhà cung cấp', $items);
        $this->assertContains('Báo cáo bán hàng', $items);
    }

    public function test_signed_in_users_switch_language_from_the_panel(): void
    {
        $main = Store::factory()->for($this->company)->create();
        $owner = $this->userWithRole(P::OWNER, $this->company, [$main]);
        $owner->forceFill(['locale' => 'en'])->save();
        $this->actingAs($owner);
        $url = "/admin/{$this->company->getRouteKey()}";

        $this->get($url)->assertOk()->assertSee(route('language', 'vi'));
        $this->from($url)->get('/language/vi')->assertRedirect($url);
        $this->assertSame('vi', $owner->refresh()->locale);
        $this->get($url)->assertOk()->assertSee('Bán hàng');

        $this->get('/language/fr')->assertNotFound();
        $this->assertSame('vi', $owner->refresh()->locale);
    }

    public function test_the_sign_in_page_choice_is_kept_after_signing_in(): void
    {
        $owner = $this->userWithRole(P::OWNER, $this->company, []);
        $owner->forceFill(['locale' => 'en'])->save();

        $this->get('/admin/login')->assertOk()->assertSee(route('language', 'vi'));
        $this->from('/admin/login')->get('/language/vi')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertSee('lang="vi"', false)->assertSee('Đăng nhập');

        auth()->login($owner);

        $this->assertSame('vi', $owner->refresh()->locale);
    }
}
