<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\LoginUser;
use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function login(LoginRequest $request, LoginUser $action): JsonResponse
    {
        $result = $action->execute(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->string('device_name', 'mobile')->toString(),
        );

        return ApiResponse::success([
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'user' => new UserResource($result['user']),
        ], 'Logged in');
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success(['user' => new UserResource($request->user())]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        Audit::record(AuditEvent::AuthLogout, "{$user->name} signed out", $user, $user);
        $user->currentAccessToken()->delete();

        return ApiResponse::success(null, 'Logged out');
    }
}
