<?php

use App\Http\Controllers\Api\V1\AppConfigController;
use App\Http\Controllers\Api\V1\LearnerAuthController;
use App\Http\Controllers\Api\V1\LearningContentController;
use App\Http\Controllers\Api\V1\LearningCourseController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ParentAuthController;
use App\Http\Controllers\Api\V1\PublicCatalogController;
use App\Http\Controllers\Api\V1\StaffAuthController;
use App\Http\Controllers\Api\V1\StudentAcademicsController;
use App\Http\Controllers\Api\V1\StudentAlumniController;
use App\Http\Controllers\Api\V1\StudentAttendanceController;
use App\Http\Controllers\Api\V1\StudentAuthController;
use App\Http\Controllers\Api\V1\StudentCertificateController;
use App\Http\Controllers\Api\V1\StudentDailyUpdateController;
use App\Http\Controllers\Api\V1\StudentDocumentController;
use App\Http\Controllers\Api\V1\StudentFeesController;
use App\Http\Controllers\Api\V1\StudentInterviewController;

use App\Http\Controllers\Api\V1\StudentMentoringController;
use App\Http\Controllers\Api\V1\StudentOjtController;
use App\Http\Controllers\Api\V1\StudentPlacementController;
use App\Http\Controllers\Api\V1\StudentPracticeController;
use App\Http\Controllers\Api\V1\StudentProfileController;
use App\Http\Controllers\Api\V1\StudentQuizController;
use App\Http\Controllers\Api\V1\StudentResumeController;
use App\Http\Controllers\Api\V1\StudentTimetableController;
use App\Http\Responses\ApiResponse;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return ApiResponse::ok([
        'status' => 'ok',
        'timestamp' => now()->toIso8601String(),
    ]);
})->name('health');

Route::get('/app-config', [AppConfigController::class, 'show'])->name('app-config');
Route::get('/catalog', [PublicCatalogController::class, 'index'])->name('catalog.index');
Route::get('/catalog/{course}', [PublicCatalogController::class, 'show'])->name('catalog.show');

Route::prefix('auth')->name('auth.')->group(function () {
    Route::post('/student/request-otp', [StudentAuthController::class, 'requestOtp'])
        ->middleware('throttle:otp-request')
        ->name('student.request-otp');
    Route::post('/student/verify-otp', [StudentAuthController::class, 'verifyOtp'])
        ->name('student.verify-otp');

    Route::post('/parent/request-otp', [ParentAuthController::class, 'requestOtp'])
        ->middleware('throttle:otp-request')
        ->name('parent.request-otp');
    Route::post('/parent/verify-otp', [ParentAuthController::class, 'verifyOtp'])
        ->name('parent.verify-otp');

    Route::post('/learner/request-otp', [LearnerAuthController::class, 'requestOtp'])
        ->middleware('throttle:otp-request')
        ->name('learner.request-otp');
    Route::post('/learner/verify-otp', [LearnerAuthController::class, 'verifyOtp'])
        ->name('learner.verify-otp');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [StudentAuthController::class, 'logout'])->name('logout');
        Route::post('/device/fcm-token', [NotificationController::class, 'registerFcmToken'])->name('device.fcm-token.store');
        Route::delete('/device/fcm-token', [NotificationController::class, 'unregisterFcmToken'])->name('device.fcm-token.destroy');
    });
});

Route::middleware(['auth:sanctum', 'abilities:student', 'throttle:api-v1-read'])->group(function () {
    Route::get('/me', [StudentAuthController::class, 'me'])->name('me');
    Route::get('/me/id-card', [StudentProfileController::class, 'idCard'])->name('me.id-card');
    Route::get('/me/update-requests', [StudentProfileController::class, 'listUpdateRequests'])->name('me.update-requests');
    Route::get('/documents', [StudentDocumentController::class, 'index'])->name('documents.index');
    Route::get('/documents/{document}/url', [StudentDocumentController::class, 'url'])->name('documents.url');
    Route::get('/attendance/summary', [StudentAttendanceController::class, 'summary'])->name('attendance.summary');
    Route::get('/attendance', [StudentAttendanceController::class, 'monthly'])->name('attendance.monthly');
    Route::get('/fees/summary', [StudentFeesController::class, 'summary'])->name('fees.summary');
    Route::get('/fees/installments', [StudentFeesController::class, 'installments'])->name('fees.installments');
    Route::get('/payments', [StudentFeesController::class, 'payments'])->name('payments.index');
    Route::get('/payments/{payment}/receipt', [StudentFeesController::class, 'receipt'])->name('payments.receipt');
    Route::get('/timetable', [StudentTimetableController::class, 'index'])->name('timetable.index');
    Route::get('/syllabus', [StudentAcademicsController::class, 'syllabus'])->name('syllabus.index');
    Route::get('/marks', [StudentAcademicsController::class, 'marks'])->name('marks.index');
    Route::get('/faculty', [StudentAcademicsController::class, 'faculty'])->name('faculty.index');
    Route::get('/daily-updates', [StudentDailyUpdateController::class, 'index'])->name('daily-updates.index');
    Route::get('/daily-updates/{dailyUpdate}/attachments/{index}', [StudentDailyUpdateController::class, 'attachmentUrl'])->name('daily-updates.attachment');
    Route::get('/mentors', [StudentMentoringController::class, 'mentors'])->name('mentors.index');
    Route::get('/mentors/{mentor}/slots', [StudentMentoringController::class, 'slots'])->name('mentors.slots');
    Route::get('/bookings', [StudentMentoringController::class, 'bookings'])->name('bookings.index');
    Route::get('/ojt/logs', [StudentOjtController::class, 'index'])->name('ojt.logs.index');
    Route::get('/opportunities', [StudentPlacementController::class, 'opportunities'])->name('opportunities.index');
    Route::get('/applications', [StudentPlacementController::class, 'applications'])->name('applications.index');
    Route::get('/applications/{application}/offer', [StudentPlacementController::class, 'offerUrl'])->name('applications.offer');
    Route::get('/readiness-score', [StudentPlacementController::class, 'readinessScore'])->name('readiness-score');
    Route::get('/resume', [StudentResumeController::class, 'show'])->name('resume.show');
    Route::get('/interviews/{interview}', [StudentInterviewController::class, 'show'])->name('interviews.show');
    Route::get('/practice/summary', [StudentPracticeController::class, 'summary'])->name('practice.summary');
});

Route::middleware(['auth:sanctum', 'abilities:student'])->group(function () {
    Route::post('/me/update-request', [StudentProfileController::class, 'requestUpdate'])->name('me.update-request');
    Route::post('/documents', [StudentDocumentController::class, 'store'])->name('documents.store');
    Route::post('/daily-updates/{dailyUpdate}/read', [StudentDailyUpdateController::class, 'markRead'])->name('daily-updates.read');
    Route::post('/bookings', [StudentMentoringController::class, 'storeBooking'])->name('bookings.store');
    Route::post('/bookings/{booking}/feedback', [StudentMentoringController::class, 'storeFeedback'])->name('bookings.feedback');
    Route::post('/ojt/logs', [StudentOjtController::class, 'store'])->name('ojt.logs.store');
    Route::post('/ojt/logs/{log}/signoff-photo', [StudentOjtController::class, 'uploadSignoffPhoto'])->name('ojt.logs.signoff-photo');
    Route::post('/opportunities/{opportunity}/apply', [StudentPlacementController::class, 'apply'])->name('opportunities.apply');
    Route::put('/resume', [StudentResumeController::class, 'update'])->name('resume.update');
    Route::post('/resume/polish', [StudentResumeController::class, 'polish'])->name('resume.polish');
    Route::post('/resume/render', [StudentResumeController::class, 'render'])->name('resume.render');
    Route::post('/interviews', [StudentInterviewController::class, 'store'])->name('interviews.store');
    Route::post('/interviews/{interview}/answer', [StudentInterviewController::class, 'answer'])->name('interviews.answer');
    Route::post('/interviews/{interview}/finish', [StudentInterviewController::class, 'finish'])->name('interviews.finish');
});

Route::middleware(['auth:sanctum', 'abilities:parent', 'throttle:api-v1-read'])->group(function () {
    Route::get('/parent/children', [ParentAuthController::class, 'children'])->name('parent.children');
});

Route::middleware(['auth:sanctum', 'abilities:parent', 'parent.student', 'throttle:api-v1-read'])->group(function () {
    Route::get('/parent/me', [ParentAuthController::class, 'childMe'])->name('parent.me');
    Route::get('/parent/me/id-card', [StudentProfileController::class, 'idCard'])->name('parent.me.id-card');
    Route::get('/parent/attendance/summary', [StudentAttendanceController::class, 'summary'])->name('parent.attendance.summary');
    Route::get('/parent/attendance', [StudentAttendanceController::class, 'monthly'])->name('parent.attendance.monthly');
    Route::get('/parent/fees/summary', [StudentFeesController::class, 'summary'])->name('parent.fees.summary');
    Route::get('/parent/fees/installments', [StudentFeesController::class, 'installments'])->name('parent.fees.installments');
    Route::get('/parent/payments', [StudentFeesController::class, 'payments'])->name('parent.payments.index');
    Route::get('/parent/payments/{payment}/receipt', [StudentFeesController::class, 'receipt'])->name('parent.payments.receipt');
    Route::get('/parent/timetable', [StudentTimetableController::class, 'index'])->name('parent.timetable.index');
    Route::get('/parent/syllabus', [StudentAcademicsController::class, 'syllabus'])->name('parent.syllabus.index');
    Route::get('/parent/marks', [StudentAcademicsController::class, 'marks'])->name('parent.marks.index');
    Route::get('/parent/faculty', [StudentAcademicsController::class, 'faculty'])->name('parent.faculty.index');
    Route::get('/parent/daily-updates', [StudentDailyUpdateController::class, 'index'])->name('parent.daily-updates.index');
    Route::get('/parent/daily-updates/{dailyUpdate}/attachments/{index}', [StudentDailyUpdateController::class, 'attachmentUrl'])->name('parent.daily-updates.attachment');
});

Route::middleware(['auth:sanctum', 'abilities:learner', 'throttle:api-v1-read'])->group(function () {
    Route::get('/learner/me', [LearnerAuthController::class, 'me'])->name('learner.me');
});

Route::middleware(['auth:sanctum', 'ability:student,parent,learner', 'throttle:api-v1-read'])->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::get('/notification-preferences', [NotificationController::class, 'preferences'])->name('notification-preferences.show');
});

Route::middleware(['auth:sanctum', 'ability:student,alumni', 'throttle:api-v1-read'])->group(function () {
    Route::get('/alumni', [StudentAlumniController::class, 'index'])->name('alumni.index');
});

Route::middleware(['auth:sanctum', 'ability:student,alumni'])->group(function () {
    Route::put('/me/career', [StudentAlumniController::class, 'updateCareer'])->name('me.career');
    Route::post('/me/achievements', [StudentAlumniController::class, 'storeAchievement'])->name('me.achievements.store');
});

Route::middleware(['auth:sanctum', 'ability:student,learner', 'throttle:api-v1-read'])->group(function () {
    Route::get('/courses', [LearningCourseController::class, 'index'])->name('courses.index');
    Route::get('/courses/{course}', [LearningCourseController::class, 'show'])->name('courses.show');
    Route::get('/lessons/{lesson}/playback', [LearningContentController::class, 'playback'])->name('lessons.playback');
    Route::get('/certificates', [StudentCertificateController::class, 'index'])->name('certificates.index');
    Route::get('/certificates/{certificate}/url', [StudentCertificateController::class, 'url'])->name('certificates.url');
    Route::get('/quizzes/history', [StudentQuizController::class, 'history'])->name('quizzes.history');
});

Route::middleware(['auth:sanctum', 'ability:student,learner'])->group(function () {
    Route::post('/courses/{course}/request', [LearningCourseController::class, 'requestPurchase'])->name('courses.request');
    Route::post('/lessons/{lesson}/progress', [LearningCourseController::class, 'updateProgress'])->name('lessons.progress');
    Route::post('/quizzes', [StudentQuizController::class, 'store'])->name('quizzes.store');
    Route::post('/quizzes/{quiz}/submit', [StudentQuizController::class, 'submit'])->name('quizzes.submit');
});

Route::middleware(['auth:sanctum', 'ability:student,learner', 'throttle:content-key'])->group(function () {
    Route::get('/lessons/{lesson}/key', [LearningContentController::class, 'key'])->name('lessons.key');
});

Route::middleware(['auth:sanctum', 'ability:student,parent,learner'])->group(function () {
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::put('/notification-preferences', [NotificationController::class, 'updatePreferences'])->name('notification-preferences.update');
});

Route::prefix('staff/auth')->name('staff.auth.')->group(function () {
    Route::post('/login', [StaffAuthController::class, 'login'])->name('login');
    Route::post('/verify-otp', [StaffAuthController::class, 'verifyOtp'])->name('verify-otp');
});
