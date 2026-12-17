<?php

namespace App\Http\Resources;

use App\Cash\ShiftSummary;
use App\Models\CashMovement;
use App\Models\CashShift;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CashShift */
class CashShiftResource extends JsonResource
{
    /** The list does not compute the breakdown of every shift; the detail resource does. */
    protected function withSummary(): bool
    {
        return false;
    }

    /**
     * `summary` is the live (open) or final (closed) breakdown of the drawer; it is computed for detail views.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = fn (?User $u) => $u ? ['id' => $u->id, 'name' => $u->name] : null;

        return [
            'id' => $this->id,
            'code' => $this->code,
            'store' => ['id' => $this->store_id, 'name' => $this->whenLoaded('store', fn () => $this->store->name)],
            'status' => $this->isOpen() ? 'open' : 'closed',
            'opened_by' => $user($this->opener),
            'opened_at' => $this->opened_at->toIso8601String(),
            'opening_float' => $this->opening_float,
            'open_note' => $this->open_note,
            'closed_by' => $this->closer ? $user($this->closer) : null,
            'closed_at' => $this->closed_at?->toIso8601String(),
            'counted_cash' => $this->counted_cash,
            'expected_cash' => $this->expected_cash,
            'difference' => $this->difference,
            'close_note' => $this->close_note,
            'summary' => $this->when($this->withSummary(), fn () => ShiftSummary::for($this->resource)),
            'movements' => $this->whenLoaded('movements', fn () => $this->movements->map(fn (CashMovement $m) => [
                'id' => $m->id,
                'type' => $m->type->value,
                'amount' => $m->amount,
                'reason' => $m->reason,
                'created_by' => $user($m->creator),
                'created_at' => $m->created_at->toIso8601String(),
            ])),
        ];
    }
}
