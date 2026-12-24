<?php

namespace App\Policies;

use App\Models\Export;
use App\Models\User;

/** Exports carry report data: reports.view, and only the requester's own (ADR-024). */
class ExportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('reports.view');
    }

    public function view(User $user, Export $export): bool
    {
        return $export->user_id === $user->id && $user->hasPermission('reports.view');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Export $export): bool
    {
        return false;
    }

    public function delete(User $user, Export $export): bool
    {
        return false;
    }
}
