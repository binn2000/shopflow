<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Support\Authorization\PermissionCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * roles/permissions are for UI decisions only; the backend re-checks every request.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'company_id' => $this->company_id,
            'roles' => $this->roleNames(),
            'permissions' => $this->isSuperAdmin()
                ? array_keys(PermissionCatalog::PERMISSIONS)
                : $this->permissionNames(),
            'stores' => StoreResource::collection($this->accessibleStores()->orderBy('name')->get()),
        ];
    }
}
