<?php

namespace App\Console\Commands;

use App\Models\Export;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Deletes export files and rows older than `exports.retention_days` (scheduled daily). */
#[Signature('exports:prune')]
#[Description('Delete expired export files and rows')]
class PruneExports extends Command
{
    public function handle(): int
    {
        $disk = Storage::disk((string) config('exports.disk'));
        $removed = 0;

        Export::query()->where('expires_at', '<', now())->each(function (Export $export) use ($disk, &$removed) {
            if ($export->file_path !== null) {
                $disk->delete($export->file_path);
            }
            $export->delete();
            $removed++;
        });

        $this->info("Pruned {$removed} expired export(s).");

        return self::SUCCESS;
    }
}
