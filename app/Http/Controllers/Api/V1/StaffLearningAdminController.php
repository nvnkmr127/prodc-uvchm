<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Learner;
use App\Models\LearningCourse;
use App\Models\LearningEnrollment;
use App\Models\LearningModule;
use App\Models\Student;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffLearningAdminController extends Controller
{
    public function storeLearner(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'string', 'min:10', 'max:20', 'unique:learners,mobile'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $learner = Learner::create($validated + ['is_active' => true]);

        return ApiResponse::ok($learner, [], 201);
    }

    public function storeCourse(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:learning_courses,slug'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'validity_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'is_published' => ['nullable', 'boolean'],
        ]);

        $course = LearningCourse::create([
            ...$validated,
            'validity_days' => (int) ($validated['validity_days'] ?? 365),
            'is_published' => (bool) ($validated['is_published'] ?? false),
        ]);

        return ApiResponse::ok($course, [], 201);
    }

    public function storeModule(Request $request, LearningCourse $course): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'position' => ['nullable', 'integer', 'min:1'],
        ]);

        $module = $course->modules()->create([
            'title' => $validated['title'],
            'position' => (int) ($validated['position'] ?? ($course->modules()->count() + 1)),
        ]);

        return ApiResponse::ok($module, [], 201);
    }

    public function storeLesson(Request $request, LearningModule $module): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:video,audio,textbook'],
            'position' => ['nullable', 'integer', 'min:1'],
            'r2_prefix' => ['nullable', 'string', 'max:500'],
            'duration_seconds' => ['nullable', 'integer', 'min:0'],
            'is_free_preview' => ['nullable', 'boolean'],
        ]);

        $lesson = $module->lessons()->create([
            ...$validated,
            'position' => (int) ($validated['position'] ?? ($module->lessons()->count() + 1)),
            'duration_seconds' => (int) ($validated['duration_seconds'] ?? 0),
            'is_free_preview' => (bool) ($validated['is_free_preview'] ?? false),
        ]);

        return ApiResponse::ok($lesson, [], 201);
    }

    public function unlockCourse(Request $request, NotificationService $notifications): JsonResponse
    {
        $validated = $request->validate([
            'owner_type' => ['required', 'in:student,learner'],
            'owner_id' => ['required', 'integer', 'min:1'],
            'course_id' => ['required', 'integer', 'exists:learning_courses,id'],
            'payment_reference' => ['required', 'string', 'max:120'],
            'validity_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        $owner = $validated['owner_type'] === 'learner'
            ? Learner::findOrFail((int) $validated['owner_id'])
            : Student::findOrFail((int) $validated['owner_id']);

        $course = LearningCourse::findOrFail((int) $validated['course_id']);
        $days = (int) ($validated['validity_days'] ?? $course->validity_days ?? 365);

        /** @var User $admin */
        $admin = $request->user();

        $enrollment = LearningEnrollment::create([
            'owner_type' => $owner->getMorphClass(),
            'owner_id' => $owner->getKey(),
            'course_id' => $course->id,
            'unlocked_by' => $admin->id,
            'payment_reference' => (string) $validated['payment_reference'],
            'starts_at' => now(),
            'expires_at' => now()->addDays($days),
        ]);

        $notifications->notify(
            $owner,
            'course_unlocked',
            'Course unlocked',
            "{$course->title} is now unlocked for you.",
            ['course_id' => $course->id],
            'learning',
        );

        return ApiResponse::ok($enrollment, [], 201);
    }
}
