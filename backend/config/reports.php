<?php

/*
 * Reporting rules (ADR-022). Days are cut in this timezone (a store's "today"), not in UTC.
 * Asia/Ho_Chi_Minh has no DST, so day boundaries stay fixed all year.
 */
return [
    'timezone' => env('REPORT_TIMEZONE', 'Asia/Ho_Chi_Minh'),

    // Longest period a single report request may cover (inclusive days).
    'max_period_days' => 366,
];
