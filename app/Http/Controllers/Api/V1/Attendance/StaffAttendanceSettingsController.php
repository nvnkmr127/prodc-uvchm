<?php

namespace App\Http\Controllers\Api\V1\Attendance;

use App\Http\Controllers\Admin\AttendanceSettingsController;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class StaffAttendanceSettingsController extends Controller
{
    public function index(): mixed
    {
        return app(AttendanceSettingsController::class)->index();
    }

    public function update(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->update($request);
    }

    public function dashboard(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->dashboard($request);
    }

    public function absentStudents(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->getAbsentStudentsAjax($request);
    }

    public function bulkMarkPresent(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->bulkMarkPresent($request);
    }

    public function markPresent(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->markStudentPresent($request);
    }

    public function recentActivity(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->getRecentActivityAjax($request);
    }

    public function stats(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->getTodayStatsAjax($request);
    }

    public function todayDashboard(): mixed
    {
        return app(AttendanceSettingsController::class)->getTodayDashboard();
    }

    public function weeklyStats(): mixed
    {
        return app(AttendanceSettingsController::class)->getWeeklyStats();
    }

    public function exportCustom(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->exportAttendanceData($request);
    }

    public function exportSyncLogs(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->exportSyncLogs($request);
    }

    public function exportToday(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->exportTodayAttendance($request);
    }

    public function leaderboard(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->getAttendanceLeaderboard($request);
    }

    public function eTimeOfficeGet(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->getETimeOfficeSettings($request);
    }

    public function eTimeOfficeUpdate(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->updateETimeOfficeSettings($request);
    }

    public function pullData(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->pullETimeOfficeData($request);
    }

    public function setupRecommendations(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->getSetupRecommendations($request);
    }

    public function biometricStats(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->getBiometricStats($request);
    }

    public function triggerSync(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->triggerManualSync($request);
    }

    public function syncHistory(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->getSyncHistory($request);
    }

    public function syncStatus(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->getSyncStatus($request);
    }

    public function testAuthFormats(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->testAuthFormats($request);
    }

    public function testConnection(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->testETimeOfficeConnection($request);
    }

    public function testDataFormat(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->testETimeOfficeDataFormat($request);
    }

    public function validateConfig(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->validateConfiguration($request);
    }

    public function testSync(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->testSync($request);
    }

    public function testRules(Request $request): mixed
    {
        return app(AttendanceSettingsController::class)->testRules($request);
    }

    public function testDirectSync(): mixed
    {
        return app(AttendanceSettingsController::class)->testDirectSync();
    }
}
