<?php

namespace App\Http\Controllers\Api\V1\Students;

use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Student;
use App\Services\Attendance\AttendanceService;
use App\Services\Students\StudentDirectoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

class StaffStudentController extends Controller
{
    public function __construct(
        private readonly StudentDirectoryService $students,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->students->list(
            $request->only(['status', 'course_id', 'batch_id', 'search']),
            $request->integer('per_page', 25),
        );

        return ApiResponse::ok($paginator->items(), [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'student_mobile' => ['nullable', 'string', 'max:20'],
            'father_mobile' => ['nullable', 'string', 'max:20'],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'enrollment_number' => ['nullable', 'string', 'max:100', 'unique:students,enrollment_number'],
            'admission_date' => ['nullable', 'date'],
            'status' => ['nullable', 'in:active,inactive,graduated,dropped,suspended'],
        ]);

        $student = $this->students->create($validated);

        return ApiResponse::ok($student->load(['course:id,name', 'batch:id,name']), [], 201);
    }

    public function show(Student $student): JsonResponse
    {
        return ApiResponse::ok($student->load(['course', 'batch']));
    }

    public function update(Request $request, Student $student): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'student_mobile' => ['nullable', 'string', 'max:20'],
            'father_mobile' => ['nullable', 'string', 'max:20'],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'status' => ['nullable', 'in:active,inactive,graduated,dropped,suspended'],
            'address' => ['nullable', 'string'],
        ]);

        $student->update($validated);

        return ApiResponse::ok($student->fresh(['course:id,name', 'batch:id,name']));
    }

    public function destroy(Student $student): JsonResponse
    {
        $student->delete();

        return ApiResponse::ok(['deleted' => true]);
    }

    public function updateStatus(Request $request, Student $student): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive,graduated,dropped,suspended'],
        ]);

        $student->update(['status' => $validated['status']]);

        return ApiResponse::ok($student->fresh());
    }

    public function reactivate(Student $student): JsonResponse
    {
        $student->update(['status' => 'active']);

        return ApiResponse::ok($student->fresh());
    }

    public function getBatchesForCourse(Course $course): JsonResponse
    {
        $batches = Batch::query()
            ->where('course_id', $course->id)
            ->orderBy('name')
            ->get(['id', 'name', 'course_id']);

        return ApiResponse::ok($batches);
    }

    public function suggestions(Request $request): JsonResponse
    {
        $q = $request->string('q')->trim()->toString();

        return ApiResponse::ok($this->students->searchSuggestions($q));
    }

    public function search(Request $request): JsonResponse
    {
        return $this->suggestions($request);
    }

    public function activityLogs(Student $student): JsonResponse
    {
        $logs = Activity::query()
            ->where('subject_type', Student::class)
            ->where('subject_id', $student->id)
            ->latest('id')
            ->limit(50)
            ->get();

        return ApiResponse::ok($logs);
    }

    public function activityLogsCount(Student $student): JsonResponse
    {
        $count = Activity::query()
            ->where('subject_type', Student::class)
            ->where('subject_id', $student->id)
            ->count();

        return ApiResponse::ok(['count' => $count]);
    }

    public function attendanceData(Request $request, Student $student): JsonResponse
    {
        $month = $request->filled('month') ? $request->string('month')->trim()->toString() : null;

        return ApiResponse::ok($this->students->attendanceSummary($student, $month));
    }

    public function unpaidFees(Student $student): JsonResponse
    {
        return ApiResponse::ok($this->students->unpaidFees($student));
    }

    public function dashboard(Student $student): JsonResponse
    {
        return ApiResponse::ok([
            'student' => $student->load(['course:id,name', 'batch:id,name']),
            'attendance' => $this->students->attendanceSummary($student),
            'unpaid_fees' => $this->students->unpaidFees($student),
        ]);
    }

    public function bulkActions(Request $request): mixed
    {
        return app(StudentController::class)->bulkActions($request);
    }

    public function export(Request $request): mixed
    {
        return app(StudentController::class)->export($request);
    }

    public function exportAttendanceData(Request $request, Student $student, string $format): mixed
    {
        return app(StudentController::class)->exportAttendanceData($request, $student, $format);
    }

    public function unassignedFeeComponents(Student $student): mixed
    {
        return app(StudentController::class)->getUnassignedFeeComponents($student->id);
    }

    public function assignFeeComponent(Request $request, Student $student): mixed
    {
        return app(StudentController::class)->assignFeeComponent($request, $student->id);
    }

    public function biometricMapping(Request $request): mixed
    {
        return app(StudentController::class)->biometricMapping($request);
    }

    public function autoGenerateBiometricMapping(Request $request, AttendanceService $attendanceService): mixed
    {
        return app(StudentController::class)->autoGenerateBiometricMapping($request, $attendanceService);
    }

    public function bulkUpdateBiometricMapping(Request $request, AttendanceService $attendanceService): mixed
    {
        return app(StudentController::class)->bulkUpdateBiometricMapping($request, $attendanceService);
    }

    public function exportBiometricMapping(): mixed
    {
        return app(StudentController::class)->exportUnmappedStudents();
    }

    public function importBiometricMapping(Request $request): mixed
    {
        return app(StudentController::class)->importBiometricMapping($request);
    }

    public function downloadBiometricSample(): mixed
    {
        return app(StudentController::class)->downloadSample();
    }
}
