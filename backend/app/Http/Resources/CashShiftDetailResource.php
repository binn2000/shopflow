<?php

namespace App\Http\Resources;

/** One shift with its live (open) or final (closed) breakdown of the drawer and its movements. */
class CashShiftDetailResource extends CashShiftResource
{
    protected function withSummary(): bool
    {
        return true;
    }
}
