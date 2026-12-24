<?php

namespace App\Actions\Exports;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\ExportStatus;
use App\Enums\ExportType;
use App\Jobs\GenerateExport;
use App\Models\Export;
use App\Models\Store;
use App\Models\User;
use App\Reports\ReportPeriod;
use Illuminate\Validation\ValidationException;

/** Queues a CSV export for one user (ADR-024); the API and the admin panel both go through here. */
class RequestExport
{
    /** @throws ValidationException */
    public function execute(Store $store, User $user, ExportType $type, ?ReportPeriod $period): Export
    {
        $max = (int) config('exports.max_pending_per_user');
        if (Export::query()->where('user_id', $user->id)->whereIn('status', [ExportStatus::Pending->value, ExportStatus::Processing->value])->count() >= $max) {
            throw ValidationException::withMessages(['type' => __('You already have :max exports in progress. Wait for one to finish.', ['max' => $max])]);
        }

        $export = new Export;
        $export->forceFill([
            'company_id' => $store->company_id,
            'store_id' => $store->id,
            'user_id' => $user->id,
            'type' => $type,
            'status' => ExportStatus::Pending,
            'from_date' => $period?->from->toDateString(),
            'to_date' => $period?->to->toDateString(),
            'file_name' => $this->fileName($type, $store, $period),
            'expires_at' => now()->addDays((int) config('exports.retention_days')),
        ])->save();

        Audit::record(
            AuditEvent::ExportRequested,
            "{$user->name} requested a {$type->label()} export for {$store->name}",
            $export,
            $user,
            $store->id,
            context: ['type' => $type->value, 'from' => $period?->from->toDateString(), 'to' => $period?->to->toDateString()],
        );

        GenerateExport::dispatch($export->id);

        return $export;
    }

    private function fileName(ExportType $type, Store $store, ?ReportPeriod $period): string
    {
        $code = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $store->code) ?: "store{$store->id}";
        $range = $period === null
            ? ReportPeriod::today()->toDateString()
            : ($period->from->equalTo($period->to) ? $period->from->toDateString() : $period->from->toDateString().'_'.$period->to->toDateString());

        return "{$type->value}-{$code}-{$range}.csv";
    }
}
