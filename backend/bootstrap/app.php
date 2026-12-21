<?php

use App\Http\Middleware\ApiSecurityHeaders;
use App\Http\Middleware\EnsureStoreAccess;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SetLocale;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Private-channel auth for the apps: POST /api/v1/broadcasting/auth with the Sanctum bearer token (ADR-024).
    ->withBroadcasting(__DIR__.'/../routes/channels.php', [
        'prefix' => 'api/v1',
        'middleware' => ['api', 'auth:sanctum'],
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // The API has no login page to redirect to: guests get the 401 envelope even without `Accept: application/json`.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/admin/login');
        // Behind nginx / a load balancer (TASK-034): TRUSTED_PROXIES = comma-separated IPs/CIDRs, or `*` only when the
        // app is reachable exclusively through the proxy. Needed so https URLs and signed export links validate.
        if (filled($proxies = env('TRUSTED_PROXIES'))) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
        $middleware->append(ApiSecurityHeaders::class);
        // Language of API responses and the admin panel (ADR-034).
        $middleware->appendToGroup('api', SetLocale::class);
        $middleware->appendToGroup('web', SetLocale::class);
        // Laravel hoists authentication ahead of group middleware; the 401 envelope must already know the language.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: SetLocale::class);
        $middleware->alias([
            'store.access' => EnsureStoreAccess::class,
            'active' => EnsureUserIsActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Standard envelope for all /api/* errors. Never leak SQL, traces or internals.
        $isApi = fn (Request $request) => $request->is('api/*');

        $exceptions->render(function (ValidationException $e, Request $request) use ($isApi) {
            return $isApi($request)
                ? ApiResponse::error('The given data was invalid.', 422, $e->errors())
                : null;
        });
        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApi) {
            return $isApi($request) ? ApiResponse::error('Unauthenticated.', 401) : null;
        });
        $exceptions->render(function (AuthorizationException $e, Request $request) use ($isApi) {
            return $isApi($request) ? ApiResponse::error('This action is unauthorized.', 403) : null;
        });
        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) use ($isApi) {
            return $isApi($request) ? ApiResponse::error('Resource not found.', 404) : null;
        });
        $exceptions->render(function (TooManyRequestsHttpException $e, Request $request) use ($isApi) {
            return $isApi($request)
                ? ApiResponse::error('Too many requests.', 429, [], $e->getHeaders())
                : null;
        });
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($isApi) {
            return $isApi($request)
                ? ApiResponse::error($e->getMessage() ?: 'Request failed.', $e->getStatusCode(), [], $e->getHeaders())
                : null;
        });
        $exceptions->render(function (Throwable $e, Request $request) use ($isApi) {
            return $isApi($request) ? ApiResponse::error('Server error.', 500) : null;
        });
    })->create();
