<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StudentUpdateRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Batch;
use App\Models\Student;
use App\Services\StudentProfileRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentProfileController extends Controller
{
    public function idCard(Request $request): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->attributes->get('parent_student') ?? $request->user();

        if (! $student instanceof Student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        $batch = $student->batch_id ? Batch::with('course')->find($student->batch_id) : null;
        $signature = hash_hmac(
            'sha256',
            "{$student->id}|{$student->enrollment_number}",
            (string) config('app.key')
        );

        return ApiResponse::ok([
            'student_id' => $student->id,
            'enrollment_number' => $student->enrollment_number,
            'name' => $student->name,
            'batch' => $batch?->name,
            'course' => $batch?->course?->name,
            'photo_url' => $student->photo_url ?? null,
            'qr_payload' => json_encode([
                'sid' => $student->id,
                'enr' => $student->enrollment_number,
                'sig' => $signature,
            ]),
        ]);
    }

    public function requestUpdate(StudentUpdateRequest $request, StudentProfileRequestService $service): JsonResponse
    {
        /** @var Student $student */
        $student = $request->user();
        $fieldGroup = (string) $request->validated('field_group');

        $requestId = $service->submit(
            $student,
            $fieldGroup,
            $request->validated(),
            $request->file('photo')
        );

        return ApiResponse::ok([
            'request_id' => $requestId,
            'status' => 'pending',
        ], [], 201);
    }

    public function listUpdateRequests(Request $request): JsonResponse
    {
        /** @var Student $student */
        $student = $request->user();

        $requests = DB::table('student_profile_requests')
            ->where('student_id', $student->id)
            ->orderByDesc('created_at')
            ->get(['id', 'field_group', 'new_data', 'status', 'created_at'])
            ->map(function ($row) {
                $row->new_data = json_decode((string) $row->new_data, true);

                return $row;
            })
            ->values();

        return ApiResponse::ok($requests);
    }
}
