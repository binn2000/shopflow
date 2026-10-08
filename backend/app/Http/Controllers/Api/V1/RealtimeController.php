<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * GET /realtime/config — what the app needs to open its WebSocket (ADR-024). The host is not sent: the app
 * connects to the same host as the API. `enabled` is false when broadcasting is off (BROADCAST_CONNECTION
 * is not reverb), so the app simply skips realtime. The key is the public Reverb app key, never the secret.
 */
class RealtimeController extends Controller
{
    public function config(): JsonResponse
    {
        $options = (array) config('broadcasting.connections.reverb.options');
        $key = config('broadcasting.connections.reverb.key');
        $enabled = config('broadcasting.default') === 'reverb' && is_string($key) && $key !== '';

        return ApiResponse::success([
            'enabled' => $enabled,
            'key' => $enabled ? $key : null,
            'scheme' => $enabled ? (string) ($options['scheme'] ?? 'http') : null,
            'port' => $enabled ? (int) ($options['port'] ?? 8080) : null,
        ]);
    }
}
