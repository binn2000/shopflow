<?php

namespace App\Http\Resources;

use App\Models\Export;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Export */
class ExportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'status' => $this->status->value,
            'store' => ['id' => $this->store->id, 'name' => $this->store->name, 'code' => $this->store->code],
            'from' => $this->from_date?->toDateString(),
            'to' => $this->to_date?->toDateString(),
            'file_name' => $this->file_name,
            'rows' => $this->rows,
            'size' => $this->size,
            'error' => $this->error,
            'downloadable' => $this->isDownloadable(),
            'created_at' => $this->created_at->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
        ];
    }
}
