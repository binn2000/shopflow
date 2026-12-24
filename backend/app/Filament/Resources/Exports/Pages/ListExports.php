<?php

namespace App\Filament\Resources\Exports\Pages;

use App\Actions\Exports\RequestExport;
use App\Enums\ExportType;
use App\Filament\Resources\Exports\ExportResource;
use App\Filament\Support\StoreScope;
use App\Models\Store;
use App\Models\User;
use App\Reports\ReportPeriod;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Validation\ValidationException;

class ListExports extends ListRecords
{
    protected static string $resource = ExportResource::class;

    protected function getHeaderActions(): array
    {
        $today = ReportPeriod::today()->toDateString();

        return [
            Action::make('newExport')
                ->label(__('New export'))
                ->schema([
                    Select::make('type')->label(__('Type'))->required()
                        ->options(collect(ExportType::cases())->mapWithKeys(fn (ExportType $t) => [$t->value => __($t->label())])),
                    Select::make('store_id')->label(__('Store'))->required()
                        ->options(fn () => StoreScope::apply(Store::query(), 'id')->orderBy('name')->pluck('name', 'id')),
                    DatePicker::make('from')->label(__('From'))->default($today)->required(),
                    DatePicker::make('to')->label(__('To'))->default($today)->required()->afterOrEqual('from'),
                ])
                ->action(function (array $data, Action $action) {
                    /** @var User $user */
                    $user = auth()->user();
                    // The store list is only a list: check the chosen one again.
                    $store = StoreScope::apply(Store::query(), 'id')->findOrFail($data['store_id']);
                    $type = ExportType::from($data['type']);

                    try {
                        app(RequestExport::class)->execute($store, $user, $type, $type->hasPeriod() ? $this->period($data) : null);
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title(__('Export queued'))->send();
                }),
        ];
    }

    /** @param  array<string, string>  $data */
    private function period(array $data): ReportPeriod
    {
        $tz = ReportPeriod::timezone();
        $from = CarbonImmutable::parse($data['from'], $tz)->startOfDay();
        $to = CarbonImmutable::parse($data['to'], $tz)->startOfDay();
        $max = (int) config('reports.max_period_days');
        if ((int) $from->diffInDays($to) + 1 > $max) {
            throw ValidationException::withMessages(['to' => __('A report can cover at most :max days.', ['max' => $max])]);
        }

        return ReportPeriod::between($from, $to);
    }
}
