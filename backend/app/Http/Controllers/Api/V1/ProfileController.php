<?php

namespace App\Http\Controllers\Api\V1;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * The signed-in user's own account (ADR-030): name, email and password. Roles and stores are not editable
 * here (an administrator does that); a new password signs every other device out.
 */
class ProfileController extends Controller
{
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->safe()->only(['name', 'email']);
        if (isset($data['email'])) {
            $data['email'] = mb_strtolower($data['email']);
        }
        $user->update($data);

        return ApiResponse::success(['user' => new UserResource($user->refresh())], 'Profile updated');
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['password' => $request->string('password')->toString()])->save();

        // Every other device must sign in again; this one keeps its token.
        $currentId = $user->currentAccessToken()->getKey();
        $user->tokens()->when($currentId, fn ($q, $id) => $q->where('id', '!=', $id))->delete();
        Audit::record(AuditEvent::UserPasswordChanged, "{$user->name} changed their password", $user, $user);

        return ApiResponse::success(null, 'Password changed');
    }
}
