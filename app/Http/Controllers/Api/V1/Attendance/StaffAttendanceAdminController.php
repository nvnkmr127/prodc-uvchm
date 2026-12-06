<?php

namespace App\Http\Controllers\Api\V1\Attendance;

use App\Http\Controllers\Admin\AttendanceImportController;
use App\Http\Controllers\Admin\AttendanceReportController;
use App\Http\Controllers\Admin\DailyAttendanceController;
use App\Http\Controllers\Admin\FacultyAttendanceController;
use App\Http\Controllers\Admin\FacultyAttendanceReportController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Attendance;
use App\Models\Batch;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffAttendanceAdminController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        return app(AttendanceController::class)->markAttendance($request);
    }

    public function batchAttendance(Request $request, Batch $batch): JsonResponse
    {
        return app(AttendanceController::class)->getBatchAttendance($request, $batch->id);
    }

    public function studentAttendance(Request $request, Student $student): JsonResponse
    {
        return app(AttendanceController::class)->getStudentAttendance($request, $student->id);
    }

    public function liveFeed(): JsonResponse
    {
        return app(AttendanceController::class)->getLiveFeed();
    }

    public function realtime(Request $request): JsonResponse
    {
        return app(AttendanceController::class)->getRealTimeData($request);
    }

    public function monthlyStats(): JsonResponse
    {
        return app(AttendanceController::class)->getMonthlyStats();
    }

    public function todayStats(): JsonResponse
    {
        return app(AttendanceController::class)->getTodayStats();
    }

    public function weeklyStats(): JsonResponse
    {
        return app(AttendanceController::class)->getWeeklyStats();
    }

    public function todayAttendance(Request $request): JsonResponse
    {
        return app(AttendanceController::class)->getTodayAttendance($request);
    }

    public function dailyIndex(Request $request): JsonResponse
    {
        $date = $request->input('date', now('Asia/Kolkata')->toDateString());
        $query = Attendance::query()->whereDate('attendance_date', (string) $date)->latest('id');
        if ($request->filled('batch_id')) {
            $query->where('batch_id', $request->integer('batch_id'));
        }

        return ApiResponse::ok($query->limit(100)->get());
    }

    public function dailyStore(Request $request): mixed
    {
        return app(DailyAttendanceController::class)->store($request);
    }

    public function dailyBatchStudents(Request $request, Batch $batch): mixed
    {
        return app(DailyAttendanceController::class)->getBatchStudents($request, $batch->id);
    }

    public function dailyShow(Request $request): mixed
    {
        return app(DailyAttendanceController::class)->show($request);
    }

    public function dailyStudentBulkStore(Request $request): mixed
    {
        return app(DailyAttendanceController::class)->storeStudentBulkAttendance($request);
    }

    public function dailyStudentMonth(Request $request, Student $student): mixed
    {
        return app(DailyAttendanceController::class)->getStudentMonthAttendance($request, $student->id);
    }

    public function dailyUpdate(Request $request, int $id): JsonResponse
    {
        $row = Attendance::findOrFail($id);
        $validated = $request->validate(['status' => ['required', 'in:present,absent,late,half_day'], 'notes' => ['nullable', 'string']]);
        $row->update($validated);

        return ApiResponse::ok($row->fresh());
    }

    public function dailyDestroy(int $id): JsonResponse
    {
        Attendance::findOrFail($id)->delete();

        return ApiResponse::ok(['deleted' => true]);
    }

    public function importShow(): mixed
    {
        return app(AttendanceImportController::class)->show();
    }

    public function importStore(Request $request): mixed
    {
        return app(AttendanceImportController::class)->store($request);
    }

    public function importSample(): mixed
    {
        return app(AttendanceImportController::class)->downloadSample();
    }

    public function singleIndex(Request $request): JsonResponse
    {
        return $this->dailyIndex($request);
    }

    public function singleCalendar(Request $request): JsonResponse
    {
        $studentId = $request->integer('student_id');
        $rows = Attendance::query()->where('student_id', $studentId)->orderByDesc('attendance_date')->limit(60)->get();

        return ApiResponse::ok($rows);
    }

    public function singleStore(Request $request): JsonResponse
    {
        return $this->store($request);
    }

    public function singleStudents(Request $request): JsonResponse
    {
        $batchId = $request->integer('batch_id');
        $students = Student::query()->where('batch_id', $batchId)->where('status', 'active')->get(['id', 'name', 'enrollment_number']);

        return ApiResponse::ok($students);
    }

    public function facultyIndex(Request $request): mixed
    {
        return app(FacultyAttendanceController::class)->index($request);
    }

    public function facultyExport(Request $request, string $format): mixed
    {
        return app(FacultyAttendanceController::class)->export($request, $format);
    }

    public function reportIndex(Request $request): mixed
    {
        return app(AttendanceReportController::class)->index($request);
    }

    public function reportExport(Request $request): mixed
    {
        return app(AttendanceReportController::class)->export($request);
    }

    public function facultyReportIndex(Request $request): mixed
    {
        return app(FacultyAttendanceReportController::class)->index($request);
    }

    public function facultyReportExport(Request $request): mixed
    {
        return app(FacultyAttendanceReportController::class)->export($request);
    }
}
