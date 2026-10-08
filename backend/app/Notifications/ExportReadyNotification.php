<?php

namespace App\Notifications;

/** A background export finished and can be downloaded. Emailed as well: the user may have left the app. */
class ExportReadyNotification extends ShopflowNotification
{
    protected bool $mailed = true;

    public function __construct(
        public readonly int $exportId,
        public readonly int $storeId,
        public readonly string $typeLabel,
        public readonly string $fileName,
        public readonly int $rows,
        public readonly int $retentionDays,
    ) {}

    public function kind(): string
    {
        return 'export_ready';
    }

    public function title(): string
    {
        return "{$this->typeLabel} export is ready";
    }

    public function body(): string
    {
        return "{$this->fileName} ({$this->rows} rows) is ready to download in the app. It is kept for {$this->retentionDays} days.";
    }

    public function payload(): array
    {
        return ['export_id' => $this->exportId, 'store_id' => $this->storeId];
    }
}
