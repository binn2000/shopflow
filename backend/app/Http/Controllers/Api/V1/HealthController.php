<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class HealthController extends Controller
{
    /** Liveness: the process answers. */
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success(['status' => 'ok', 'version' => 'v1']);
    }

    /**
     * Readiness (load balancer / container health check): can this instance serve traffic?
     * Reports only up/down per dependency, never error text, hosts or credentials.
     */
    public function ready(): JsonResponse
    {
        $checks = ['database' => $this->up(fn () => DB::select('select 1')), 'redis' => $this->up(fn () => Redis::connection()->ping())];
        $ok = ! in_array(false, $checks, true);

        return $ok
            ? ApiResponse::success(['status' => 'ready', 'checks' => $checks])
            : ApiResponse::error('Service unavailable.', 503, ['checks' => $checks]);
    }

    private function up(callable $probe): bool
    {
        try {
            $probe();

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
