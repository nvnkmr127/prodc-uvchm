<?php

namespace App\Http\Controllers\Api\V1\Reports;

use App\Http\Controllers\Admin\AddressReportController;
use App\Http\Controllers\Admin\StudentAnalyticsController;
use App\Http\Controllers\Admin\StudentReportController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Admission;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffReportsAnalyticsController extends Controller
{
    public function studentAnalytics(): JsonResponse
    {
        return ApiResponse::ok([
            'total_students' => Student::count(),
            'active_students' => Student::where('status', 'active')->count(),
            'graduated_students' => Student::where('status', 'graduated')->count(),
            'dropped_students' => Student::where('status', 'dropped')->count(),
        ]);
    }

    public function studentEngagement(Request $request): mixed
    {
        return app(StudentAnalyticsController::class)->engagement($request);
    }

    public function studentLifecycle(Request $request): mixed
    {
        return app(StudentAnalyticsController::class)->lifecycle($request);
    }

    public function addressReport(Request $request): JsonResponse
    {
        $p = Student::query()
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', '%'.$request->string('search')->trim()->toString().'%'))
            ->orderBy('name')
            ->paginate(max(1, min(50, $request->integer('per_page', 25))), ['id', 'name', 'enrollment_number', 'address']);

        return ApiResponse::ok($p->items(), ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]);
    }

    public function addressExport(Request $request): mixed
    {
        return app(AddressReportController::class)->export($request);
    }

    public function admissionsReport(Request $request): JsonResponse
    {
        $byStatus = Admission::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return ApiResponse::ok([
            'by_status' => $byStatus,
            'total' => $byStatus->sum(),
        ]);
    }

    public function ageReport(): JsonResponse
    {
        $students = Student::whereNotNull('date_of_birth')->get(['id', 'date_of_birth']);
        $groups = ['under_18' => 0, '18_to_21' => 0, '22_to_25' => 0, 'over_25' => 0];

        foreach ($students as $student) {
            $age = Carbon::parse((string) $student->getAttribute('date_of_birth'))->age;
            if ($age < 18) {
                $groups['under_18']++;
            } elseif ($age <= 21) {
                $groups['18_to_21']++;
            } elseif ($age <= 25) {
                $groups['22_to_25']++;
            } else {
                $groups['over_25']++;
            }
        }

        return ApiResponse::ok($groups);
    }

    public function studentsReport(Request $request): JsonResponse
    {
        $p = Student::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->input('status')))
            ->orderBy('name')
            ->paginate(max(1, min(50, $request->integer('per_page', 25))), ['id', 'name', 'enrollment_number', 'status', 'course_id', 'batch_id']);

        return ApiResponse::ok($p->items(), ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]);
    }

    public function studentsExport(Request $request): mixed
    {
        return app(StudentReportController::class)->export($request);
    }
}
