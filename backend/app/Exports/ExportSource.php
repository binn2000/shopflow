<?php

namespace App\Exports;

use App\Models\Store;
use App\Reports\ReportPeriod;

/** One kind of export: its header row and its data rows, read in chunks so memory stays flat. */
interface ExportSource
{
    /** @return list<string> */
    public function headers(): array;

    /**
     * @return iterable<int, list<int|string|null>>
     */
    public function rows(Store $store, ?ReportPeriod $period): iterable;
}
