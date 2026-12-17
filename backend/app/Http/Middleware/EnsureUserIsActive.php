<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A deactivated user is signed out even if an old token somehow survived (ADR-030). */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();
        if ($user !== null && ! $user->is_active) {
            $user->tokens()->delete();

            throw new AuthenticationException('Unauthenticated.');
        }

        return $next($request);
    }
}
