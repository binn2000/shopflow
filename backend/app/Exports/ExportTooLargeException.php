<?php

namespace App\Exports;

use RuntimeException;

/** The export would exceed exports.max_rows. Not retryable: the requester must narrow the period. */
class ExportTooLargeException extends RuntimeException
{
    public function __construct(public readonly int $maxRows)
    {
        parent::__construct('This export is too large. Choose a shorter period.');
    }
}
