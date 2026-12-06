<?php

namespace App\Services\Learning;

use App\Models\LearningCourse;
use App\Models\LearningEnrollment;
use App\Models\LearningLesson;
use App\Models\LearningProgress;
use App\Models\Student;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class LearningService
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listCoursesForOwner(Model $owner): array
    {
        $courses = LearningCourse::query()
            ->where('is_published', true)
            ->withCount('modules')
            ->orderBy('id')
            ->get();

        $enrollments = LearningEnrollment::query()
            ->where('owner_type', $owner->getMorphClass())
            ->where('owner_id', $owner->getKey())
            ->where('expires_at', '>=', now())
            ->get()
            ->keyBy('course_id');

        return $courses->map(function (LearningCourse $course) use ($enrollments) {
            $enrollment = $enrollments->get($course->id);

            return [
                'id' => $course->id,
                'title' => $course->title,
                'description' => $course->description,
                'price' => $course->price,
                'validity_days' => $course->validity_days,
                'is_enrolled' => $enrollment !== null,
                'expires_at' => $enrollment?->expires_at?->toIso8601String(),
            ];
        })->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function courseDetailForOwner(Model $owner, LearningCourse $course): array
    {
        $course->load(['modules.lessons']);

        $isEnrolled = LearningEnrollment::query()
            ->where('owner_type', $owner->getMorphClass())
            ->where('owner_id', $owner->getKey())
            ->where('course_id', $course->id)
            ->where('starts_at', '<=', now())
            ->where('expires_at', '>=', now())
            ->exists();

        $lessonIds = $course->modules->flatMap(fn ($m) => $m->lessons->pluck('id'))->all();
        /** @var Collection<int, LearningProgress> $progressMap */
        $progressMap = LearningProgress::query()
            ->where('owner_type', $owner->getMorphClass())
            ->where('owner_id', $owner->getKey())
            ->whereIn('lesson_id', $lessonIds)
            ->get()
            ->keyBy('lesson_id');

        $previousCompleted = true;
        $totalLessons = 0;
        $completedLessons = 0;

        $modules = $course->modules->map(function ($module) use ($isEnrolled, $progressMap, &$previousCompleted, &$totalLessons, &$completedLessons) {
            $lessons = $module->lessons->map(function (LearningLesson $lesson) use ($isEnrolled, $progressMap, &$previousCompleted, &$totalLessons, &$completedLessons) {
                $totalLessons++;
                $prog = $progressMap->get($lesson->id);
                $isCompleted = $prog?->completed_at !== null;
                if ($isCompleted) {
                    $completedLessons++;
                }

                $unlocked = $lesson->is_free_preview || ($isEnrolled && $previousCompleted);
                $previousCompleted = $isCompleted;

                return [
                    'id' => $lesson->id,
                    'title' => $lesson->title,
                    'type' => $lesson->type,
                    'position' => $lesson->position,
                    'duration_seconds' => $lesson->duration_seconds,
                    'is_free_preview' => (bool) $lesson->is_free_preview,
                    'is_unlocked' => $unlocked,
                    'watched_seconds' => $prog?->watched_seconds ?? 0,
                    'completed_at' => $prog?->completed_at?->toIso8601String(),
                ];
            })->values()->all();

            return [
                'id' => $module->id,
                'title' => $module->title,
                'position' => $module->position,
                'lessons' => $lessons,
            ];
        })->values()->all();

        return [
            'id' => $course->id,
            'title' => $course->title,
            'description' => $course->description,
            'price' => $course->price,
            'is_enrolled' => $isEnrolled,
            'progress_percent' => $totalLessons > 0 ? round(($completedLessons / $totalLessons) * 100, 1) : 0.0,
            'modules' => $modules,
        ];
    }

    public function recordProgress(Model $owner, LearningLesson $lesson, int $watchedSeconds, bool $completed = false): LearningProgress
    {
        $progress = LearningProgress::firstOrNew([
            'owner_type' => $owner->getMorphClass(),
            'owner_id' => $owner->getKey(),
            'lesson_id' => $lesson->id,
        ]);

        $progress->watched_seconds = max((int) $progress->watched_seconds, $watchedSeconds);
        if ($completed || ($lesson->duration_seconds > 0 && $watchedSeconds >= (int) floor($lesson->duration_seconds * 0.9))) {
            $progress->completed_at = $progress->completed_at ?? now();
        }
        $progress->save();

        if ($progress->completed_at !== null) {
            $lesson->loadMissing('module.course');
            $course = $lesson->module?->course;
            if ($course) {
                $detail = $this->courseDetailForOwner($owner, $course);
                if (($detail['progress_percent'] ?? 0.0) >= 100.0) {
                    app(CertificateService::class)->issueIfCompleted($owner, $course);
                }
            }
        }

        return $progress;
    }

    public function isLessonUnlocked(Model $owner, LearningLesson $lesson): bool
    {
        if ($lesson->is_free_preview) {
            return true;
        }

        $lesson->loadMissing('module.course');
        $course = $lesson->module?->course;
        if (! $course) {
            return false;
        }

        $detail = $this->courseDetailForOwner($owner, $course);
        foreach ($detail['modules'] as $mod) {
            foreach ($mod['lessons'] as $item) {
                if ((int) $item['id'] === (int) $lesson->id) {
                    return (bool) $item['is_unlocked'];
                }
            }
        }

        return false;
    }

    public function requestPurchase(Model $owner, LearningCourse $course): void
    {
        $admins = User::role('super-admin')->get();
        if ($admins->isNotEmpty()) {
            $name = $owner instanceof Student ? $owner->name : (string) $owner->getAttribute('name');
            $this->notifications->notify(
                $admins,
                'course_purchase_request',
                'Course unlock request',
                "{$name} requested access to {$course->title}.",
                ['course_id' => $course->id, 'owner_id' => $owner->getKey()],
                'learning',
            );
        }
    }
}
