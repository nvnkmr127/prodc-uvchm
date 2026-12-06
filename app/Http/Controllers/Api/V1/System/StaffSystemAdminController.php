<?php

namespace App\Http\Controllers\Api\V1\System;

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\NotificationManagementController;
use App\Http\Controllers\Admin\NotificationSettingsController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SystemHealthController;
use App\Http\Controllers\Admin\WebhookController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Audit;
use App\Models\Setting;
use App\Models\SystemNotification;
use App\Models\Webhook;
use App\Models\WebhookCall;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

class StaffSystemAdminController extends Controller
{
    public function activityLog(Request $request): JsonResponse
    {
        $p = Activity::latest('id')->paginate(max(1, min(50, $request->integer('per_page', 25))));

        return ApiResponse::ok($p->items(), ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]);
    }

    public function activityLogCleanup(Request $request): mixed
    {
        return app(ActivityLogController::class)->destroy($request);
    }

    public function audits(): JsonResponse
    {
        return ApiResponse::ok(Audit::latest('id')->limit(50)->get());
    }

    public function storeAudit(Request $request): mixed
    {
        return app(AuditController::class)->store($request);
    }

    public function showAudit(Audit $audit): JsonResponse
    {
        return ApiResponse::ok($audit);
    }

    public function notificationsDashboard(): JsonResponse
    {
        return ApiResponse::ok([
            'total' => SystemNotification::count(),
        ]);
    }

    public function notificationsList(Request $request): JsonResponse
    {
        $p = SystemNotification::latest('id')->paginate(max(1, min(50, $request->integer('per_page', 25))));

        return ApiResponse::ok($p->items(), ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]);
    }

    public function showNotification(SystemNotification $notification): JsonResponse
    {
        return ApiResponse::ok($notification);
    }

    public function notificationSettings(): mixed
    {
        return app(NotificationSettingsController::class)->index();
    }

    public function updateNotificationSettings(Request $request): mixed
    {
        return app(NotificationSettingsController::class)->update($request);
    }

    public function updateNotificationUserPreferences(Request $request): mixed
    {
        return app(NotificationSettingsController::class)->updateUserPreferences($request);
    }

    public function resetNotificationPreferences(): mixed
    {
        return app(NotificationSettingsController::class)->resetPreferences();
    }

    public function sendTestNotification(Request $request): mixed
    {
        return app(NotificationManagementController::class)->testNotifications($request);
    }

    public function settings(): JsonResponse
    {
        return ApiResponse::ok(Setting::orderBy('key')->get(['id', 'key', 'value', 'group']));
    }

    public function updateSettings(Request $request): mixed
    {
        return app(SettingController::class)->update($request);
    }

    public function clearCache(): mixed
    {
        return app(SettingController::class)->clearCache();
    }

    public function createBackup(): mixed
    {
        return app(SettingController::class)->createBackup();
    }

    public function exportSettings(): mixed
    {
        return app(SettingController::class)->export();
    }

    public function settingsHealthCheck(Request $request): mixed
    {
        return app(SettingController::class)->healthCheck($request);
    }

    public function importSettings(Request $request): mixed
    {
        return app(SettingController::class)->import($request);
    }

    public function optimizeDatabase(): mixed
    {
        return app(SettingController::class)->optimizeDatabase();
    }

    public function resetDefaults(Request $request): mixed
    {
        return app(SettingController::class)->resetDefaults($request);
    }

    public function seedDefaults(): mixed
    {
        return app(SettingController::class)->seedDefaults();
    }

    public function systemInfo(Request $request): mixed
    {
        return app(SettingController::class)->systemInfo($request);
    }

    public function testEmail(Request $request): mixed
    {
        return app(SettingController::class)->testEmail($request);
    }

    public function toggleMaintenance(): mixed
    {
        return app(SettingController::class)->toggleMaintenance();
    }

    public function systemHealth(): mixed
    {
        return app(SystemHealthController::class)->performHealthCheck();
    }

    public function webhooks(): JsonResponse
    {
        return ApiResponse::ok(Webhook::orderBy('name')->get(['id', 'name', 'url', 'events', 'is_active', 'created_at']));
    }

    public function storeWebhook(Request $request): mixed
    {
        return app(WebhookController::class)->store($request);
    }

    public function showWebhook(Webhook $webhook): JsonResponse
    {
        return ApiResponse::ok($webhook->makeHidden(['secret']));
    }

    public function updateWebhook(Request $request, Webhook $webhook): mixed
    {
        return app(WebhookController::class)->update($request, $webhook);
    }

    public function destroyWebhook(Webhook $webhook): mixed
    {
        return app(WebhookController::class)->destroy($webhook);
    }

    public function webhookLogs(Request $request, Webhook $webhook): mixed
    {
        return app(WebhookController::class)->showLogs($request, $webhook);
    }

    public function testWebhook(Request $request, Webhook $webhook): mixed
    {
        return app(WebhookController::class)->test($request, $webhook);
    }

    public function toggleWebhook(Webhook $webhook): mixed
    {
        return app(WebhookController::class)->toggle($webhook);
    }

    public function replayWebhook(Request $request, WebhookCall $call): mixed
    {
        return app(WebhookController::class)->replay($request, $call);
    }

    public function sendDailySummaryWebhook(Request $request): mixed
    {
        return app(WebhookController::class)->sendDailySummary($request);
    }

    public function testDailySummaryWebhook(Request $request): mixed
    {
        return app(WebhookController::class)->testDailySummary($request);
    }
}
