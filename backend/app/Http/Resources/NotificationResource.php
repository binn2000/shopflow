<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/** @mixin DatabaseNotification */
class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{kind?: string, title?: string, body?: string, data?: array<string, mixed>} $data */
        $data = $this->data;

        return [
            'id' => $this->id,
            'kind' => $data['kind'] ?? 'unknown',
            'title' => $data['title'] ?? '',
            'body' => $data['body'] ?? '',
            'data' => (object) ($data['data'] ?? []),
            'read_at' => $this->read_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
