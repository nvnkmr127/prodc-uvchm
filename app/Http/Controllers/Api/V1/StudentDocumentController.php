<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UploadStudentDocumentRequest;
use App\Http\Resources\Api\V1\StudentDocumentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Services\StudentDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class StudentDocumentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Student $student */
        $student = $request->user();

        $docs = StudentDocument::query()
            ->where('student_id', $student->id)
            ->latest('id')
            ->get();

        return ApiResponse::ok(StudentDocumentResource::collection($docs));
    }

    public function store(UploadStudentDocumentRequest $request, StudentDocumentService $service): JsonResponse
    {
        /** @var Student $student */
        $student = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('file');

        $doc = $service->upload(
            $student,
            (string) $request->validated('type'),
            $file
        );

        return ApiResponse::ok(new StudentDocumentResource($doc), [], 201);
    }

    public function url(Request $request, StudentDocument $document, StudentDocumentService $service): JsonResponse
    {
        /** @var Student $student */
        $student = $request->user();

        if ((int) $document->student_id !== (int) $student->id) {
            return ApiResponse::fail('FORBIDDEN', 'You do not have access to this document.', 403);
        }

        return ApiResponse::ok([
            'url' => $service->signedUrl($document),
            'expires_in' => 60,
        ]);
    }
}
