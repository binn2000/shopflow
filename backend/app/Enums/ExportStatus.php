<?php

namespace App\Enums;

/** pending (queued) → processing → ready | failed. */
enum ExportStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';

    public function isActive(): bool
    {
        return $this === self::Pending || $this === self::Processing;
    }
}
