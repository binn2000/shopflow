<?php

/*
 * Background CSV exports (TASK-028, ADR-024).
 */
return [
    // Private disk (never publicly served); files are streamed to the requester through a signed link.
    'disk' => env('EXPORT_DISK', 'local'),

    // Files and rows are deleted by `exports:prune` (daily) once they are this old.
    'retention_days' => 7,

    // An export that would exceed this many data rows fails with a "narrow the period" message.
    'max_rows' => (int) env('EXPORT_MAX_ROWS', 200_000),

    // Exports a user may have waiting or running at the same time.
    'max_pending_per_user' => 3,

    // How long the download link handed to the app stays valid.
    'link_minutes' => 10,
];
