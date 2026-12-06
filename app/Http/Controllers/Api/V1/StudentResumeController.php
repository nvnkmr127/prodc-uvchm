<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateResumeRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Student;
use App\Services\ResumeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class StudentResumeController extends Controller
{
    public function __construct(
        private readonly ResumeService $resumes,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->user();
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        return ApiResponse::ok($this->resumes->getOrCreate($student));
    }

    public function update(UpdateResumeRequest $request): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->user();
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        $validated = $request->validated();
        $resume = $this->resumes->updateProfile(
            $student,
            $validated['profile'],
            isset($validated['template_no']) ? (int) $validated['template_no'] : null,
        );

        return ApiResponse::ok($resume);
    }

    public function polish(Request $request): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->user();
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        try {
            $resume = $this->resumes->polishWithAi($student);
        } catch (RuntimeException $e) {
            return ApiResponse::fail('AI_UNAVAILABLE', $e->getMessage(), 503);
        }

        return ApiResponse::ok($resume);
    }

    public function render(Request $request): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->user();
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        $template = $request->filled('template') ? $request->integer('template') : null;

        return ApiResponse::ok($this->resumes->renderPdfToR2($student, $template));
    }
}
