<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RegisterFcmTokenRequest;
use App\Http\Requests\Api\V1\UpdateNotificationPreferencesRequest;
use App\Http\Responses\ApiResponse;
use App\Models\DeviceToken;
use App\Models\NotificationPreference;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    public function registerFcmToken(RegisterFcmTokenRequest $request): JsonResponse
    {
        /** @var Model $user */
        $user = $request->user();
        $fcmToken = $request->string('token')->trim()->toString();
        $deviceId = $request->string('device_id')->trim()->toString();
        $app = $user instanceof User ? 'staff' : 'student';

        // A token never belongs to two people: clear it from any other owner/device first.
        DeviceToken::query()
            ->where('fcm_token', $fcmToken)
            ->where(function ($q) use ($user, $deviceId, $app) {
                $q->where('tokenable_type', '!=', $user->getMorphClass())
                    ->orWhere('tokenable_id', '!=', $user->getKey())
                    ->orWhere('device_id', '!=', $deviceId)
                    ->orWhere('app', '!=', $app);
            })
            ->update(['fcm_token' => null]);

        DeviceToken::updateOrCreate(
            [
                'tokenable_type' => $user->getMorphClass(),
                'tokenable_id' => $user->getKey(),
                'device_id' => $deviceId,
                'app' => $app,
            ],
            [
                'device_name' => $request->input('device_name'),
                'fcm_token' => $fcmToken,
                'platform' => $request->input('platform'),
                'app_version' => $request->input('app_version'),
                'notifications_enabled' => $request->boolean('notifications_enabled', true),
                'last_seen_at' => now(),
                'revoked_at' => null,
            ]
        );

        return ApiResponse::ok(['registered' => true]);
    }

    public function unregisterFcmToken(Request $request): JsonResponse
    {
        /** @var Model $user */
        $user = $request->user();
        $app = $user instanceof User ? 'staff' : 'student';

        $query = DeviceToken::query()
            ->where('tokenable_type', $user->getMorphClass())
            ->where('tokenable_id', $user->getKey())
            ->where('app', $app);

        if ($request->filled('device_id')) {
            $query->where('device_id', $request->string('device_id')->trim()->toString());
        }

        $query->update(['fcm_token' => null]);

        return ApiResponse::ok(['unregistered' => true]);
    }

    public function index(Request $request): JsonResponse
    {
        /** @var Model $user */
        $user = $request->user();
        $perPage = min(50, max(1, (int) $request->integer('per_page', 20)));

        $query = DatabaseNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey())
            ->orderByDesc('created_at');

        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        $paginator = $query->cursorPaginate($perPage);

        return ApiResponse::ok($paginator->items(), [
            'next_cursor' => $paginator->nextCursor()?->encode(),
            'per_page' => $perPage,
        ]);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        /** @var Model $user */
        $user = $request->user();

        $notification = DatabaseNotification::query()
            ->where('id', $id)
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey())
            ->first();

        if (! $notification) {
            return ApiResponse::fail('NOT_FOUND', 'Notification not found.', 404);
        }

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        return ApiResponse::ok(['read' => true]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        /** @var Model $user */
        $user = $request->user();

        DatabaseNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return ApiResponse::ok(['read_all' => true]);
    }

    public function markReadFromBody(Request $request): JsonResponse
    {
        $id = (string) ($request->input('id') ?? $request->input('notification_id') ?? '');
        if ($id === '') {
            return ApiResponse::fail('VALIDATION_ERROR', 'Notification id is required.', 422);
        }

        return $this->markRead($request, $id);
    }

    public function recent(Request $request): JsonResponse
    {
        return $this->index($request);
    }

    public function dashboard(Request $request): JsonResponse
    {
        /** @var Model $user */
        $user = $request->user();

        $unreadCount = DatabaseNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey())
            ->whereNull('read_at')
            ->count();

        $recent = DatabaseNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey())
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(static fn (DatabaseNotification $n): array => [
                'id' => $n->id,
                'type' => $n->type,
                'data' => $n->data,
                'read_at' => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at?->toIso8601String(),
            ]);

        return ApiResponse::ok([
            'unread_count' => $unreadCount,
            'recent' => $recent,
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        /** @var Model $user */
        $user = $request->user();

        $count = DatabaseNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey())
            ->whereNull('read_at')
            ->count();

        return ApiResponse::ok(['unread_count' => $count]);
    }

    public function preferences(Request $request): JsonResponse
    {
        /** @var Model $user */
        $user = $request->user();

        $prefs = NotificationPreference::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey())
            ->where('notification_type', 'push')
            ->get(['category', 'enabled']);

        return ApiResponse::ok($prefs);
    }

    public function updatePreferences(UpdateNotificationPreferencesRequest $request): JsonResponse
    {
        /** @var Model $user */
        $user = $request->user();
        $unmutable = config('push.unmutable_categories', []);

        foreach ($request->input('preferences', []) as $item) {
            $category = (string) $item['category'];
            $enabled = in_array($category, $unmutable, true) ? true : (bool) $item['enabled'];

            NotificationPreference::updateOrCreate(
                [
                    'notifiable_type' => $user->getMorphClass(),
                    'notifiable_id' => $user->getKey(),
                    'notification_type' => 'push',
                    'category' => $category,
                ],
                [
                    'user_id' => $user instanceof User ? $user->id : null,
                    'enabled' => $enabled,
                ]
            );
        }

        return $this->preferences($request);
    }
}
