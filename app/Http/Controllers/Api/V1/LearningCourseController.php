<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateLessonProgressRequest;
use App\Http\Responses\ApiResponse;
use App\Models\LearningCourse;
use App\Models\LearningLesson;
use App\Services\Learning\LearningService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LearningCourseController extends Controller
{
    public function __construct(
        private readonly LearningService $learning,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var Model|null $owner */
        $owner = $request->user();
        if (! $owner) {
            return ApiResponse::fail('UNAUTHORIZED', 'Unauthenticated.', 401);
        }

        return ApiResponse::ok($this->learning->listCoursesForOwner($owner));
    }

    public function show(Request $request, LearningCourse $course): JsonResponse
    {
        /** @var Model|null $owner */
        $owner = $request->user();
        if (! $owner) {
            return ApiResponse::fail('UNAUTHORIZED', 'Unauthenticated.', 401);
        }

        if (! $course->is_published) {
            return ApiResponse::fail('NOT_FOUND', 'Course not found.', 404);
        }

        return ApiResponse::ok($this->learning->courseDetailForOwner($owner, $course));
    }

    public function requestPurchase(Request $request, LearningCourse $course): JsonResponse
    {
        /** @var Model|null $owner */
        $owner = $request->user();
        if (! $owner) {
            return ApiResponse::fail('UNAUTHORIZED', 'Unauthenticated.', 401);
        }

        $this->learning->requestPurchase($owner, $course);

        return ApiResponse::ok(['requested' => true]);
    }

    public function updateProgress(UpdateLessonProgressRequest $request, LearningLesson $lesson): JsonResponse
    {
        /** @var Model|null $owner */
        $owner = $request->user();
        if (! $owner) {
            return ApiResponse::fail('UNAUTHORIZED', 'Unauthenticated.', 401);
        }

        $progress = $this->learning->recordProgress(
            $owner,
            $lesson,
            (int) $request->validated('watched_seconds'),
            (bool) $request->validated('completed', false),
        );

        return ApiResponse::ok($progress);
    }
}
