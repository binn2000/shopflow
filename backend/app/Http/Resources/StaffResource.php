<?php

namespace App\Http\Resources;

use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A user as the company's staff list shows them (ADR-030): account, active flag, roles and the stores they are
 * assigned to. (Owners reach every store regardless of the assignment; see accessAll.)
 *
 * @mixin User
 */
class StaffResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_active' => $this->is_active,
            'roles' => $this->roles->map(fn (Role $r) => ['name' => $r->name, 'label' => $r->label])->values(),
            'stores' => $this->stores->map(fn (Store $s) => ['id' => $s->id, 'name' => $s->name, 'code' => $s->code])->values(),
            'access_all' => $this->hasPermission('stores.access_all'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
