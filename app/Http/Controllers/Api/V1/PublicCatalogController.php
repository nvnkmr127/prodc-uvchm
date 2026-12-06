<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\LearningCourse;
use Illuminate\Http\JsonResponse;

class PublicCatalogController extends Controller
{
    public function index(): JsonResponse
    {
        $courses = LearningCourse::query()
            ->where('is_published', true)
            ->withCount('modules')
            ->orderBy('id')
            ->get(['id', 'title', 'slug', 'description', 'price', 'validity_days']);

        return ApiResponse::ok($courses);
    }

    public function show(LearningCourse $course): JsonResponse
    {
        if (! $course->is_published) {
            return ApiResponse::fail('NOT_FOUND', 'Course not found.', 404);
        }

        $course->load(['modules.lessons:id,module_id,title,type,position,duration_seconds,is_free_preview']);

        return ApiResponse::ok($course);
    }
}
