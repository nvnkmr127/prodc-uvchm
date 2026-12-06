<?php

use App\Http\Controllers\Admin\ComponentPaymentController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\BiometricWebhookController;
use App\Http\Controllers\Api\CollegeAdminDashboardController;
use App\Http\Controllers\Api\GlobalSearchController;
use App\Http\Controllers\Api\InboundWebhookController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\WebhookController;
use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->group(function () {
    Route::get('/admin/reports/my-payments/export', [ComponentPaymentController::class, 'exportMyPayments']);

    Route::middleware(['role:college-admin|super-admin'])->group(function () {
        Route::get('/api/dashboard/my-payment-data', [CollegeAdminDashboardController::class, 'getMyPaymentData']);
        Route::get('/api/dashboard/my-activities', [CollegeAdminDashboardController::class, 'getMyActivitiesApi']);
        Route::get('/api/dashboard/attendance-data', [CollegeAdminDashboardController::class, 'getAttendanceData']);

        Route::get('/dashboard/my-payment-data', [CollegeAdminDashboardController::class, 'getMyPaymentData']);
        Route::get('/dashboard/my-activities', [CollegeAdminDashboardController::class, 'getMyActivitiesApi']);
        Route::get('/dashboard/attendance-data', [CollegeAdminDashboardController::class, 'getAttendanceData']);
    });
});

// Health check endpoints
Route::get('/ping', function () {
    return response()->json([
        'status' => 'success',
        'message' => 'PONG',
        'timestamp' => now(),
        'server_time' => date('Y-m-d H:i:s'),
    ]);
});

// ETimeOffice Webhook Routes - No authentication required for webhook endpoints
Route::prefix('etimeoffice')->group(function () {
    // Primary ETimeOffice webhook endpoint
    Route::post('/webhook', [BiometricWebhookController::class, 'handleETimeOffice'])
        ->name('api.etimeoffice.webhook');

    // Alternative endpoint names for ETimeOffice compatibility
    Route::post('/attendance', [BiometricWebhookController::class, 'handleETimeOffice'])
        ->name('api.etimeoffice.attendance');

    Route::post('/punch-data', [BiometricWebhookController::class, 'handleETimeOffice'])
        ->name('api.etimeoffice.punch-data');
});

// Legacy biometric webhook - redirects to ETimeOffice (for backward compatibility)
Route::post('/biometric/webhook', [BiometricWebhookController::class, 'handleBiometric'])
    ->name('api.biometric.webhook.legacy');

// Deprecated endpoints - return 410 Gone
Route::post('/biometric/realtime', [BiometricWebhookController::class, 'handleRealtime'])
    ->name('api.biometric.realtime.deprecated');

/*
|--------------------------------------------------------------------------
| Public Webhook Routes (No Authentication Required)
|--------------------------------------------------------------------------
*/

Route::prefix('webhooks')->group(function () {
    Route::post('/external-leads', [WebhookController::class, 'handleExternalLeads'])->name('api.webhooks.external-leads');
});

// Dynamic Inbound Webhooks (V1)
Route::prefix('v1/webhooks')->group(function () {
    Route::post('/{slug}', [InboundWebhookController::class, 'handle'])->name('api.v1.webhooks.dynamic');
});

/*
|--------------------------------------------------------------------------
| Protected API Routes (Require Authentication)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
    // Global search endpoint
    Route::get('/search', [GlobalSearchController::class, 'search']);

    // Course-related endpoints
    Route::get('/courses/{course}/terms', function (Course $course) {
        return response()->json($course->terms);
    });

    // User profile endpoint
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    // Student search endpoints - more restrictive rate limiting for search
    Route::middleware('throttle:30,1')->group(function () {
        Route::get('/students/search', [StudentController::class, 'search']);
    });

    Route::get('/students/{student}', [StudentController::class, 'show']);

    // Attendance API endpoints - sensitive data with tighter rate limiting
    Route::prefix('attendance')->name('api.attendance.')->middleware('throttle:100,1')->group(function () {
        Route::get('/today', [AttendanceController::class, 'getTodayAttendance'])->name('today');
        Route::get('/student/{student}', [AttendanceController::class, 'getStudentAttendance'])->name('student');
        Route::get('/batch/{batch}', [AttendanceController::class, 'getBatchAttendance'])->name('batch');

        // Real-time endpoints need more restrictive limits
        Route::middleware('throttle:30,1')->group(function () {
            Route::get('/realtime', [AttendanceController::class, 'getRealTimeData'])->name('realtime');
            Route::get('/live-feed', [AttendanceController::class, 'getLiveFeed'])->name('live-feed');
        });

        Route::get('/stats/today', [AttendanceController::class, 'getTodayStats'])->name('stats.today');
        Route::get('/stats/weekly', [AttendanceController::class, 'getWeeklyStats'])->name('stats.weekly');
        Route::get('/stats/monthly', [AttendanceController::class, 'getMonthlyStats'])->name('stats.monthly');
    });
});

/*
|--------------------------------------------------------------------------
| Dashboard Builder API Routes
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| API Routes for Notifications
|--------------------------------------------------------------------------
*/

// API routes with token authentication
Route::middleware(['auth:sanctum'])->prefix('notifications')->name('api.notifications.')->group(function () {
    Route::get('/unread-count', [NotificationController::class, 'getUnreadCount'])->name('unread-count');
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::post('/{notification}/read', [NotificationController::class, 'markAsRead'])->name('mark-read');
    Route::post('/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('mark-all-read');
    Route::get('/preferences', [NotificationController::class, 'preferences'])->name('preferences');
    Route::post('/preferences', [NotificationController::class, 'updatePreferences'])->name('preferences.update');
});

// Fallback API routes with session authentication for web interface
Route::middleware(['auth', 'web'])->prefix('api/notifications')->name('api.notifications.web.')->group(function () {
    Route::get('/unread-count', [NotificationController::class, 'getUnreadCount'])->name('unread-count');
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::post('/{notification}/read', [NotificationController::class, 'markAsRead'])->name('mark-read');
    Route::post('/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('mark-all-read');
});

Route::middleware(['auth', 'web'])->prefix('notifications')->name('api.notifications.web2.')->group(function () {
    Route::get('/unread-count', [NotificationController::class, 'getUnreadCount'])->name('unread-count');
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::post('/{notification}/read', [NotificationController::class, 'markAsRead'])->name('mark-read');
    Route::post('/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('mark-all-read');
});
