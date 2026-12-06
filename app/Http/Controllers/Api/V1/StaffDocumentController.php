<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReviewStudentDocumentRequest;
use App\Http\Resources\Api\V1\StudentDocumentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\User;
use App\Services\StudentDocumentService;
use Illuminate\Http\JsonResponse;

class StaffDocumentController extends Controller
{
    public function pending(): JsonResponse
    {
        $docs = StudentDocument::query()
            ->where('status', 'pending')
            ->with('student:id,name,enrollment_number')
            ->latest('id')
            ->limit(100)
            ->get();

        return ApiResponse::ok($docs);
    }

    public function forStudent(Student $student): JsonResponse
    {
        $docs = StudentDocument::query()
            ->where('student_id', $student->id)
            ->latest('id')
            ->get();

        return ApiResponse::ok(StudentDocumentResource::collection($docs));
    }

    public function review(
        ReviewStudentDocumentRequest $request,
        StudentDocument $document,
        StudentDocumentService $service,
    ): JsonResponse {
        /** @var User $reviewer */
        $reviewer = $request->user();

        $updated = $service->review(
            $document,
            $reviewer,
            (string) $request->validated('status'),
            $request->validated('remarks') ? (string) $request->validated('remarks') : null,
        );

        return ApiResponse::ok(new StudentDocumentResource($updated));
    }
}
