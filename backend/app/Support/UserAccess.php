<?php

namespace App\Support;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Models\User;

/**
 * Roles and stores of a user live in pivot tables, which model events do not see. Admin screens snapshot them
 * before saving and call auditChange() afterwards so every change of who may do what is on the trail (ADR-025).
 */
final class UserAccess
{
    /** @return array{roles: list<string>, stores: list<string>} */
    public static function snapshot(User $user): array
    {
        return [
            'roles' => $user->roles()->pluck('name')->sort()->values()->all(),
            'stores' => $user->stores()->pluck('stores.name')->sort()->values()->all(),
        ];
    }

    /** @param array{roles: list<string>, stores: list<string>} $before */
    public static function auditChange(User $user, array $before): void
    {
        $user->unsetRelation('roles')->unsetRelation('stores');
        $after = self::snapshot($user);
        if ($after === $before) {
            return;
        }

        Audit::record(
            AuditEvent::UserAccessChanged,
            "Changed roles / stores of {$user->name}",
            $user,
            old: $before,
            new: $after,
        );
    }
}
