<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Users\CreateStaffUser;
use App\Actions\Users\UpdateStaffUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\StoreStaffRequest;
use App\Http\Requests\Users\UpdateStaffRequest;
use App\Http\Resources\StaffResource;
use App\Models\Role;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Authorization\PermissionCatalog;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * The company's staff (ADR-030): list/show need users.view, everything else users.manage (UserPolicy).
 * Same rules as the admin panel: the Super Admin role is never grantable, only the company's stores can be
 * assigned, nobody locks themselves out, and a user with history is deactivated rather than deleted.
 */
class StaffController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);
        $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'role' => ['sometimes', 'string', 'max:40'],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $q = trim($request->string('q')->toString());
        $users = User::query()
            ->where('company_id', CompanyContext::id($request))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('email', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->when($request->has('role'), fn (Builder $b) => $b->whereHas('roles', fn (Builder $r) => $r->where('name', $request->string('role')->toString())))
            ->when($request->has('is_active'), fn (Builder $b) => $b->where('is_active', $request->boolean('is_active')))
            ->with(['roles', 'stores'])
            ->orderBy('name')->orderBy('id')
            ->paginate($request->integer('per_page', 30));

        return ApiResponse::paginated($users, StaffResource::class);
    }

    /** Roles that can be handed out (never Super Admin) for the user form. */
    public function roles(): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        return ApiResponse::success(
            Role::query()->where('name', '!=', PermissionCatalog::SUPER_ADMIN)->orderBy('id')->get(['name', 'label'])
        );
    }

    public function show(User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        return ApiResponse::success(new StaffResource($user->load(['roles', 'stores'])));
    }

    public function store(StoreStaffRequest $request, CreateStaffUser $create): JsonResponse
    {
        Gate::authorize('create', User::class);

        $user = $create->execute(CompanyContext::id($request), $request->validated());

        return ApiResponse::created(new StaffResource($user->load(['roles', 'stores'])), 'User created');
    }

    public function update(UpdateStaffRequest $request, User $user, UpdateStaffUser $update): JsonResponse
    {
        Gate::authorize('update', $user);
        /** @var User $actor */
        $actor = $request->user();

        $user = $update->execute($actor, $user, $request->validated());

        return ApiResponse::success(new StaffResource($user->load(['roles', 'stores'])), 'User updated');
    }

    public function destroy(User $user): JsonResponse
    {
        Gate::authorize('delete', $user);

        try {
            DB::transaction(function () use ($user) {
                $user->tokens()->delete();
                $user->roles()->detach();
                $user->stores()->detach();
                $user->delete();
            });
        } catch (QueryException) {
            // Sales, receipts or documents still point at this user: keep the account, switch it off.
            throw new ConflictHttpException('This user has history (sales, receipts or documents). Deactivate the account instead.');
        }

        return ApiResponse::success(null, 'User deleted');
    }
}
