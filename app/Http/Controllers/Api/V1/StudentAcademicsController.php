<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Student;
use App\Services\AcademicsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentAcademicsController extends Controller
{
    public function __construct(
        private readonly AcademicsService $academics,
    ) {}

    public function syllabus(Request $request): JsonResponse
    {
        $student = $request->attributes->get('parent_student') ?? $request->user();
        if (! $student instanceof Student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        $subjectId = $request->filled('subject_id') ? $request->integer('subject_id') : null;
        $termId = $request->filled('term_id') ? $request->integer('term_id') : null;

        return ApiResponse::ok(
            $this->academics->getStudentSyllabus($student, $subjectId, $termId)
        );
    }

    public function marks(Request $request): JsonResponse
    {
        $student = $request->attributes->get('parent_student') ?? $request->user();
        if (! $student instanceof Student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        $subjectId = $request->filled('subject_id') ? $request->integer('subject_id') : null;
        $termId = $request->filled('term_id') ? $request->integer('term_id') : null;

        return ApiResponse::ok(
            $this->academics->getStudentMarks($student, $subjectId, $termId)
        );
    }

    public function faculty(Request $request): JsonResponse
    {
        $search = $request->filled('q') ? $request->string('q')->trim()->toString() : null;
        $department = $request->filled('department') ? $request->string('department')->trim()->toString() : null;
        $subjectId = $request->filled('subject_id') ? $request->integer('subject_id') : null;

        return ApiResponse::ok(
            $this->academics->getFacultyDirectory($search, $department, $subjectId)
        );
    }
}
