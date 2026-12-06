<?php

namespace Tests\Feature\Api\V1;

use App\Models\Batch;
use App\Models\Course;
use App\Models\DailyUpdate;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentDailyUpdatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_fetch_batch_daily_updates_and_mark_read(): void
    {
        $course = Course::create(['name' => 'DHM', 'code' => 'DHM']);
        $batch = Batch::create(['name' => 'DHM-2026', 'course_id' => $course->id]);
        $otherBatch = Batch::create(['name' => 'DHM-2025', 'course_id' => $course->id]);
        $subject = Subject::create(['name' => 'F&B Service', 'code' => 'FB101', 'requires_lab' => false]);
        $faculty = User::factory()->create(['name' => 'Faculty A']);

        $student = Student::factory()->create(['batch_id' => $batch->id, 'course_id' => $course->id]);

        $update = DailyUpdate::create([
            'batch_id' => $batch->id,
            'subject_id' => $subject->id,
            'faculty_id' => $faculty->id,
            'title' => 'Today Menu Notes',
            'body' => 'Review table setting diagram.',
            'attachments' => [
                ['key' => 'daily-updates/1/notes.pdf', 'name' => 'notes.pdf', 'mime' => 'application/pdf', 'size' => 1024],
            ],
            'published_at' => now(),
        ]);

        DailyUpdate::create([
            'batch_id' => $otherBatch->id,
            'subject_id' => $subject->id,
            'faculty_id' => $faculty->id,
            'title' => 'Other Batch Note',
            'body' => 'Should not appear.',
            'attachments' => [],
            'published_at' => now(),
        ]);

        $token = $student->createToken('Phone', ['student', 'device:mobile'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/daily-updates')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Today Menu Notes')
            ->assertJsonPath('data.0.is_read', false);

        $this->withToken($token)
            ->postJson("/api/v1/daily-updates/{$update->id}/read")
            ->assertOk()
            ->assertJsonPath('data.daily_update_id', $update->id);

        $this->withToken($token)
            ->getJson('/api/v1/daily-updates')
            ->assertOk()
            ->assertJsonPath('data.0.is_read', true);
    }
}
