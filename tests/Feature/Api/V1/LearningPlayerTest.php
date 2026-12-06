<?php

namespace Tests\Feature\Api\V1;

use App\Models\LearningCourse;
use App\Models\LearningEnrollment;
use App\Models\LearningLesson;
use App\Models\LearningModule;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LearningPlayerTest extends TestCase
{
    use RefreshDatabase;

    public function test_sequential_unlock_and_progress_tracking(): void
    {
        Storage::fake('r2');

        $course = LearningCourse::create([
            'title' => 'Culinary Basics',
            'price' => 1500,
            'validity_days' => 180,
            'is_published' => true,
        ]);
        $module = LearningModule::create(['course_id' => $course->id, 'title' => 'Stocks', 'position' => 1]);
        $lesson1 = LearningLesson::create([
            'module_id' => $module->id,
            'title' => 'Lesson 1',
            'type' => 'video',
            'position' => 1,
            'r2_prefix' => "videos/{$course->id}/1",
            'duration_seconds' => 100,
            'is_free_preview' => false,
            'encryption_key' => bin2hex(random_bytes(16)),
            'packaging_status' => 'ready',
        ]);
        $lesson2 = LearningLesson::create([
            'module_id' => $module->id,
            'title' => 'Lesson 2',
            'type' => 'video',
            'position' => 2,
            'r2_prefix' => "videos/{$course->id}/2",
            'duration_seconds' => 100,
            'is_free_preview' => false,
            'encryption_key' => bin2hex(random_bytes(16)),
            'packaging_status' => 'ready',
        ]);

        $student = Student::factory()->create();
        LearningEnrollment::create([
            'owner_type' => $student->getMorphClass(),
            'owner_id' => $student->id,
            'course_id' => $course->id,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addDays(30),
        ]);

        $token = $student->createToken('Phone', ['student'])->plainTextToken;

        // Lesson 1 is unlocked, Lesson 2 is locked initially
        $this->withToken($token)
            ->getJson("/api/v1/courses/{$course->id}")
            ->assertOk()
            ->assertJsonPath('data.modules.0.lessons.0.is_unlocked', true)
            ->assertJsonPath('data.modules.0.lessons.1.is_unlocked', false);

        $this->withToken($token)->getJson("/api/v1/lessons/{$lesson2->id}/playback")->assertForbidden();

        // Completing Lesson 1 unlocks Lesson 2
        $this->withToken($token)
            ->postJson("/api/v1/lessons/{$lesson1->id}/progress", ['watched_seconds' => 95])
            ->assertOk();

        $this->withToken($token)
            ->getJson("/api/v1/lessons/{$lesson2->id}/playback")
            ->assertOk()
            ->assertJsonPath('data.lesson_id', $lesson2->id);
    }
}
