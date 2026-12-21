<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Standard JSON envelope for every API response.
 *
 * success: {"success": true,  "message": "...", "data": ...}
 * error:   {"success": false, "message": "...", "errors": {...}}
 */
final class ApiResponse
{
    public static function success(mixed $data = null, string $message = 'Success', int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __($message),
            'data' => $data ?? (object) [],
        ], $status);
    }

    public static function created(mixed $data = null, string $message = 'Created'): JsonResponse
    {
        return self::success($data, $message, 201);
    }

    /**
     * Paginated list: data = {items: [...], meta: {current_page, per_page, total, last_page}}.
     *
     * @template TModel of Model
     *
     * @param  LengthAwarePaginator<int, TModel>  $paginator
     * @param  class-string<JsonResource>  $resource
     */
    public static function paginated(LengthAwarePaginator $paginator, string $resource, string $message = 'Success'): JsonResponse
    {
        return self::success([
            'items' => $resource::collection($paginator->getCollection()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ], $message);
    }

    /**
     * Static English messages are looked up in lang/<locale>.json (ADR-034); anything without an entry (already
     * translated validator messages, interpolated texts) passes through unchanged.
     *
     * @param  array<array-key, mixed>  $errors
     * @return array<array-key, mixed>
     */
    private static function translate(array $errors): array
    {
        return array_map(
            fn ($v) => is_array($v) ? self::translate($v) : (is_string($v) ? __($v) : $v),
            $errors,
        );
    }

    /**
     * @param  array<string, mixed>  $errors
     * @param  array<string, string>  $headers
     */
    public static function error(string $message, int $status, array $errors = [], array $headers = []): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => __($message),
            'errors' => (object) self::translate($errors),
        ], $status, $headers);
    }
}
