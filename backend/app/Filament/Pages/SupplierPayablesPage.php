<?php

namespace App\Filament\Pages;

use App\Actions\Purchasing\RecordSupplierPayment;
use App\Enums\PaymentMethod;
use App\Models\Supplier;
use App\Models\User;
use App\Purchasing\Payables;
use App\Reports\ReportPeriod;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * What the company owes its suppliers (ADR-027): goods received − goods returned − payments. The figures
 * come from App\Purchasing\Payables (same as the API); paying goes through RecordSupplierPayment, which
 * refuses to pay more than is owed.
 */
class SupplierPayablesPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|\UnitEnum|null $navigationGroup = 'Purchasing';

    protected static ?string $navigationLabel = 'Supplier payables';

    protected static ?string $title = 'Supplier payables';

    protected static ?string $slug = 'supplier-payables';

    protected static ?int $navigationSort = 9;

    protected string $view = 'filament.pages.supplier-payables';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('payables.view') ?? false;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $rows = Payables::forCompany((int) Filament::getTenant()?->getKey());

        return [
            'rows' => $rows,
            'totalOwed' => array_sum(array_map(fn (array $r) => max(0, $r['balance']), $rows)),
            'canPay' => auth()->user()?->can('payables.pay') ?? false,
        ];
    }

    public function payAction(): Action
    {
        return Action::make('pay')
            ->label('Record payment')
            ->modalHeading(fn (array $arguments) => 'Pay '.($this->supplier($arguments)->name ?? 'supplier'))
            ->visible(fn () => auth()->user()?->can('payables.pay') ?? false)
            ->schema([
                TextInput::make('amount')->required()->integer()->minValue(1)->maxValue(Money::MAX)->suffix('₫'),
                Select::make('method')->options(['cash' => 'Cash', 'bank_transfer' => 'Bank transfer'])->default('bank_transfer')->required(),
                DatePicker::make('paid_at')->default(ReportPeriod::today()->toDateString())->maxDate(ReportPeriod::today()->toDateString())->required(),
                TextInput::make('reference')->maxLength(100),
                Textarea::make('note')->maxLength(500),
            ])
            ->action(function (array $data, array $arguments, Action $action) {
                $supplier = $this->supplier($arguments);
                if ($supplier === null) {
                    $action->halt();

                    return;
                }
                /** @var User $user */
                $user = auth()->user();
                try {
                    app(RecordSupplierPayment::class)->execute(
                        $supplier,
                        $user,
                        (int) $data['amount'],
                        PaymentMethod::from($data['method']),
                        (string) $data['paid_at'],
                        null,
                        $data['reference'] ?? null,
                        $data['note'] ?? null,
                    );
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();
                    $action->halt();

                    return;
                }
                Notification::make()->success()->title('Payment recorded')->send();
            });
    }

    /** @param  array<string, mixed>  $arguments */
    private function supplier(array $arguments): ?Supplier
    {
        return Supplier::withTrashed()
            ->where('company_id', Filament::getTenant()?->getKey())
            ->find((int) ($arguments['supplier'] ?? 0));
    }
}
