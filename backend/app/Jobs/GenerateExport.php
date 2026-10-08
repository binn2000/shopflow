<?php

namespace App\Jobs;

use App\Enums\ExportStatus;
use App\Enums\ExportType;
use App\Exports\CsvWriter;
use App\Exports\ExportSource;
use App\Exports\ExportTooLargeException;
use App\Exports\Sources\OrdersSource;
use App\Exports\Sources\PurchaseOrdersSource;
use App\Exports\Sources\StockSource;
use App\Models\Export;
use App\Notifications\ExportReadyNotification;
use App\Reports\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Builds one CSV export in the background and tells the requester when it is ready (TASK-028, ADR-024).
 *
 * Job registry (docs/architecture.md): queue `exports`, tries 3, backoff 30 / 120 / 300 s, timeout 120 s
 * (below the queue's retry_after). Idempotent: the file path is derived from the export id and is
 * overwritten, and an export that is already ready is left alone, so a retry or a duplicate run neither
 * creates a second file nor a second notification. Unique per export while it runs.
 * Failure: a too-large export fails at once with a "choose a shorter period" message (retrying cannot
 * help); any other error is retried, then recorded as failed with a generic message — internals only go
 * to the log.
 */
class GenerateExport implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public int $uniqueFor = 600;

    public function __construct(public readonly int $exportId)
    {
        $this->onQueue('exports');
        $this->afterCommit();
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 300];
    }

    public function uniqueId(): string
    {
        return (string) $this->exportId;
    }

    public function handle(CsvWriter $writer): void
    {
        $export = Export::query()->with(['store', 'user'])->find($this->exportId);
        if ($export === null || $export->status === ExportStatus::Ready) {
            return;
        }

        $export->forceFill(['status' => ExportStatus::Processing, 'error' => null])->save();

        $disk = Storage::disk((string) config('exports.disk'));
        $path = "exports/{$export->company_id}/{$export->id}.csv";
        $period = $export->type->hasPeriod()
            ? ReportPeriod::between(
                CarbonImmutable::parse((string) $export->from_date?->toDateString(), ReportPeriod::timezone()),
                CarbonImmutable::parse((string) $export->to_date?->toDateString(), ReportPeriod::timezone()),
            )
            : null;
        $tmp = tempnam(sys_get_temp_dir(), 'shopflow-export-');
        if ($tmp === false) {
            throw new \RuntimeException('Cannot create a temporary file.');
        }

        try {
            $rows = $writer->write($this->source($export->type), $export->store, $period, $tmp, (int) config('exports.max_rows'));
            $stream = fopen($tmp, 'rb');
            $disk->put($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            $export->forceFill([
                'status' => ExportStatus::Ready,
                'file_path' => $path,
                'rows' => $rows,
                'size' => (int) filesize($tmp),
                'completed_at' => now(),
                'error' => null,
            ])->save();
        } catch (ExportTooLargeException $e) {
            $export->forceFill(['status' => ExportStatus::Failed, 'error' => $e->getMessage()])->save();

            return; // not rethrown: a retry would fail the same way
        } finally {
            @unlink($tmp);
        }

        $export->user->notify(new ExportReadyNotification(
            $export->id, $export->store_id, $export->type->label(), (string) $export->file_name,
            (int) $export->rows, (int) config('exports.retention_days'),
        ));
    }

    public function failed(?Throwable $exception): void
    {
        Export::query()->whereKey($this->exportId)->where('status', '!=', ExportStatus::Ready->value)->update([
            'status' => ExportStatus::Failed->value,
            'error' => 'The export could not be created. Try again.',
        ]);
        Log::warning('Export failed', ['export_id' => $this->exportId, 'error' => $exception?->getMessage()]);
    }

    private function source(ExportType $type): ExportSource
    {
        return match ($type) {
            ExportType::Orders => new OrdersSource,
            ExportType::PurchaseOrders => new PurchaseOrdersSource,
            ExportType::Stock => new StockSource,
        };
    }
}
