<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chooses the language of the response (ADR-034).
 *
 * API: the app sends `Accept-Language`; a supported choice is also remembered on the user so that queued
 * notifications and the admin panel speak the same language. Without a header the user's saved language is used.
 * Web (admin panel): the signed-in user's saved language, or the sign-in page's pick. Anything unsupported falls back to the default.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->is('api/*') ? $request->user('sanctum') : $request->user();
        $requested = $request->is('api/*') ? $this->fromHeader($request) : null;

        if ($requested !== null && $user !== null && $user->locale !== $requested) {
            // Quietly: switching language is not an audited change of the account.
            $user->forceFill(['locale' => $requested])->saveQuietly();
        }

        // Before sign-in the admin panel only has what was picked on its sign-in page.
        $picked = ! $request->is('api/*') && $request->hasSession() ? self::supported($request->session()->get('locale')) : null;

        app()->setLocale($requested ?? self::supported($user?->locale) ?? $picked ?? config('app.locale'));

        return $next($request);
    }

    /** The first supported language of the Accept-Language header (`vi-VN,vi;q=0.9,en;q=0.8` → `vi`). */
    private function fromHeader(Request $request): ?string
    {
        $header = (string) $request->header('Accept-Language', '');
        foreach (explode(',', $header) as $part) {
            $code = strtolower(substr(trim(explode(';', $part)[0]), 0, 2));
            if (($found = self::supported($code)) !== null) {
                return $found;
            }
        }

        return null;
    }

    public static function supported(?string $code): ?string
    {
        return $code !== null && in_array($code, config('app.supported_locales', ['en']), true) ? $code : null;
    }
}
