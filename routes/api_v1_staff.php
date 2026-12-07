<?php

use App\Http\Controllers\Api\V1\Academics\StaffAcademicStructureController;
use App\Http\Controllers\Api\V1\Academics\StaffLabAllocationController;
use App\Http\Controllers\Api\V1\Academics\StaffTimetableAdminController;
use App\Http\Controllers\Api\V1\Admissions\StaffAdmissionController;
use App\Http\Controllers\Api\V1\Admissions\StaffEnquiryController;
use App\Http\Controllers\Api\V1\Admissions\StaffFollowUpCalendarController;
use App\Http\Controllers\Api\V1\Admissions\StaffReferralReportController;
use App\Http\Controllers\Api\V1\Admissions\StaffVisitorController;
use App\Http\Controllers\Api\V1\Attendance\StaffAttendanceAdminController;
use App\Http\Controllers\Api\V1\Attendance\StaffAttendanceSettingsController;
use App\Http\Controllers\Api\V1\Documents\StaffDocumentsTemplatesController;
use App\Http\Controllers\Api\V1\Fees\StaffComponentPaymentController;
use App\Http\Controllers\Api\V1\Fees\StaffFeeStructureController;
use App\Http\Controllers\Api\V1\Fees\StaffPaymentReminderController;
use App\Http\Controllers\Api\V1\Finance\StaffFinanceAssetsController;
use App\Http\Controllers\Api\V1\Hr\StaffHrPayrollController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\Reports\StaffReportsAnalyticsController;
use App\Http\Controllers\Api\V1\StaffAcademicsController;
use App\Http\Controllers\Api\V1\StaffAnnouncementController;
use App\Http\Controllers\Api\V1\StaffApprovalsController;
use App\Http\Controllers\Api\V1\StaffAuthController;
use App\Http\Controllers\Api\V1\StaffCalendarProfileController;
use App\Http\Controllers\Api\V1\StaffCallController;
use App\Http\Controllers\Api\V1\StaffDailyUpdateController;
use App\Http\Controllers\Api\V1\StaffDashboardController;
use App\Http\Controllers\Api\V1\StaffDeviceController;
use App\Http\Controllers\Api\V1\StaffDocumentController;
use App\Http\Controllers\Api\V1\StaffGlobalSearchController;
use App\Http\Controllers\Api\V1\StaffLearningAdminController;
use App\Http\Controllers\Api\V1\StaffLeaveController;
use App\Http\Controllers\Api\V1\StaffLookupController;
use App\Http\Controllers\Api\V1\StaffMenteeController;
use App\Http\Controllers\Api\V1\StaffMentoringController;
use App\Http\Controllers\Api\V1\StaffOjtController;
use App\Http\Controllers\Api\V1\StaffPlacementController;
use App\Http\Controllers\Api\V1\StaffPlacementPortalController;
use App\Http\Controllers\Api\V1\StaffPracticeController;
use App\Http\Controllers\Api\V1\StaffQuestionBankController;
use App\Http\Controllers\Api\V1\Students\StaffMentorAllocationController;
use App\Http\Controllers\Api\V1\Students\StaffStudentController;
use App\Http\Controllers\Api\V1\Students\StaffStudentExtrasController;
use App\Http\Controllers\Api\V1\System\StaffAccessControlController;
use App\Http\Controllers\Api\V1\System\StaffSystemAdminController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Staff Mobile API Routes (/api/v1/staff/*)
|--------------------------------------------------------------------------
|
| Protected by auth:sanctum and abilities:staff (registered in bootstrap/app.php).
| Each endpoint must also enforce the Spatie permission of its web route.
|
*/

Route::post('/auth/logout', [StaffAuthController::class, 'logout'])->name('auth.logout');

Route::middleware('throttle:api-v1-read')->group(function () {
    Route::get('/me', [StaffAuthController::class, 'me'])->name('me');
    Route::get('/calendar', [StaffCalendarProfileController::class, 'calendar'])->name('calendar');
    Route::get('/lookups', [StaffLookupController::class, 'index'])->name('lookups');
    Route::get('/global-search', [StaffGlobalSearchController::class, 'search'])->name('global-search');
    Route::get('/search', [StaffGlobalSearchController::class, 'search'])->name('search');
    Route::get('/server-time', [StaffGlobalSearchController::class, 'serverTime'])->name('server-time');
    Route::get('/dashboard', [StaffDashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/stats', [StaffDashboardController::class, 'stats'])->name('dashboard.stats');
    Route::get('/dashboard/attendance-data', [StaffDashboardController::class, 'attendanceData'])->name('dashboard.attendance-data');
    Route::get('/dashboard/my-activities', [StaffDashboardController::class, 'myActivities'])->name('dashboard.my-activities');
    Route::get('/dashboard/my-payment-data', [StaffDashboardController::class, 'myPaymentData'])->name('dashboard.my-payment-data');
    Route::get('/college-admin/academic-metrics', [StaffDashboardController::class, 'academicMetrics'])->name('college-admin.academic-metrics');
    Route::get('/college-admin/enrollment-trends', [StaffDashboardController::class, 'enrollmentTrends'])->name('college-admin.enrollment-trends');

    Route::middleware('role:college-admin|super-admin')->group(function () {
        Route::get('/dashboard/college-admin', [StaffDashboardController::class, 'collegeAdmin'])->name('dashboard.college-admin');
        Route::get('/dashboard/payment-modes', [StaffDashboardController::class, 'paymentModes'])->name('dashboard.payment-modes');
    });

    Route::middleware('role:faculty|staff')->group(function () {
        Route::get('/faculty/dashboard', [StaffDashboardController::class, 'index'])->name('faculty.dashboard');
        Route::get('/faculty/my-leave', [StaffLeaveController::class, 'facultyIndex'])->name('faculty.my-leave.index');
    });

    Route::middleware('role:faculty|staff|super-admin|admin|college-admin')->group(function () {
        Route::get('/daily-updates', [StaffDailyUpdateController::class, 'index'])->name('daily-updates.index');
        Route::get('/practice/batch/{batch}/weak-topics', [StaffPracticeController::class, 'weakTopics'])->name('practice.weak-topics');
    });

    Route::get('/devices', [StaffDeviceController::class, 'myDevices'])->name('devices.index');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/dashboard', [NotificationController::class, 'dashboard'])->name('notifications.dashboard');
    Route::get('/notifications/recent', [NotificationController::class, 'recent'])->name('notifications.recent');
    Route::get('/notifications/preferences', [NotificationController::class, 'preferences'])->name('notifications.preferences.show');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::get('/notification-preferences', [NotificationController::class, 'preferences'])->name('notification-preferences.show');
    Route::get('/my-mentees', [StaffMenteeController::class, 'index'])->name('my-mentees.index');
    Route::get('/my-mentees/{student}', [StaffMenteeController::class, 'show'])->name('my-mentees.show');
    Route::get('/approvals', [StaffApprovalsController::class, 'index'])->name('approvals.index');
});

Route::post('/my-availability', [StaffMenteeController::class, 'toggleAvailability'])->name('my-availability');
Route::post('/my-mentees/{student}/notes', [StaffMenteeController::class, 'addNote'])->name('my-mentees.notes.store');
Route::post('/my-mentees/{student}/escalate', [StaffMenteeController::class, 'toggleEscalation'])->name('my-mentees.escalate');

Route::middleware('role:faculty|staff')->group(function () {
    Route::post('/faculty/my-leave', [StaffLeaveController::class, 'store'])->name('faculty.my-leave.store');
});

Route::middleware('role:faculty|staff|super-admin|admin|college-admin')->group(function () {
    Route::post('/daily-updates', [StaffDailyUpdateController::class, 'store'])->name('daily-updates.store');
    Route::post('/syllabus', [StaffAcademicsController::class, 'storeSyllabus'])->name('syllabus.store');
    Route::patch('/syllabus/{item}/complete', [StaffAcademicsController::class, 'toggleSyllabusComplete'])->name('syllabus.complete');
    Route::post('/marks', [StaffAcademicsController::class, 'storeMark'])->name('marks.store');
    Route::get('/mentoring/slots', [StaffMentoringController::class, 'index'])->name('mentoring.slots.index');
    Route::post('/mentoring/slots', [StaffMentoringController::class, 'store'])->name('mentoring.slots.store');
    Route::delete('/mentoring/slots/{slot}', [StaffMentoringController::class, 'destroy'])->name('mentoring.slots.destroy');
    Route::post('/mentoring/bookings/{booking}/status', [StaffMentoringController::class, 'updateBookingStatus'])->name('mentoring.bookings.status');
    Route::get('/ojt/logs', [StaffOjtController::class, 'index'])->name('ojt.logs.index');
    Route::post('/ojt/logs/{log}/approve', [StaffOjtController::class, 'approve'])->name('ojt.logs.approve');
    Route::get('/placements/opportunities', [StaffPlacementController::class, 'index'])->name('placements.opportunities.index');
    Route::post('/placements/opportunities', [StaffPlacementController::class, 'store'])->name('placements.opportunities.store');
    Route::post('/placements/applications/{application}/status', [StaffPlacementController::class, 'updateApplicationStatus'])->name('placements.applications.status');
});

Route::middleware('role:staff|faculty|super-admin|admin|college-admin')->group(function () {
    Route::get('/follow-up-calendar', [StaffFollowUpCalendarController::class, 'index'])->name('follow-up-calendar.index');
    Route::get('/student-portal-logs', [StaffStudentExtrasController::class, 'portalLogs'])->name('student-portal-logs.index');
    Route::get('/student-portal-logs/dashboard', [StaffStudentExtrasController::class, 'portalLogsDashboard'])->name('student-portal-logs.dashboard');
    Route::get('/student-portal-logs/export', [StaffStudentExtrasController::class, 'portalLogsExport'])->name('student-portal-logs.export');
    Route::get('/student-portal-logs/stats', [StaffStudentExtrasController::class, 'portalLogsStats'])->name('student-portal-logs.stats');
    Route::get('/student-portal-logs/{id}', [StaffStudentExtrasController::class, 'portalLogsShow'])->name('student-portal-logs.show');
    Route::get('/student-requests', [StaffStudentExtrasController::class, 'studentRequests'])->name('student-requests.index');
    Route::post('/student-requests/{id}/action', [StaffStudentExtrasController::class, 'studentRequestAction'])->name('student-requests.action');
    Route::get('/student-requests/{id}/preview', [StaffStudentExtrasController::class, 'studentRequestPreview'])->name('student-requests.preview');
    Route::get('/students/biometric-mapping-test', [StaffStudentController::class, 'biometricMapping'])->name('students.biometric-mapping-test');
    Route::get('/students/{student}/unpaid-fees', [StaffStudentController::class, 'unpaidFees'])->name('students.unpaid-fees');
    Route::get('/v1/students/search', [StaffStudentController::class, 'search'])->name('v1.students.search');
    Route::get('/v1/students/{student}', [StaffStudentController::class, 'show'])->name('v1.students.show');
    Route::get('/v1/students/{student}/dashboard', [StaffStudentController::class, 'dashboard'])->name('v1.students.dashboard');

    Route::prefix('calls')->name('calls.')->group(function () {
        Route::get('/numbers', [StaffCallController::class, 'numbers'])->name('numbers');
        Route::get('/caller-directory', [StaffCallController::class, 'callerDirectory'])->name('caller-directory');
        Route::post('/sync', [StaffCallController::class, 'sync'])->name('sync');
        Route::get('/', [StaffCallController::class, 'index'])->name('index');
        Route::get('/stats', [StaffCallController::class, 'stats'])->name('stats');
        Route::post('/recordings', [StaffCallController::class, 'uploadRecording'])->name('recordings.store');
        Route::get('/{call}/recording', [StaffCallController::class, 'recording'])->name('recording');
        Route::post('/{call}/note', [StaffCallController::class, 'addNote'])->name('note');
    });

    Route::get('/students/{student}/calls', [StaffCallController::class, 'studentCalls'])->name('students.calls');
    Route::get('/enquiries/{enquiry}/calls', [StaffCallController::class, 'enquiryCalls'])->name('enquiries.calls');

    Route::get('/fee-category-analysis', [StaffFeeStructureController::class, 'analysisIndex'])->name('fee-category-analysis.index');
    Route::get('/fee-category-analysis/critical-defaulters', [StaffFeeStructureController::class, 'criticalDefaulters'])->name('fee-category-analysis.critical-defaulters');
    Route::get('/fee-category-analysis/export/{type}', [StaffFeeStructureController::class, 'analysisExport'])->name('fee-category-analysis.export');
    Route::get('/fee-category-analysis/recovery-tracking', [StaffFeeStructureController::class, 'recoveryTracking'])->name('fee-category-analysis.recovery-tracking');
    Route::get('/fee-category-analysis/{feeCategory}', [StaffFeeStructureController::class, 'analysisShow'])->name('fee-category-analysis.show');
    Route::get('/fee-category-analysis/{feeCategory}/pending-students', [StaffFeeStructureController::class, 'pendingStudents'])->name('fee-category-analysis.pending-students');
    Route::get('/payment-defaulters', [StaffFeeStructureController::class, 'criticalDefaulters'])->name('payment-defaulters.index');

    Route::get('/payment-reminders', [StaffPaymentReminderController::class, 'index'])->name('payment-reminders.index');
    Route::post('/payment-reminders', [StaffPaymentReminderController::class, 'store'])->name('payment-reminders.store');
    Route::post('/payment-reminders/bulk/action', [StaffPaymentReminderController::class, 'bulkAction'])->name('payment-reminders.bulk.action');
    Route::post('/payment-reminders/bulk/cancel', [StaffPaymentReminderController::class, 'bulkCancel'])->name('payment-reminders.bulk.cancel');
    Route::post('/payment-reminders/bulk/reschedule', [StaffPaymentReminderController::class, 'bulkReschedule'])->name('payment-reminders.bulk.reschedule');
    Route::post('/payment-reminders/bulk/send', [StaffPaymentReminderController::class, 'bulkSend'])->name('payment-reminders.bulk.send');
    Route::get('/payment-reminders/dashboard', [StaffPaymentReminderController::class, 'dashboard'])->name('payment-reminders.dashboard');
    Route::get('/payment-reminders/export/reminders', [StaffPaymentReminderController::class, 'export'])->name('payment-reminders.export');
    Route::get('/payment-reminders/health-check', [StaffPaymentReminderController::class, 'healthCheck'])->name('payment-reminders.health-check');
    Route::post('/payment-reminders/process-pending', [StaffPaymentReminderController::class, 'processPending'])->name('payment-reminders.process-pending');
    Route::get('/payment-reminders/reports/analytics', [StaffPaymentReminderController::class, 'analytics'])->name('payment-reminders.analytics');
    Route::get('/payment-reminders/reports/summary', [StaffPaymentReminderController::class, 'summaryReport'])->name('payment-reminders.summary');
    Route::post('/payment-reminders/send-category-reminders/{feeCategory}', [StaffPaymentReminderController::class, 'sendCategoryReminders'])->name('payment-reminders.send-category');
    Route::post('/payment-reminders/send-student-reminder/{student}', [StaffPaymentReminderController::class, 'sendStudentReminder'])->name('payment-reminders.send-student');
    Route::get('/payment-reminders/settings', [StaffPaymentReminderController::class, 'settings'])->name('payment-reminders.settings');
    Route::put('/payment-reminders/settings', [StaffPaymentReminderController::class, 'updateSettings'])->name('payment-reminders.settings.update');
    Route::post('/payment-reminders/test', [StaffPaymentReminderController::class, 'sendTest'])->name('payment-reminders.test');
    Route::post('/payment-reminders/{paymentReminder}/cancel', [StaffPaymentReminderController::class, 'cancel'])->name('payment-reminders.cancel');
    Route::post('/payment-reminders/{paymentReminder}/queue', [StaffPaymentReminderController::class, 'queueReminder'])->name('payment-reminders.queue');
    Route::post('/payment-reminders/{paymentReminder}/reschedule', [StaffPaymentReminderController::class, 'reschedule'])->name('payment-reminders.reschedule');
    Route::post('/payment-reminders/{paymentReminder}/send', [StaffPaymentReminderController::class, 'send'])->name('payment-reminders.send');
    Route::get('/payment-reminders/{reminder}', [StaffPaymentReminderController::class, 'show'])->name('payment-reminders.show');
    Route::put('/payment-reminders/{reminder}', [StaffPaymentReminderController::class, 'update'])->name('payment-reminders.update');
    Route::delete('/payment-reminders/{reminder}', [StaffPaymentReminderController::class, 'destroy'])->name('payment-reminders.destroy');

    Route::get('/receipts/{receipt_number}', [StaffComponentPaymentController::class, 'showPublicReceipt'])->name('receipts.show');
    Route::get('/receipts/{receipt_number}/pdf', [StaffComponentPaymentController::class, 'downloadPublicReceipt'])->name('receipts.pdf');
    Route::get('/reports/my-payments/export', [StaffComponentPaymentController::class, 'exportMyPayments'])->name('reports.my-payments.export');

    Route::get('/placement-login', [StaffPlacementPortalController::class, 'showLoginForm'])->name('placement-login.form');
    Route::post('/placement-login', [StaffPlacementPortalController::class, 'login'])->name('placement-login');
    Route::post('/placement-logout', [StaffPlacementPortalController::class, 'logout'])->name('placement-logout');
    Route::get('/placement-portal', [StaffPlacementPortalController::class, 'index'])->name('placement-portal.index');
    Route::post('/placement-portal/bulk-update', [StaffPlacementPortalController::class, 'bulkUpdate'])->name('placement-portal.bulk-update');
    Route::get('/placement-portal/export', [StaffPlacementPortalController::class, 'export'])->name('placement-portal.export');
    Route::put('/placement-portal/update/{student}', [StaffPlacementPortalController::class, 'update'])->name('placement-portal.update');

    Route::get('/notifications/list', [StaffSystemAdminController::class, 'notificationsList'])->name('notifications.list');
    Route::get('/notifications/{notification}', [StaffSystemAdminController::class, 'showNotification'])->whereNumber('notification')->name('notifications.show');
});

Route::middleware('permission:manage inventory')->group(function () {
    Route::get('/audits', [StaffSystemAdminController::class, 'audits'])->name('audits.index');
    Route::post('/audits', [StaffSystemAdminController::class, 'storeAudit'])->name('audits.store');
    Route::get('/audits/{audit}', [StaffSystemAdminController::class, 'showAudit'])->name('audits.show');
});

Route::middleware('permission:manage settings')->group(function () {
    Route::get('/activity-log', [StaffSystemAdminController::class, 'activityLog'])->name('activity-log.index');
    Route::delete('/activity-log/cleanup', [StaffSystemAdminController::class, 'activityLogCleanup'])->name('activity-log.cleanup');

    Route::post('/notifications/notifications/settings/update', [StaffSystemAdminController::class, 'updateNotificationSettings'])->name('notifications.settings.legacy-update');
    Route::get('/notifications/settings', [StaffSystemAdminController::class, 'notificationSettings'])->name('notifications.settings');
    Route::post('/notifications/settings', [StaffSystemAdminController::class, 'updateNotificationSettings'])->name('notifications.settings.update');
    Route::post('/notifications/settings/preferences', [StaffSystemAdminController::class, 'updateNotificationUserPreferences'])->name('notifications.settings.preferences');
    Route::post('/notifications/settings/reset', [StaffSystemAdminController::class, 'resetNotificationPreferences'])->name('notifications.settings.reset');
    Route::post('/notifications/test', [StaffSystemAdminController::class, 'sendTestNotification'])->name('notifications.test');

    Route::get('/permissions/analytics', [StaffAccessControlController::class, 'permissionsAnalytics'])->name('permissions.analytics');
    Route::post('/permissions/sync', [StaffAccessControlController::class, 'syncPermissions'])->name('permissions.sync');

    Route::get('/settings', [StaffSystemAdminController::class, 'settings'])->name('settings.index');
    Route::post('/settings/clear-cache', [StaffSystemAdminController::class, 'clearCache'])->name('settings.clear-cache');
    Route::post('/settings/create-backup', [StaffSystemAdminController::class, 'createBackup'])->name('settings.create-backup');
    Route::get('/settings/export', [StaffSystemAdminController::class, 'exportSettings'])->name('settings.export');
    Route::match(['get', 'post'], '/settings/health-check', [StaffSystemAdminController::class, 'settingsHealthCheck'])->name('settings.health-check');
    Route::post('/settings/import', [StaffSystemAdminController::class, 'importSettings'])->name('settings.import');
    Route::post('/settings/optimize', [StaffSystemAdminController::class, 'optimizeDatabase'])->name('settings.optimize');
    Route::post('/settings/reset-defaults', [StaffSystemAdminController::class, 'resetDefaults'])->name('settings.reset-defaults');
    Route::post('/settings/seed-defaults', [StaffSystemAdminController::class, 'seedDefaults'])->name('settings.seed-defaults');
    Route::get('/settings/system-info', [StaffSystemAdminController::class, 'systemInfo'])->name('settings.system-info');
    Route::post('/settings/test-email', [StaffSystemAdminController::class, 'testEmail'])->name('settings.test-email');
    Route::post('/settings/toggle-maintenance', [StaffSystemAdminController::class, 'toggleMaintenance'])->name('settings.toggle-maintenance');
    Route::post('/settings/update', [StaffSystemAdminController::class, 'updateSettings'])->name('settings.update');
    Route::get('/system/health', [StaffSystemAdminController::class, 'systemHealth'])->name('system.health');

    Route::get('/webhooks', [StaffSystemAdminController::class, 'webhooks'])->name('webhooks.index');
    Route::post('/webhooks', [StaffSystemAdminController::class, 'storeWebhook'])->name('webhooks.store');
    Route::post('/webhooks/admin/webhooks/send-daily-summary', [StaffSystemAdminController::class, 'sendDailySummaryWebhook'])->name('webhooks.send-daily-summary');
    Route::post('/webhooks/admin/webhooks/test-daily-summary', [StaffSystemAdminController::class, 'testDailySummaryWebhook'])->name('webhooks.test-daily-summary');
    Route::post('/webhooks/logs/{call}/replay', [StaffSystemAdminController::class, 'replayWebhook'])->name('webhooks.replay');
    Route::get('/webhooks/{webhook}', [StaffSystemAdminController::class, 'showWebhook'])->name('webhooks.show');
    Route::match(['put', 'patch'], '/webhooks/{webhook}', [StaffSystemAdminController::class, 'updateWebhook'])->name('webhooks.update');
    Route::delete('/webhooks/{webhook}', [StaffSystemAdminController::class, 'destroyWebhook'])->name('webhooks.destroy');
    Route::get('/webhooks/{webhook}/logs', [StaffSystemAdminController::class, 'webhookLogs'])->name('webhooks.logs');
    Route::post('/webhooks/{webhook}/test', [StaffSystemAdminController::class, 'testWebhook'])->name('webhooks.test');
    Route::post('/webhooks/{webhook}/toggle', [StaffSystemAdminController::class, 'toggleWebhook'])->name('webhooks.toggle');
});

Route::middleware(['permission:manage settings', 'permission:manage permissions'])->group(function () {
    Route::get('/permission-management', [StaffAccessControlController::class, 'permissionManagement'])->name('permission-management.index');
    Route::get('/permissions', [StaffAccessControlController::class, 'permissions'])->name('permissions.index');
    Route::post('/permissions', [StaffAccessControlController::class, 'storePermission'])->name('permissions.store');
    Route::get('/permissions/{permission}', [StaffAccessControlController::class, 'showPermission'])->name('permissions.show');
    Route::match(['put', 'patch'], '/permissions/{permission}', [StaffAccessControlController::class, 'updatePermission'])->name('permissions.update');
    Route::delete('/permissions/{permission}', [StaffAccessControlController::class, 'destroyPermission'])->name('permissions.destroy');
});

Route::middleware(['permission:manage settings', 'permission:manage roles'])->group(function () {
    Route::get('/roles', [StaffAccessControlController::class, 'roles'])->name('roles.index');
    Route::post('/roles', [StaffAccessControlController::class, 'storeRole'])->name('roles.store');
    Route::get('/roles/{role}', [StaffAccessControlController::class, 'showRole'])->name('roles.show');
    Route::match(['put', 'patch'], '/roles/{role}', [StaffAccessControlController::class, 'updateRole'])->name('roles.update');
    Route::delete('/roles/{role}', [StaffAccessControlController::class, 'destroyRole'])->name('roles.destroy');
});

Route::middleware(['permission:manage settings', 'permission:manage users'])->group(function () {
    Route::get('/users', [StaffAccessControlController::class, 'users'])->name('users.index');
    Route::post('/users', [StaffAccessControlController::class, 'storeUser'])->name('users.store');
    Route::post('/users/bulk-actions', [StaffAccessControlController::class, 'bulkActionsUsers'])->name('users.bulk-actions');
    Route::post('/users/bulk-destroy', [StaffAccessControlController::class, 'bulkDestroyUsers'])->name('users.bulk-destroy');
    Route::get('/users/export', [StaffAccessControlController::class, 'exportUsers'])->name('users.export');
    Route::get('/users/{user}', [StaffAccessControlController::class, 'showUser'])->name('users.show');
    Route::match(['put', 'patch'], '/users/{user}', [StaffAccessControlController::class, 'updateUser'])->name('users.update');
    Route::delete('/users/{user}', [StaffAccessControlController::class, 'destroyUser'])->name('users.destroy');
    Route::patch('/users/{user}/status', [StaffAccessControlController::class, 'updateUserStatus'])->name('users.status');
});

Route::middleware('role:staff|faculty|super-admin|admin|college-admin')->group(function () {
    Route::post('/academic-year/switch', [StaffAcademicStructureController::class, 'switchAcademicYear'])->name('academic-year.switch');
    Route::get('/academic-years', [StaffAcademicStructureController::class, 'academicYears'])->name('academic-years.index');
    Route::post('/academic-years', [StaffAcademicStructureController::class, 'storeAcademicYear'])->name('academic-years.store');
    Route::post('/academic-years/{academicYear}/set-current', [StaffAcademicStructureController::class, 'setCurrentAcademicYear'])->name('academic-years.set-current');
    Route::get('/academic-years/{academic_year}', [StaffAcademicStructureController::class, 'showAcademicYear'])->name('academic-years.show');
    Route::match(['put', 'patch'], '/academic-years/{academic_year}', [StaffAcademicStructureController::class, 'updateAcademicYear'])->name('academic-years.update');
    Route::delete('/academic-years/{academic_year}', [StaffAcademicStructureController::class, 'destroyAcademicYear'])->name('academic-years.destroy');
    Route::get('/test-lab-generation', [StaffTimetableAdminController::class, 'testLabGeneration'])->name('test-lab-generation');

    Route::post('/attendance', [StaffAttendanceAdminController::class, 'store'])->name('attendance.store');
    Route::get('/attendance/batch/{batch}', [StaffAttendanceAdminController::class, 'batchAttendance'])->name('attendance.batch');
    Route::get('/attendance/dashboard', [StaffAttendanceSettingsController::class, 'dashboard'])->name('attendance.dashboard');
    Route::get('/attendance/dashboard/absent-students', [StaffAttendanceSettingsController::class, 'absentStudents'])->name('attendance.dashboard.absent');
    Route::post('/attendance/dashboard/bulk-mark-present', [StaffAttendanceSettingsController::class, 'bulkMarkPresent'])->name('attendance.dashboard.bulk-present');
    Route::post('/attendance/dashboard/mark-present', [StaffAttendanceSettingsController::class, 'markPresent'])->name('attendance.dashboard.mark-present');
    Route::get('/attendance/dashboard/recent-activity', [StaffAttendanceSettingsController::class, 'recentActivity'])->name('attendance.dashboard.activity');
    Route::get('/attendance/dashboard/stats', [StaffAttendanceSettingsController::class, 'stats'])->name('attendance.dashboard.stats');
    Route::get('/attendance/dashboard/today', [StaffAttendanceSettingsController::class, 'todayDashboard'])->name('attendance.dashboard.today');
    Route::get('/attendance/dashboard/weekly', [StaffAttendanceSettingsController::class, 'weeklyStats'])->name('attendance.dashboard.weekly');
    Route::post('/attendance/export/custom', [StaffAttendanceSettingsController::class, 'exportCustom'])->name('attendance.export.custom');
    Route::get('/attendance/export/sync-logs', [StaffAttendanceSettingsController::class, 'exportSyncLogs'])->name('attendance.export.sync-logs');
    Route::get('/attendance/export/today', [StaffAttendanceSettingsController::class, 'exportToday'])->name('attendance.export.today');
    Route::get('/attendance/live-feed', [StaffAttendanceAdminController::class, 'liveFeed'])->name('attendance.live-feed');
    Route::get('/attendance/realtime', [StaffAttendanceAdminController::class, 'realtime'])->name('attendance.realtime');
    Route::get('/attendance/settings', [StaffAttendanceSettingsController::class, 'index'])->name('attendance.settings');
    Route::get('/attendance/settings/etimeoffice', [StaffAttendanceSettingsController::class, 'eTimeOfficeGet'])->name('attendance.settings.etimeoffice');
    Route::post('/attendance/settings/etimeoffice', [StaffAttendanceSettingsController::class, 'eTimeOfficeUpdate'])->name('attendance.settings.etimeoffice.update');
    Route::post('/attendance/settings/etimeoffice/pull-data', [StaffAttendanceSettingsController::class, 'pullData'])->name('attendance.settings.etimeoffice.pull');
    Route::get('/attendance/settings/etimeoffice/setup-recommendations', [StaffAttendanceSettingsController::class, 'setupRecommendations'])->name('attendance.settings.etimeoffice.recommendations');
    Route::get('/attendance/settings/etimeoffice/stats', [StaffAttendanceSettingsController::class, 'biometricStats'])->name('attendance.settings.etimeoffice.stats');
    Route::post('/attendance/settings/etimeoffice/sync', [StaffAttendanceSettingsController::class, 'triggerSync'])->name('attendance.settings.etimeoffice.sync');
    Route::get('/attendance/settings/etimeoffice/sync-history', [StaffAttendanceSettingsController::class, 'syncHistory'])->name('attendance.settings.etimeoffice.sync-history');
    Route::get('/attendance/settings/etimeoffice/sync-status', [StaffAttendanceSettingsController::class, 'syncStatus'])->name('attendance.settings.etimeoffice.sync-status');
    Route::post('/attendance/settings/etimeoffice/test-auth-formats', [StaffAttendanceSettingsController::class, 'testAuthFormats'])->name('attendance.settings.etimeoffice.test-auth');
    Route::post('/attendance/settings/etimeoffice/test-connection', [StaffAttendanceSettingsController::class, 'testConnection'])->name('attendance.settings.etimeoffice.test-conn');
    Route::get('/attendance/settings/etimeoffice/test-data-format', [StaffAttendanceSettingsController::class, 'testDataFormat'])->name('attendance.settings.etimeoffice.test-data');
    Route::get('/attendance/settings/etimeoffice/validate-config', [StaffAttendanceSettingsController::class, 'validateConfig'])->name('attendance.settings.etimeoffice.validate');
    Route::post('/attendance/settings/update', [StaffAttendanceSettingsController::class, 'update'])->name('attendance.settings.update');
    Route::get('/attendance/stats/monthly', [StaffAttendanceAdminController::class, 'monthlyStats'])->name('attendance.stats.monthly');
    Route::get('/attendance/stats/today', [StaffAttendanceAdminController::class, 'todayStats'])->name('attendance.stats.today');
    Route::get('/attendance/stats/weekly', [StaffAttendanceAdminController::class, 'weeklyStats'])->name('attendance.stats.weekly');
    Route::get('/attendance/student/{student}', [StaffAttendanceAdminController::class, 'studentAttendance'])->name('attendance.student');
    Route::post('/attendance/test-rules', [StaffAttendanceSettingsController::class, 'testRules'])->name('attendance.test-rules');
    Route::get('/attendance/today', [StaffAttendanceAdminController::class, 'todayAttendance'])->name('attendance.today');
    Route::get('/faculty-attendance', [StaffAttendanceAdminController::class, 'facultyIndex'])->name('faculty-attendance.index');
    Route::get('/faculty-attendance/export/{format}', [StaffAttendanceAdminController::class, 'facultyExport'])->name('faculty-attendance.export');
    Route::post('/notifications/attendance/settings/test-auth-formats', [StaffAttendanceSettingsController::class, 'testAuthFormats'])->name('notifications.attendance.test-auth');
    Route::get('/test-direct-sync', [StaffAttendanceSettingsController::class, 'testDirectSync'])->name('test-direct-sync');
    Route::post('/webhooks/attendance', [StaffAttendanceAdminController::class, 'store'])->name('webhooks.attendance');
});

Route::middleware('permission:manage attendance')->group(function () {
    Route::get('/attendance/import', [StaffAttendanceAdminController::class, 'importShow'])->name('attendance.import');
    Route::post('/attendance/import', [StaffAttendanceAdminController::class, 'importStore'])->name('attendance.import.store');
    Route::get('/attendance/import/sample', [StaffAttendanceAdminController::class, 'importSample'])->name('attendance.import.sample');
    Route::post('/attendance/settings/test-sync', [StaffAttendanceSettingsController::class, 'testSync'])->name('attendance.settings.test-sync');
    Route::post('/attendance/settings/trigger-sync', [StaffAttendanceSettingsController::class, 'triggerSync'])->name('attendance.settings.trigger-sync');

    Route::get('/daily-attendance', [StaffAttendanceAdminController::class, 'dailyIndex'])->name('daily-attendance.index');
    Route::post('/daily-attendance', [StaffAttendanceAdminController::class, 'dailyStore'])->name('daily-attendance.store');
    Route::get('/daily-attendance/batches/{batch}/students', [StaffAttendanceAdminController::class, 'dailyBatchStudents'])->name('daily-attendance.batch-students');
    Route::get('/daily-attendance/show', [StaffAttendanceAdminController::class, 'dailyShow'])->name('daily-attendance.show');
    Route::post('/daily-attendance/student-bulk-store', [StaffAttendanceAdminController::class, 'dailyStudentBulkStore'])->name('daily-attendance.bulk-store');
    Route::get('/daily-attendance/student-month/{student}', [StaffAttendanceAdminController::class, 'dailyStudentMonth'])->name('daily-attendance.student-month');
    Route::put('/daily-attendance/{id}', [StaffAttendanceAdminController::class, 'dailyUpdate'])->name('daily-attendance.update');
    Route::delete('/daily-attendance/{id}', [StaffAttendanceAdminController::class, 'dailyDestroy'])->name('daily-attendance.destroy');
});

Route::middleware('permission:view attendance')->group(function () {
    Route::get('/attendance/single', [StaffAttendanceAdminController::class, 'singleIndex'])->name('attendance.single');
    Route::get('/attendance/single/calendar', [StaffAttendanceAdminController::class, 'singleCalendar'])->name('attendance.single.calendar');
    Route::post('/attendance/single/store', [StaffAttendanceAdminController::class, 'singleStore'])->name('attendance.single.store');
    Route::get('/attendance/single/students', [StaffAttendanceAdminController::class, 'singleStudents'])->name('attendance.single.students');
});

Route::get('/attendance/leaderboard', [StaffAttendanceSettingsController::class, 'leaderboard'])
    ->middleware('permission:view attendance|manage attendance')
    ->name('attendance.leaderboard');

Route::middleware('permission:manage reports')->group(function () {
    Route::get('/reports/attendance', [StaffAttendanceAdminController::class, 'reportIndex'])->name('reports.attendance');
    Route::get('/reports/attendance/export', [StaffAttendanceAdminController::class, 'reportExport'])->name('reports.attendance.export');
    Route::get('/reports/faculty-attendance', [StaffAttendanceAdminController::class, 'facultyReportIndex'])->name('reports.faculty-attendance');
    Route::get('/reports/faculty-attendance/export', [StaffAttendanceAdminController::class, 'facultyReportExport'])->name('reports.faculty-attendance.export');
    Route::get('/reports/assets', [StaffFinanceAssetsController::class, 'assetsReport'])->name('reports.assets');
    Route::get('/reports/financial', [StaffFinanceAssetsController::class, 'financialReport'])->name('reports.financial');
    Route::get('/reports/certificates', [StaffDocumentsTemplatesController::class, 'certificateReports'])->name('reports.certificates');
    Route::post('/reports/certificates/{student}/update-status', [StaffDocumentsTemplatesController::class, 'updateCertificateReportStatus'])->name('reports.certificates.update-status');
    Route::get('/reports/address', [StaffReportsAnalyticsController::class, 'addressReport'])->name('reports.address');
    Route::get('/reports/address/export', [StaffReportsAnalyticsController::class, 'addressExport'])->name('reports.address.export');
    Route::get('/reports/admissions', [StaffReportsAnalyticsController::class, 'admissionsReport'])->name('reports.admissions');
    Route::get('/reports/age', [StaffReportsAnalyticsController::class, 'ageReport'])->name('reports.age');
    Route::get('/reports/students', [StaffReportsAnalyticsController::class, 'studentsReport'])->name('reports.students');
    Route::get('/reports/students/export', [StaffReportsAnalyticsController::class, 'studentsExport'])->name('reports.students.export');
});

Route::middleware('role_or_permission:super-admin|view reports|view analytics|manage reports')->group(function () {
    Route::get('/analytics/student', [StaffReportsAnalyticsController::class, 'studentAnalytics'])->name('analytics.student');
    Route::get('/analytics/student/engagement', [StaffReportsAnalyticsController::class, 'studentEngagement'])->name('analytics.student.engagement');
    Route::get('/analytics/student/lifecycle', [StaffReportsAnalyticsController::class, 'studentLifecycle'])->name('analytics.student.lifecycle');
});

Route::middleware('permission:manage documents')->group(function () {
    Route::get('/certificate-generator', [StaffDocumentsTemplatesController::class, 'certificateGeneratorForm'])->name('certificate-generator.index');
    Route::get('/certificate-generator/bulk', [StaffDocumentsTemplatesController::class, 'certificateGeneratorBulkForm'])->name('certificate-generator.bulk');
    Route::post('/certificate-generator/bulk', [StaffDocumentsTemplatesController::class, 'bulkGenerateCertificates'])->name('certificate-generator.bulk.store');
    Route::post('/certificate-generator/generate', [StaffDocumentsTemplatesController::class, 'generateCertificate'])->name('certificate-generator.generate');

    Route::get('/certificate-templates', [StaffDocumentsTemplatesController::class, 'certificateTemplates'])->name('certificate-templates.index');
    Route::post('/certificate-templates', [StaffDocumentsTemplatesController::class, 'storeCertificateTemplate'])->name('certificate-templates.store');
    Route::get('/certificate-templates/{certificate_template}', [StaffDocumentsTemplatesController::class, 'showCertificateTemplate'])->name('certificate-templates.show');
    Route::match(['put', 'patch'], '/certificate-templates/{certificate_template}', [StaffDocumentsTemplatesController::class, 'updateCertificateTemplate'])->name('certificate-templates.update');
    Route::delete('/certificate-templates/{certificate_template}', [StaffDocumentsTemplatesController::class, 'destroyCertificateTemplate'])->name('certificate-templates.destroy');

    Route::get('/id-card-generator', [StaffDocumentsTemplatesController::class, 'idCardGenerator'])->name('id-card-generator.index');

    Route::get('/id-card-templates', [StaffDocumentsTemplatesController::class, 'idCardTemplates'])->name('id-card-templates.index');
    Route::post('/id-card-templates', [StaffDocumentsTemplatesController::class, 'storeIdCardTemplate'])->name('id-card-templates.store');
    Route::get('/id-card-templates/{id_card_template}', [StaffDocumentsTemplatesController::class, 'showIdCardTemplate'])->name('id-card-templates.show');
    Route::match(['put', 'patch'], '/id-card-templates/{id_card_template}', [StaffDocumentsTemplatesController::class, 'updateIdCardTemplate'])->name('id-card-templates.update');
    Route::delete('/id-card-templates/{id_card_template}', [StaffDocumentsTemplatesController::class, 'destroyIdCardTemplate'])->name('id-card-templates.destroy');
});

Route::middleware('permission:manage courses')->group(function () {
    Route::get('/batches', [StaffAcademicStructureController::class, 'batches'])->name('batches.index');
    Route::post('/batches', [StaffAcademicStructureController::class, 'storeBatch'])->name('batches.store');
    Route::get('/batches/{batch}', [StaffAcademicStructureController::class, 'showBatch'])->name('batches.show');
    Route::match(['put', 'patch'], '/batches/{batch}', [StaffAcademicStructureController::class, 'updateBatch'])->name('batches.update');
    Route::delete('/batches/{batch}', [StaffAcademicStructureController::class, 'destroyBatch'])->name('batches.destroy');
    Route::post('/batches/{batch}/graduate', [StaffAcademicStructureController::class, 'graduateBatch'])->name('batches.graduate');
    Route::get('/batches/{batch}/manage-students', [StaffAcademicStructureController::class, 'manageBatchStudents'])->name('batches.manage-students');
    Route::get('/batches/{batch}/practical-groups', [StaffAcademicStructureController::class, 'batchPracticalGroups'])->name('batches.practical-groups');
    Route::post('/batches/{batch}/sync-students', [StaffAcademicStructureController::class, 'syncBatchStudents'])->name('batches.sync-students');
    Route::post('/batches/{batch}/toggle-internship', [StaffAcademicStructureController::class, 'toggleBatchInternship'])->name('batches.toggle-internship');

    Route::delete('/course-terms/{term}', [StaffAcademicStructureController::class, 'destroyCourseTerm'])->name('course-terms.destroy');
    Route::get('/courses', [StaffAcademicStructureController::class, 'courses'])->name('courses.index');
    Route::post('/courses', [StaffAcademicStructureController::class, 'storeCourse'])->name('courses.store');
    Route::get('/courses/{course}', [StaffAcademicStructureController::class, 'showCourse'])->name('courses.show');
    Route::match(['put', 'patch'], '/courses/{course}', [StaffAcademicStructureController::class, 'updateCourse'])->name('courses.update');
    Route::delete('/courses/{course}', [StaffAcademicStructureController::class, 'destroyCourse'])->name('courses.destroy');
    Route::get('/courses/{course}/lab-prerequisites', [StaffAcademicStructureController::class, 'labPrerequisites'])->name('courses.lab-prerequisites');
    Route::get('/courses/{course}/structure', [StaffAcademicStructureController::class, 'courseStructure'])->name('courses.structure');
    Route::post('/courses/{course}/structure', [StaffAcademicStructureController::class, 'storeCourseTerm'])->name('courses.structure.store');
    Route::put('/courses/{course}/subjects', [StaffAcademicStructureController::class, 'updateCourseSubjects'])->name('courses.subjects.update');
    Route::get('/courses/{course}/terms', [StaffAcademicStructureController::class, 'courseTerms'])->name('courses.terms');

    Route::get('/subjects', [StaffAcademicStructureController::class, 'subjects'])->name('subjects.index');
    Route::post('/subjects', [StaffAcademicStructureController::class, 'storeSubject'])->name('subjects.store');
    Route::get('/subjects/{subject}', [StaffAcademicStructureController::class, 'showSubject'])->name('subjects.show');
    Route::match(['put', 'patch'], '/subjects/{subject}', [StaffAcademicStructureController::class, 'updateSubject'])->name('subjects.update');
    Route::delete('/subjects/{subject}', [StaffAcademicStructureController::class, 'destroySubject'])->name('subjects.destroy');
    Route::post('/subjects/{subject}/assign-faculty', [StaffAcademicStructureController::class, 'assignSubjectFaculty'])->name('subjects.assign-faculty');
    Route::get('/subjects/{subject}/faculty-data', [StaffAcademicStructureController::class, 'subjectFacultyData'])->name('subjects.faculty-data');
    Route::post('/subjects/{subject}/remove-faculty', [StaffAcademicStructureController::class, 'removeSubjectFaculty'])->name('subjects.remove-faculty');
});

Route::middleware('permission:manage timetable')->group(function () {
    Route::get('/classrooms', [StaffTimetableAdminController::class, 'classrooms'])->name('classrooms.index');
    Route::post('/classrooms', [StaffTimetableAdminController::class, 'storeClassroom'])->name('classrooms.store');
    Route::get('/classrooms/{classroom}', [StaffTimetableAdminController::class, 'showClassroom'])->name('classrooms.show');
    Route::match(['put', 'patch'], '/classrooms/{classroom}', [StaffTimetableAdminController::class, 'updateClassroom'])->name('classrooms.update');
    Route::delete('/classrooms/{classroom}', [StaffTimetableAdminController::class, 'destroyClassroom'])->name('classrooms.destroy');

    Route::get('/events', [StaffTimetableAdminController::class, 'events'])->name('events.index');
    Route::post('/events', [StaffTimetableAdminController::class, 'storeEvent'])->name('events.store');
    Route::get('/events/{event}', [StaffTimetableAdminController::class, 'showEvent'])->name('events.show');
    Route::match(['put', 'patch'], '/events/{event}', [StaffTimetableAdminController::class, 'updateEvent'])->name('events.update');
    Route::delete('/events/{event}', [StaffTimetableAdminController::class, 'destroyEvent'])->name('events.destroy');

    Route::get('/holidays', [StaffTimetableAdminController::class, 'holidays'])->name('holidays.index');
    Route::post('/holidays', [StaffTimetableAdminController::class, 'storeHoliday'])->name('holidays.store');
    Route::get('/holidays/{holiday}', [StaffTimetableAdminController::class, 'showHoliday'])->name('holidays.show');
    Route::match(['put', 'patch'], '/holidays/{holiday}', [StaffTimetableAdminController::class, 'updateHoliday'])->name('holidays.update');
    Route::delete('/holidays/{holiday}', [StaffTimetableAdminController::class, 'destroyHoliday'])->name('holidays.destroy');

    Route::get('/time-slots', [StaffTimetableAdminController::class, 'timeSlots'])->name('time-slots.index');
    Route::post('/time-slots', [StaffTimetableAdminController::class, 'storeTimeSlot'])->name('time-slots.store');
    Route::get('/time-slots/api/dropdown', [StaffTimetableAdminController::class, 'timeSlotDropdown'])->name('time-slots.dropdown');
    Route::post('/time-slots/bulk-action', [StaffTimetableAdminController::class, 'timeSlotBulkAction'])->name('time-slots.bulk-action');
    Route::get('/time-slots/export/csv', [StaffTimetableAdminController::class, 'timeSlotExport'])->name('time-slots.export');
    Route::post('/time-slots/generate/bulk', [StaffTimetableAdminController::class, 'generateTimeSlots'])->name('time-slots.generate.bulk');
    Route::get('/time-slots/generate/form', [StaffTimetableAdminController::class, 'generateTimeSlotsForm'])->name('time-slots.generate.form');
    Route::get('/time-slots/{time_slot}', [StaffTimetableAdminController::class, 'showTimeSlot'])->name('time-slots.show');
    Route::match(['put', 'patch'], '/time-slots/{time_slot}', [StaffTimetableAdminController::class, 'updateTimeSlot'])->name('time-slots.update');
    Route::delete('/time-slots/{time_slot}', [StaffTimetableAdminController::class, 'destroyTimeSlot'])->name('time-slots.destroy');

    Route::post('/timetable', [StaffTimetableAdminController::class, 'storeTimetable'])->name('timetable.store');
    Route::post('/timetable/bulk-delete', [StaffTimetableAdminController::class, 'bulkDeleteTimetable'])->name('timetable.bulk-delete');
    Route::post('/timetable/bulk-move', [StaffTimetableAdminController::class, 'bulkMoveTimetable'])->name('timetable.bulk-move');
    Route::delete('/timetable/class/{id}', [StaffTimetableAdminController::class, 'deleteTimetableClass'])->name('timetable.delete-class');
    Route::get('/timetable/conflicts', [StaffTimetableAdminController::class, 'timetableConflicts'])->name('timetable.conflicts');
    Route::get('/timetable/events', [StaffTimetableAdminController::class, 'timetableEvents'])->name('timetable.events');
    Route::get('/timetable/export/{format}', [StaffTimetableAdminController::class, 'exportTimetable'])->name('timetable.export');
    Route::post('/timetable/generate', [StaffTimetableAdminController::class, 'generateTimetable'])->name('timetable.generate');
    Route::post('/timetable/generate-lab', [StaffTimetableAdminController::class, 'generateLabTimetable'])->name('timetable.generate-lab');
    Route::get('/timetable/hub', [StaffTimetableAdminController::class, 'timetableHub'])->name('timetable.hub');
    Route::get('/timetable/hub/pdf', [StaffTimetableAdminController::class, 'exportTimetableHubPdf'])->name('timetable.hub.pdf');
    Route::post('/timetable/manual-update', [StaffTimetableAdminController::class, 'manualUpdateTimetable'])->name('timetable.manual-update');
    Route::post('/timetable/move', [StaffTimetableAdminController::class, 'moveTimetable'])->name('timetable.move');
    Route::get('/timetable/pdf', [StaffTimetableAdminController::class, 'timetablePdf'])->name('timetable.pdf');
    Route::post('/timetable/quick-schedule', [StaffTimetableAdminController::class, 'quickScheduleTimetable'])->name('timetable.quick-schedule');
    Route::get('/timetable/reports/conflicts', [StaffTimetableAdminController::class, 'conflictReport'])->name('timetable.reports.conflicts');
    Route::get('/timetable/reports/utilization', [StaffTimetableAdminController::class, 'utilizationReport'])->name('timetable.reports.utilization');
    Route::get('/timetable/today', [StaffTimetableAdminController::class, 'timetableToday'])->name('timetable.today');
    Route::get('/timetable/{timetable}', [StaffTimetableAdminController::class, 'showTimetable'])->name('timetable.show');
    Route::match(['put', 'patch'], '/timetable/{timetable}', [StaffTimetableAdminController::class, 'updateTimetable'])->name('timetable.update');
    Route::delete('/timetable/{timetable}', [StaffTimetableAdminController::class, 'destroyTimetable'])->name('timetable.destroy');
});

Route::middleware('permission:manage lab allocation')->group(function () {
    Route::get('/lab-allocation', [StaffLabAllocationController::class, 'index'])->name('lab-allocation.index');
    Route::post('/lab-allocation/automate', [StaffLabAllocationController::class, 'automate'])->name('lab-allocation.automate');
    Route::get('/lab-allocation/excel/{batch}', [StaffLabAllocationController::class, 'generateExcel'])->name('lab-allocation.excel');
    Route::post('/lab-allocation/group/{group}/add', [StaffLabAllocationController::class, 'addStudentToGroup'])->name('lab-allocation.group.add');
    Route::get('/lab-allocation/group/{group}/manage', [StaffLabAllocationController::class, 'manageGroup'])->name('lab-allocation.group.manage');
    Route::delete('/lab-allocation/group/{group}/remove/{student}', [StaffLabAllocationController::class, 'removeStudentFromGroup'])->name('lab-allocation.group.remove');
    Route::get('/lab-allocation/pdf/all', [StaffLabAllocationController::class, 'generateAllBatchesPDF'])->name('lab-allocation.pdf.all');
    Route::get('/lab-allocation/pdf/students/all', [StaffLabAllocationController::class, 'generateAllBatchesStudentsPDF'])->name('lab-allocation.pdf.students.all');
    Route::get('/lab-allocation/pdf/students/{batch}', [StaffLabAllocationController::class, 'generateStudentsPDF'])->name('lab-allocation.pdf.students');
    Route::get('/lab-allocation/pdf/{batch}', [StaffLabAllocationController::class, 'generatePDF'])->name('lab-allocation.pdf');
});

Route::put('/faculty/{user}/subjects', [StaffAcademicStructureController::class, 'updateFacultySubjects'])
    ->middleware('permission:manage hr')
    ->name('faculty.subjects.update');

Route::get('/v1/admin/batches', [StaffAcademicStructureController::class, 'adminBatches'])
    ->middleware('permission:manage students')
    ->name('v1.admin.batches');

Route::middleware('permission:manage financials')->group(function () {
    Route::get('/fees/monthly-totals', [StaffComponentPaymentController::class, 'monthlyTotals'])->name('fees.monthly-totals');

    Route::get('/component-payments', [StaffComponentPaymentController::class, 'index'])->name('component-payments.index');
    Route::post('/component-payments', [StaffComponentPaymentController::class, 'store'])->name('component-payments.store');
    Route::post('/component-payments/bulk-action', [StaffComponentPaymentController::class, 'bulkAction'])->name('component-payments.bulk-action');
    Route::get('/component-payments/bulk/create', [StaffComponentPaymentController::class, 'bulkCreate'])->name('component-payments.bulk.create');
    Route::post('/component-payments/bulk/store', [StaffComponentPaymentController::class, 'bulkStore'])->name('component-payments.bulk.store');
    Route::get('/component-payments/component-data', [StaffComponentPaymentController::class, 'componentData'])->name('component-payments.component-data');
    Route::get('/component-payments/export', [StaffComponentPaymentController::class, 'export'])->name('component-payments.export');
    Route::post('/component-payments/store-quick', [StaffComponentPaymentController::class, 'storeQuick'])->name('component-payments.store-quick');
    Route::get('/component-payments/{component_payment}', [StaffComponentPaymentController::class, 'show'])->name('component-payments.show');
    Route::match(['put', 'patch'], '/component-payments/{component_payment}', [StaffComponentPaymentController::class, 'update'])->name('component-payments.update');
    Route::delete('/component-payments/{component_payment}', [StaffComponentPaymentController::class, 'destroy'])->name('component-payments.destroy');
    Route::get('/component-payments/{student}/form', [StaffComponentPaymentController::class, 'form'])->name('component-payments.form');
    Route::post('/component-payments/{student}/record', [StaffComponentPaymentController::class, 'record'])->name('component-payments.record');

    Route::get('/fee-categories', [StaffFeeStructureController::class, 'categories'])->name('fee-categories.index');
    Route::post('/fee-categories', [StaffFeeStructureController::class, 'storeCategory'])->name('fee-categories.store');
    Route::get('/fee-categories/{fee_category}', [StaffFeeStructureController::class, 'showCategory'])->name('fee-categories.show');
    Route::match(['put', 'patch'], '/fee-categories/{fee_category}', [StaffFeeStructureController::class, 'updateCategory'])->name('fee-categories.update');
    Route::delete('/fee-categories/{fee_category}', [StaffFeeStructureController::class, 'destroyCategory'])->name('fee-categories.destroy');

    Route::get('/fee-structures', [StaffFeeStructureController::class, 'structures'])->name('fee-structures.index');
    Route::post('/fee-structures', [StaffFeeStructureController::class, 'storeStructure'])->name('fee-structures.store');
    Route::get('/fee-structures/{fee_structure}', [StaffFeeStructureController::class, 'showStructure'])->name('fee-structures.show');
    Route::match(['put', 'patch'], '/fee-structures/{fee_structure}', [StaffFeeStructureController::class, 'updateStructure'])->name('fee-structures.update');
    Route::delete('/fee-structures/{fee_structure}', [StaffFeeStructureController::class, 'destroyStructure'])->name('fee-structures.destroy');

    Route::get('/payments/component-dashboard/{student}', [StaffComponentPaymentController::class, 'studentDashboard'])->name('payments.component-dashboard');
    Route::get('/payments/{payment}/receipt', [StaffComponentPaymentController::class, 'showReceiptById'])->name('payments.receipt');
    Route::post('/payments/{payment}/webhook', [StaffComponentPaymentController::class, 'resendWebhook'])->name('payments.webhook');
    Route::get('/payments/{student}/{payment}/receipt', [StaffComponentPaymentController::class, 'showReceipt'])->name('payments.student.receipt');
    Route::get('/payments/{student}/{payment}/receipt/pdf', [StaffComponentPaymentController::class, 'downloadReceipt'])->name('payments.student.receipt.pdf');
    Route::get('/payments/{student}/{payment}/receipt/preview', [StaffComponentPaymentController::class, 'showPdfReceipt'])->name('payments.student.receipt.preview');

    Route::get('/student-fees', [StaffFeeStructureController::class, 'studentFees'])->name('student-fees.index');
    Route::post('/student-fees', [StaffFeeStructureController::class, 'storeStudentFee'])->name('student-fees.store');
    Route::post('/student-fees/generate-for-batch', [StaffFeeStructureController::class, 'generateForBatch'])->name('student-fees.generate-for-batch');
    Route::get('/student-fees/{student_fee}', [StaffFeeStructureController::class, 'showStudentFee'])->name('student-fees.show');
    Route::match(['put', 'patch'], '/student-fees/{student_fee}', [StaffFeeStructureController::class, 'updateStudentFee'])->name('student-fees.update');
    Route::delete('/student-fees/{student_fee}', [StaffFeeStructureController::class, 'destroyStudentFee'])->name('student-fees.destroy');

    Route::post('/students/{student}/apply-auto-gender-concession', [StaffComponentPaymentController::class, 'applyGenderConcession'])->name('students.apply-gender-concession');
    Route::post('/students/{student}/apply-concession', [StaffComponentPaymentController::class, 'applyConcession'])->name('students.apply-concession');

    Route::get('/expense-categories', [StaffFinanceAssetsController::class, 'expenseCategories'])->name('expense-categories.index');
    Route::post('/expense-categories', [StaffFinanceAssetsController::class, 'storeExpenseCategory'])->name('expense-categories.store');
    Route::get('/expense-categories/{expense_category}', [StaffFinanceAssetsController::class, 'showExpenseCategory'])->name('expense-categories.show');
    Route::match(['put', 'patch'], '/expense-categories/{expense_category}', [StaffFinanceAssetsController::class, 'updateExpenseCategory'])->name('expense-categories.update');
    Route::delete('/expense-categories/{expense_category}', [StaffFinanceAssetsController::class, 'destroyExpenseCategory'])->name('expense-categories.destroy');

    Route::get('/expenses', [StaffFinanceAssetsController::class, 'expenses'])->name('expenses.index');
    Route::post('/expenses', [StaffFinanceAssetsController::class, 'storeExpense'])->name('expenses.store');
    Route::get('/expenses/{expense}', [StaffFinanceAssetsController::class, 'showExpense'])->name('expenses.show');
    Route::match(['put', 'patch'], '/expenses/{expense}', [StaffFinanceAssetsController::class, 'updateExpense'])->name('expenses.update');
    Route::delete('/expenses/{expense}', [StaffFinanceAssetsController::class, 'destroyExpense'])->name('expenses.destroy');
});

Route::middleware('permission:manage inventory')->group(function () {
    Route::get('/asset-categories', [StaffFinanceAssetsController::class, 'assetCategories'])->name('asset-categories.index');
    Route::post('/asset-categories', [StaffFinanceAssetsController::class, 'storeAssetCategory'])->name('asset-categories.store');
    Route::get('/asset-categories/{asset_category}', [StaffFinanceAssetsController::class, 'showAssetCategory'])->name('asset-categories.show');
    Route::match(['put', 'patch'], '/asset-categories/{asset_category}', [StaffFinanceAssetsController::class, 'updateAssetCategory'])->name('asset-categories.update');
    Route::delete('/asset-categories/{asset_category}', [StaffFinanceAssetsController::class, 'destroyAssetCategory'])->name('asset-categories.destroy');

    Route::get('/assets', [StaffFinanceAssetsController::class, 'assets'])->name('assets.index');
    Route::post('/assets', [StaffFinanceAssetsController::class, 'storeAsset'])->name('assets.store');
    Route::post('/assets/bulk-destroy', [StaffFinanceAssetsController::class, 'bulkDestroyAssets'])->name('assets.bulk-destroy');
    Route::post('/assets/import', [StaffFinanceAssetsController::class, 'importAssets'])->name('assets.import');
    Route::get('/assets/import/sample', [StaffFinanceAssetsController::class, 'downloadAssetSample'])->name('assets.import.sample');
    Route::get('/assets/{asset}', [StaffFinanceAssetsController::class, 'showAsset'])->name('assets.show');
    Route::match(['put', 'patch'], '/assets/{asset}', [StaffFinanceAssetsController::class, 'updateAsset'])->name('assets.update');
    Route::delete('/assets/{asset}', [StaffFinanceAssetsController::class, 'destroyAsset'])->name('assets.destroy');
});

Route::get('/payments/{payment}/history', [StaffComponentPaymentController::class, 'history'])
    ->middleware('permission:view payment history')
    ->name('payments.history');
Route::post('/payments/{payment}/revert', [StaffComponentPaymentController::class, 'revert'])
    ->middleware('permission:revert payments')
    ->name('payments.revert');
Route::put('/payments/{payment}/update', [StaffComponentPaymentController::class, 'updatePayment'])
    ->middleware('permission:edit payments')
    ->name('payments.update');

Route::middleware('role:super-admin|admin|college-admin')->group(function () {
    Route::delete('/calls/{call}', [StaffCallController::class, 'destroy'])->name('calls.destroy');
    Route::post('/learners', [StaffLearningAdminController::class, 'storeLearner'])->name('learners.store');
    Route::post('/learning/courses', [StaffLearningAdminController::class, 'storeCourse'])->name('learning.courses.store');
    Route::post('/learning/courses/{course}/modules', [StaffLearningAdminController::class, 'storeModule'])->name('learning.modules.store');
    Route::post('/learning/modules/{module}/lessons', [StaffLearningAdminController::class, 'storeLesson'])->name('learning.lessons.store');
    Route::post('/learning/unlock', [StaffLearningAdminController::class, 'unlockCourse'])->name('learning.unlock');
    Route::post('/learning/lessons/{lesson}/transcript', [StaffQuestionBankController::class, 'storeTranscript'])->name('learning.lessons.transcript');
    Route::post('/learning/lessons/{lesson}/questions', [StaffQuestionBankController::class, 'store'])->name('learning.lessons.questions.store');
    Route::get('/learning/questions', [StaffQuestionBankController::class, 'index'])->name('learning.questions.index');
    Route::put('/learning/questions/{question}', [StaffQuestionBankController::class, 'update'])->name('learning.questions.update');
    Route::post('/learning/questions/{question}/approve', [StaffQuestionBankController::class, 'approve'])->name('learning.questions.approve');
    Route::post('/learning/questions/{question}/reject', [StaffQuestionBankController::class, 'reject'])->name('learning.questions.reject');
});

Route::middleware('permission:manage admissions')->group(function () {
    Route::get('/admissions', [StaffAdmissionController::class, 'index'])->name('admissions.index');
    Route::post('/admissions/finalize', [StaffAdmissionController::class, 'finalizeAndApprove'])->name('admissions.finalize');
    Route::get('/admissions/{admission}', [StaffAdmissionController::class, 'show'])->name('admissions.show');
    Route::post('/admissions/{admission}/approve', [StaffAdmissionController::class, 'approve'])->name('admissions.approve');
    Route::post('/admissions/{admission}/follow-ups', [StaffAdmissionController::class, 'addFollowUp'])->name('admissions.follow-ups.store');
    Route::post('/admissions/{admission}/reject', [StaffAdmissionController::class, 'reject'])->name('admissions.reject');

    Route::get('/enquiries', [StaffEnquiryController::class, 'index'])->name('enquiries.index');
    Route::post('/enquiries', [StaffEnquiryController::class, 'store'])->name('enquiries.store');
    Route::get('/enquiries/ajax-search', [StaffEnquiryController::class, 'ajaxSearch'])->name('enquiries.ajax-search');
    Route::post('/enquiries/bulk-assign', [StaffEnquiryController::class, 'bulkAssign'])->name('enquiries.bulk-assign');
    Route::post('/enquiries/bulk-delete', [StaffEnquiryController::class, 'bulkDelete'])->name('enquiries.bulk-delete');
    Route::post('/enquiries/bulk-update', [StaffEnquiryController::class, 'bulkUpdate'])->name('enquiries.bulk-update');
    Route::get('/enquiries/check-mobile', [StaffEnquiryController::class, 'checkMobile'])->name('enquiries.check-mobile');
    Route::get('/enquiries/export', [StaffEnquiryController::class, 'export'])->name('enquiries.export');
    Route::get('/enquiries/export-selected', [StaffEnquiryController::class, 'exportSelected'])->name('enquiries.export-selected');
    Route::get('/enquiries/facebook-leads', [StaffEnquiryController::class, 'facebookLeads'])->name('enquiries.facebook-leads');
    Route::post('/enquiries/import', [StaffEnquiryController::class, 'import'])->name('enquiries.import');
    Route::get('/enquiries/import/sample', [StaffEnquiryController::class, 'downloadSample'])->name('enquiries.import.sample');
    Route::get('/enquiries/{enquiry}', [StaffEnquiryController::class, 'show'])->name('enquiries.show');
    Route::match(['put', 'patch'], '/enquiries/{enquiry}', [StaffEnquiryController::class, 'update'])->name('enquiries.update');
    Route::delete('/enquiries/{enquiry}', [StaffEnquiryController::class, 'destroy'])->name('enquiries.destroy');
    Route::get('/enquiries/{enquiry}/convert', [StaffEnquiryController::class, 'convertToAdmission'])->name('enquiries.convert');
    Route::post('/enquiries/{enquiry}/follow-ups', [StaffEnquiryController::class, 'addFollowUp'])->name('enquiries.follow-ups.store');
    Route::post('/enquiries/{enquiry}/quick-update', [StaffEnquiryController::class, 'quickUpdate'])->name('enquiries.quick-update');

    Route::get('/visitors', [StaffVisitorController::class, 'index'])->name('visitors.index');
    Route::post('/visitors', [StaffVisitorController::class, 'store'])->name('visitors.store');
    Route::get('/visitors/{visitor}', [StaffVisitorController::class, 'show'])->name('visitors.show');
    Route::match(['put', 'patch'], '/visitors/{visitor}', [StaffVisitorController::class, 'update'])->name('visitors.update');
    Route::delete('/visitors/{visitor}', [StaffVisitorController::class, 'destroy'])->name('visitors.destroy');
});

Route::middleware('permission:manage reports')->group(function () {
    Route::get('/reports/referrals', [StaffReferralReportController::class, 'index'])->name('reports.referrals.index');
    Route::post('/reports/referrals/bulk-pay', [StaffReferralReportController::class, 'bulkPay'])->name('reports.referrals.bulk-pay');
    Route::post('/reports/referrals/{student}/mark-commission-paid', [StaffReferralReportController::class, 'markCommissionPaid'])->name('reports.referrals.mark-paid');
});

Route::middleware('permission:manage hr')->group(function () {
    Route::get('/leave-applications', [StaffLeaveController::class, 'adminIndex'])->name('leave-applications.index');
    Route::post('/leave-applications/{application}/update-status', [StaffLeaveController::class, 'updateStatus'])->name('leave-applications.update-status');

    Route::get('/faculty', [StaffHrPayrollController::class, 'facultyIndex'])->name('faculty.index');
    Route::post('/faculty', [StaffHrPayrollController::class, 'facultyStore'])->name('faculty.store');
    Route::get('/faculty/biometric-mapping', [StaffHrPayrollController::class, 'biometricMapping'])->name('faculty.biometric-mapping');
    Route::post('/faculty/biometric-mapping/auto-generate', [StaffHrPayrollController::class, 'autoGenerateBiometricMapping'])->name('faculty.biometric-mapping.auto-generate');
    Route::post('/faculty/biometric-mapping/bulk', [StaffHrPayrollController::class, 'bulkUpdateBiometricMapping'])->name('faculty.biometric-mapping.bulk');
    Route::get('/faculty/biometric-mapping/export', [StaffHrPayrollController::class, 'exportBiometricMapping'])->name('faculty.biometric-mapping.export');
    Route::post('/faculty/biometric-mapping/import', [StaffHrPayrollController::class, 'importBiometricMapping'])->name('faculty.biometric-mapping.import');
    Route::get('/faculty/biometric-mapping/sample', [StaffHrPayrollController::class, 'downloadBiometricSample'])->name('faculty.biometric-mapping.sample');
    Route::delete('/faculty/salary-override/{structure}', [StaffHrPayrollController::class, 'userSalaryDestroy'])->name('faculty.salary-override.destroy');
    Route::match(['put', 'patch'], '/faculty/{faculty}', [StaffHrPayrollController::class, 'facultyUpdate'])->name('faculty.update');
    Route::delete('/faculty/{faculty}', [StaffHrPayrollController::class, 'facultyDestroy'])->name('faculty.destroy');
    Route::get('/faculty/{user}/salary', [StaffHrPayrollController::class, 'userSalaryShow'])->name('faculty.salary.show');
    Route::post('/faculty/{user}/salary', [StaffHrPayrollController::class, 'userSalaryStore'])->name('faculty.salary.store');
    Route::post('/faculty/{user}/salary/assign-template', [StaffHrPayrollController::class, 'userSalaryAssignTemplate'])->name('faculty.salary.assign-template');

    Route::get('/leave-types', [StaffHrPayrollController::class, 'leaveTypes'])->name('leave-types.index');
    Route::post('/leave-types', [StaffHrPayrollController::class, 'storeLeaveType'])->name('leave-types.store');
    Route::get('/leave-types/{leave_type}', [StaffHrPayrollController::class, 'showLeaveType'])->name('leave-types.show');
    Route::match(['put', 'patch'], '/leave-types/{leave_type}', [StaffHrPayrollController::class, 'updateLeaveType'])->name('leave-types.update');
    Route::delete('/leave-types/{leave_type}', [StaffHrPayrollController::class, 'destroyLeaveType'])->name('leave-types.destroy');

    Route::get('/payslips', [StaffHrPayrollController::class, 'payslips'])->name('payslips.index');
    Route::post('/payslips', [StaffHrPayrollController::class, 'storePayslip'])->name('payslips.store');
    Route::get('/payslips/{payslip}', [StaffHrPayrollController::class, 'showPayslip'])->name('payslips.show');

    Route::get('/salary-components', [StaffHrPayrollController::class, 'salaryComponents'])->name('salary-components.index');
    Route::post('/salary-components', [StaffHrPayrollController::class, 'storeSalaryComponent'])->name('salary-components.store');
    Route::get('/salary-components/{salary_component}', [StaffHrPayrollController::class, 'showSalaryComponent'])->name('salary-components.show');
    Route::match(['put', 'patch'], '/salary-components/{salary_component}', [StaffHrPayrollController::class, 'updateSalaryComponent'])->name('salary-components.update');
    Route::delete('/salary-components/{salary_component}', [StaffHrPayrollController::class, 'destroySalaryComponent'])->name('salary-components.destroy');

    Route::get('/salary-templates', [StaffHrPayrollController::class, 'salaryTemplates'])->name('salary-templates.index');
    Route::post('/salary-templates', [StaffHrPayrollController::class, 'storeSalaryTemplate'])->name('salary-templates.store');
    Route::get('/salary-templates/{salary_template}', [StaffHrPayrollController::class, 'showSalaryTemplate'])->name('salary-templates.show');
    Route::match(['put', 'patch'], '/salary-templates/{salary_template}', [StaffHrPayrollController::class, 'updateSalaryTemplate'])->name('salary-templates.update');
    Route::delete('/salary-templates/{salary_template}', [StaffHrPayrollController::class, 'destroySalaryTemplate'])->name('salary-templates.destroy');
});

Route::middleware('role:super-admin')->group(function () {
    Route::get('/staff-activity', [StaffHrPayrollController::class, 'staffActivityIndex'])->name('staff-activity.index');
    Route::get('/staff-activity/export', [StaffHrPayrollController::class, 'staffActivityExport'])->name('staff-activity.export');
    Route::get('/staff-activity/{user}', [StaffHrPayrollController::class, 'staffActivityShow'])->name('staff-activity.show');
});

Route::post('/dashboard/metrics', [StaffDashboardController::class, 'storeMetrics'])->name('dashboard.metrics');
Route::post('/follow-up-calendar/update', [StaffCalendarProfileController::class, 'updateFollowUpDate'])->name('follow-up-calendar.update');
Route::patch('/profile', [StaffCalendarProfileController::class, 'updateProfile'])->name('profile.update');
Route::delete('/profile', [StaffCalendarProfileController::class, 'destroyProfile'])->name('profile.destroy');
Route::post('/devices/fcm-token', [NotificationController::class, 'registerFcmToken'])->name('devices.fcm-token.store');
Route::delete('/devices/fcm-token', [NotificationController::class, 'unregisterFcmToken'])->name('devices.fcm-token.destroy');
Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
Route::post('/notifications/mark-read', [NotificationController::class, 'markReadFromBody'])->name('notifications.mark-read');
Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead'])->name('notifications.mark-all-read');
Route::post('/notifications/preferences', [NotificationController::class, 'updatePreferences'])->name('notifications.preferences.update');
Route::put('/notification-preferences', [NotificationController::class, 'updatePreferences'])->name('notification-preferences.update');

Route::delete('/devices/{device}', [StaffDeviceController::class, 'revokeMyDevice'])->name('devices.destroy');

Route::middleware('permission:manage users')->group(function () {
    Route::get('/users/{user}/devices', [StaffDeviceController::class, 'userDevices'])->name('users.devices.index');
    Route::delete('/users/{user}/devices/{device}', [StaffDeviceController::class, 'revokeUserDevice'])->name('users.devices.destroy');
});

Route::middleware('permission:send announcements')->group(function () {
    Route::get('/announcements', [StaffAnnouncementController::class, 'index'])->name('announcements.index');
    Route::post('/announcements', [StaffAnnouncementController::class, 'store'])->name('announcements.store');
});

Route::middleware('permission:manage settings')->group(function () {
    Route::get('/push/stats', [StaffAnnouncementController::class, 'pushStats'])->name('push.stats');
});

Route::middleware('permission:manage students')->group(function () {
    Route::get('/documents/pending', [StaffDocumentController::class, 'pending'])->name('documents.pending');
    Route::get('/students/{student}/documents', [StaffDocumentController::class, 'forStudent'])->name('students.documents.index');
    Route::post('/documents/{document}/review', [StaffDocumentController::class, 'review'])->name('documents.review');
    Route::post('/approvals/profile-requests/{id}', [StaffApprovalsController::class, 'decideProfileRequest'])->name('approvals.profile-requests.decide');

    Route::get('/alumni', [StaffStudentExtrasController::class, 'alumni'])->name('alumni.index');
    Route::get('/get-batches-for-course/{course}', [StaffStudentController::class, 'getBatchesForCourse'])->name('courses.batches');

    Route::get('/mentor-allocations', [StaffMentorAllocationController::class, 'index'])->name('mentor-allocations.index');
    Route::post('/mentor-allocations/assign', [StaffMentorAllocationController::class, 'assign'])->name('mentor-allocations.assign');
    Route::post('/mentor-allocations/assign-group', [StaffMentorAllocationController::class, 'assignGroup'])->name('mentor-allocations.assign-group');
    Route::get('/mentor-allocations/escalations/export', [StaffMentorAllocationController::class, 'exportEscalations'])->name('mentor-allocations.escalations.export');
    Route::post('/mentor-allocations/unassign', [StaffMentorAllocationController::class, 'unassign'])->name('mentor-allocations.unassign');
    Route::post('/mentor-groups', [StaffMentorAllocationController::class, 'storeGroup'])->name('mentor-groups.store');
    Route::put('/mentor-groups/{group}', [StaffMentorAllocationController::class, 'updateGroup'])->name('mentor-groups.update');
    Route::delete('/mentor-groups/{group}', [StaffMentorAllocationController::class, 'destroyGroup'])->name('mentor-groups.destroy');
    Route::get('/mentor-groups/{group}/export', [StaffMentorAllocationController::class, 'exportGroup'])->name('mentor-groups.export');

    Route::get('/students', [StaffStudentController::class, 'index'])->name('students.index');
    Route::post('/students', [StaffStudentController::class, 'store'])->name('students.store');
    Route::get('/students/biometric-mapping', [StaffStudentController::class, 'biometricMapping'])->name('students.biometric-mapping');
    Route::post('/students/biometric-mapping/auto-generate', [StaffStudentController::class, 'autoGenerateBiometricMapping'])->name('students.biometric-mapping.auto-generate');
    Route::post('/students/biometric-mapping/bulk', [StaffStudentController::class, 'bulkUpdateBiometricMapping'])->name('students.biometric-mapping.bulk');
    Route::get('/students/biometric-mapping/export', [StaffStudentController::class, 'exportBiometricMapping'])->name('students.biometric-mapping.export');
    Route::post('/students/biometric-mapping/import', [StaffStudentController::class, 'importBiometricMapping'])->name('students.biometric-mapping.import');
    Route::get('/students/biometric-mapping/sample', [StaffStudentController::class, 'downloadBiometricSample'])->name('students.biometric-mapping.sample');
    Route::post('/students/bulk-actions', [StaffStudentController::class, 'bulkActions'])->name('students.bulk-actions');
    Route::get('/students/export', [StaffStudentController::class, 'export'])->name('students.export');
    Route::post('/students/import', [StaffStudentExtrasController::class, 'importStudents'])->name('students.import');
    Route::get('/students/import-logs', [StaffStudentExtrasController::class, 'importLogs'])->name('students.import-logs');
    Route::get('/students/import-logs/{importLog}', [StaffStudentExtrasController::class, 'showImportLog'])->name('students.import-logs.show');
    Route::get('/students/import-logs/{importLog}/export', [StaffStudentExtrasController::class, 'exportImportLog'])->name('students.import-logs.export');
    Route::get('/students/import/sample', [StaffStudentExtrasController::class, 'downloadImportSample'])->name('students.import.sample');
    Route::get('/students/suggestions', [StaffStudentController::class, 'suggestions'])->name('students.suggestions');
    Route::get('/students/{student}', [StaffStudentController::class, 'show'])->name('students.show');
    Route::match(['put', 'patch'], '/students/{student}', [StaffStudentController::class, 'update'])->name('students.update');
    Route::delete('/students/{student}', [StaffStudentController::class, 'destroy'])->name('students.destroy');
    Route::get('/students/{student}/activity-logs', [StaffStudentController::class, 'activityLogs'])->name('students.activity-logs');
    Route::get('/students/{student}/activity-logs/count', [StaffStudentController::class, 'activityLogsCount'])->name('students.activity-logs.count');
    Route::post('/students/{student}/assign-fee-component', [StaffStudentController::class, 'assignFeeComponent'])->name('students.assign-fee-component');
    Route::get('/students/{student}/attendance-data', [StaffStudentController::class, 'attendanceData'])->name('students.attendance-data');
    Route::post('/students/{student}/attendance-export/{format}', [StaffStudentController::class, 'exportAttendanceData'])->name('students.attendance-export');
    Route::get('/students/{student}/confirm-dropout', [StaffStudentExtrasController::class, 'confirmDropout'])->name('students.confirm-dropout');
    Route::post('/students/{student}/process-dropout', [StaffStudentExtrasController::class, 'processDropout'])->name('students.process-dropout');
    Route::post('/students/{student}/reactivate', [StaffStudentController::class, 'reactivate'])->name('students.reactivate');
    Route::patch('/students/{student}/status', [StaffStudentController::class, 'updateStatus'])->name('students.status');
    Route::get('/students/{student}/unassigned-fee-components', [StaffStudentController::class, 'unassignedFeeComponents'])->name('students.unassigned-fee-components');
    Route::post('/v1/admin/students', [StaffStudentController::class, 'store'])->name('v1.admin.students.store');
});
