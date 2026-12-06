<?php

namespace Tests\Feature;

use App\Jobs\SendPush;
use App\Models\Attendance;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TimeSlot;
use App\Models\Timetable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class FacultyAlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_faculty_missing_attendance_alert_fires_after_15_minutes(): void
    {
        Queue::fake();
        Cache::flush();

        $now = now('Asia/Kolkata')->setTime(10, 20);
        $this->travelTo($now);

        $faculty = User::factory()->create(['status' => 'active']);
        $course = Course::create(['name' => 'HM', 'code' => 'HM']);
        $batch = Batch::create(['name' => 'HM-2026', 'course_id' => $course->id]);
        $subject = Subject::create(['name' => 'Housekeeping', 'code' => 'HK101']);
        $slot = TimeSlot::create(['start_time' => '09:00', 'end_time' => '10:00']);

        Timetable::create([
            'batch_id' => $batch->id,
            'subject_id' => $subject->id,
            'user_id' => $faculty->id,
            'time_slot_id' => $slot->id,
            'schedule_date' => $now->format('Y-m-d'),
        ]);

        $this->artisan('attendance:faculty-missing-alerts')->assertSuccessful();
        $this->artisan('attendance:faculty-missing-alerts')->assertSuccessful(); // deduplicated

        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => User::class,
            'notifiable_id' => $faculty->id,
            'type' => 'attendance_not_marked',
        ]);
        Queue::assertPushed(SendPush::class, 1);
    }

    public function test_mentee_absent_streak_alert_fires_on_three_absences(): void
    {
        Queue::fake();
        Cache::flush();

        $mentor = User::factory()->create(['status' => 'active']);
        $student = Student::factory()->create(['mentor_id' => $mentor->id, 'status' => 'active']);

        for ($i = 0; $i < 3; $i++) {
            Attendance::create([
                'student_id' => $student->id,
                'attendance_date' => now('Asia/Kolkata')->subDays($i)->format('Y-m-d'),
                'status' => 'absent',
            ]);
        }

        $this->artisan('mentors:absent-streak-alerts')->assertSuccessful();

        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => User::class,
            'notifiable_id' => $mentor->id,
            'type' => 'mentee_absent_streak',
        ]);
        Queue::assertPushed(SendPush::class, 1);
    }
}
