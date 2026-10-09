<?php

namespace App\Http\Resources;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuditLog */
class AuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event' => $this->event,
            'summary' => $this->summary,
            'actor' => $this->user_id !== null || $this->actor_label !== null
                ? ['id' => $this->user_id, 'label' => $this->actor_label]
                : null,
            'store' => $this->whenLoaded('store', fn () => $this->store === null ? null : ['id' => $this->store->id, 'name' => $this->store->name]),
            'subject' => $this->subject_type === null ? null : ['type' => $this->subject_type, 'id' => $this->subject_id],
            'old_values' => (object) ($this->old_values ?? []),
            'new_values' => (object) ($this->new_values ?? []),
            'context' => (object) ($this->context ?? []),
            'ip_address' => $this->ip_address,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
