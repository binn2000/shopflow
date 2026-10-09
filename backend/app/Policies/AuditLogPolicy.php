<?php

namespace App\Policies;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Only users with audit.view (Owner; Super Admin through Gate::before) read the trail, only for their own company
 * and only for stores they may access (entries without a store are company-wide). Nobody creates, changes or
 * deletes entries through a policy: they are written by App\Audit\Audit alone.
 */
class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('audit.view');
    }

    public function view(User $user, AuditLog $log): Response
    {
        if ($log->company_id !== $user->company_id) {
            return Response::denyAsNotFound();
        }
        if (! $user->hasPermission('audit.view')) {
            return Response::deny();
        }

        return $log->store === null || $user->canAccessStore($log->store) ? Response::allow() : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, AuditLog $log): bool
    {
        return false;
    }

    public function delete(User $user, AuditLog $log): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
