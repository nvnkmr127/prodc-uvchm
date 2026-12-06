<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\StudentApiController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Attendance;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentAttendanceController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $student = $this->resolveStudent($request);
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        $total = Attendance::where('student_id', $student->id)->count();
        $present = Attendance::where('student_id', $student->id)
            ->whereIn('status', ['present', 'late'])
            ->count();
        $absent = Attendance::where('student_id', $student->id)
            ->where('status', 'absent')
            ->count();
        $percentage = $total > 0 ? round(($present / $total) * 100, 2) : 0.0;

        return ApiResponse::ok([
            'student_id' => $student->id,
            'total_classes' => $total,
            'present_classes' => $present,
            'absent_classes' => $absent,
            'percentage' => $percentage,
        ]);
    }

    public function monthly(Request $request, StudentApiController $legacyController): JsonResponse
    {
        $student = $this->resolveStudent($request);
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        $legacyResponse = $legacyController->attendance($request, $student);
        $payload = $legacyResponse->getData(true);

        return ApiResponse::ok($payload['data'] ?? [], [], $legacyResponse->getStatusCode());
    }

    private function resolveStudent(Request $request): ?Student
    {
        $student = $request->attributes->get('parent_student') ?? $request->user();

        return $student instanceof Student ? $student : null;
    }
}
