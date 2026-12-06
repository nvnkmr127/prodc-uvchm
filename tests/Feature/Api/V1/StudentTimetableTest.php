<?php

namespace Tests\Feature\Api\V1;

use App\Models\Batch;
use App\Models\Course;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TimeSlot;
use App\Models\Timetable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentTimetableTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_fetch_weekly_timetable(): void
    {
        $course = Course::create(['name' => 'HM', 'code' => 'HM']);
        $batch = Batch::create(['name' => 'HM-2026', 'course_id' => $course->id]);
        $subject = Subject::create(['name' => 'Food Production', 'code' => 'FP101']);
        $slot = TimeSlot::create(['start_time' => '09:00', 'end_time' => '10:00']);

        $student = Student::factory()->create(['batch_id' => $batch->id]);

        Timetable::create([
            'batch_id' => $batch->id,
            'subject_id' => $subject->id,
            'time_slot_id' => $slot->id,
            'schedule_date' => now('Asia/Kolkata')->format('Y-m-d'),
            'is_lab_session' => false,
        ]);

        $token = $student->createToken('Phone', ['student', 'device:mobile'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/timetable')
            ->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonCount(1, 'data.entries')
            ->assertJsonFragment(['subject' => 'Food Production']);
    }
}
