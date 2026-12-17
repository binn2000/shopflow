<?php

namespace Tests\Feature\Admin;

use App\Actions\Cash\CloseCashShift;
use App\Actions\Cash\OpenCashShift;
use App\Filament\Resources\CashShifts\CashShiftResource;
use App\Filament\Resources\CashShifts\Pages\ListCashShifts;
use App\Filament\Resources\CashShifts\Pages\ViewCashShift;
use App\Models\Store;
use App\Support\Authorization\PermissionCatalog as P;
use Livewire\Livewire;

class CashShiftAdminTest extends AdminTestCase
{
    public function test_a_manager_reads_the_shifts_of_their_stores_only(): void
    {
        $main = Store::factory()->for($this->company)->create(['name' => 'Main']);
        $branch = Store::factory()->for($this->company)->create(['name' => 'Branch']);
        $cashier = $this->userWithRole(P::CASHIER, $this->company, [$main, $branch]);
        $mine = app(OpenCashShift::class)->execute($main, $cashier, 100000);
        app(CloseCashShift::class)->execute($mine, $cashier, 90000, 'Short by 10,000');
        $theirs = app(OpenCashShift::class)->execute($branch, $cashier, 50000);
        $this->loginToPanel($this->userWithRole(P::MANAGER, $this->company, [$main]));

        Livewire::test(ListCashShifts::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs]);
        Livewire::test(ViewCashShift::class, ['record' => $mine->getRouteKey()])
            ->assertSee($mine->code)
            ->assertSee('100.000 ₫') // float and expected
            ->assertSee('90.000 ₫') // counted
            ->assertSee('Short by 10,000');
    }

    public function test_cashiers_have_no_access_and_nothing_can_be_edited(): void
    {
        $this->loginToPanel($this->userWithRole(P::CASHIER, $this->company));
        $this->assertFalse(CashShiftResource::canViewAny());

        $this->loginToPanel($this->userWithRole(P::OWNER, $this->company));
        $this->assertTrue(CashShiftResource::canViewAny());
        $this->assertFalse(CashShiftResource::canCreate());
    }
}
