<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The signed-in user's own in-app notifications (TASK-025). There is no way to read or change someone
 * else's: every query starts from `$user->notifications()`, so another user's id is simply a 404.
 */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'unread' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $notifications = $this->user($request)->notifications()
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->latest()
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::paginated($notifications, NotificationResource::class);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return ApiResponse::success(['count' => $this->user($request)->unreadNotifications()->count()]);
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        $found = $this->user($request)->notifications()->whereKey($notification)->first();
        if ($found === null) {
            throw new NotFoundHttpException;
        }
        $found->markAsRead();

        return ApiResponse::success(new NotificationResource($found->refresh()), 'Notification read');
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $count = $this->user($request)->unreadNotifications()->update(['read_at' => now()]);

        return ApiResponse::success(['updated' => $count], 'All notifications read');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
