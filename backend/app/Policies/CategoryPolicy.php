<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Categories belong to the product catalog → governed by products.* permissions.
 * Another company's category is reported as 404 so its existence is not revealed.
 */
class CategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('products.view');
    }

    public function view(User $user, Category $category): Response
    {
        return $this->check($user, $category, 'products.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('products.create');
    }

    public function update(User $user, Category $category): Response
    {
        return $this->check($user, $category, 'products.update');
    }

    public function delete(User $user, Category $category): Response
    {
        return $this->check($user, $category, 'products.delete');
    }

    private function check(User $user, Category $category, string $permission): Response
    {
        if ($category->company_id !== $user->company_id) {
            return Response::denyAsNotFound();
        }

        return $user->hasPermission($permission) ? Response::allow() : Response::deny();
    }
}
