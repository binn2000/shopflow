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
        return __(':type export is ready', ['type' => __($this->typeLabel)]);
    }

    public function body(): string
    {
        return __(':file (:rows rows) is ready to download in the app. It is kept for :days days.', [
            'file' => $this->fileName, 'rows' => $this->rows, 'days' => $this->retentionDays,
        ]);
    }

    public function payload(): array
    {
        return ['export_id' => $this->exportId, 'store_id' => $this->storeId];
    }
}
