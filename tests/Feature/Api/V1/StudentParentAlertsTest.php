<?php

namespace Tests\Feature\Api\V1;

use App\Jobs\SendPush;
use App\Models\Attendance\ParentContact;
use App\Models\Student;
use App\Services\Push\StudentParentAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class StudentParentAlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_alerts_notify_student_and_active_parents_without_private_amounts(): void
    {
        Queue::fake();

        $student = Student::factory()->create(['name' => 'Ravi']);
        $activeParent = ParentContact::create([
            'student_id' => $student->id,
            'contact_type' => 'primary',
            'contact_name' => 'Father',
            'relationship' => 'father',
            'primary_phone' => '9876543210',
            'is_active' => true,
        ]);
        $inactiveParent = ParentContact::create([
            'student_id' => $student->id,
            'contact_type' => 'secondary',
            'contact_name' => 'Old Contact',
            'relationship' => 'other',
            'primary_phone' => '9111111111',
            'is_active' => false,
        ]);

        $alerts = app(StudentParentAlertService::class);
        $alerts->absentToday($student->id);
        $alerts->lowAttendance($student);
        $alerts->feeDue($student, '10 Dec 2026');
        $alerts->paymentRecorded($student, 'RCP-2026-99');

        $this->assertSame(4, DatabaseNotification::where('notifiable_type', Student::class)->where('notifiable_id', $student->id)->count());
        $this->assertSame(4, DatabaseNotification::where('notifiable_type', ParentContact::class)->where('notifiable_id', $activeParent->id)->count());
        $this->assertSame(0, DatabaseNotification::where('notifiable_type', ParentContact::class)->where('notifiable_id', $inactiveParent->id)->count());

        Queue::assertPushed(SendPush::class, 8);

        $allBodies = DatabaseNotification::pluck('data')->map(fn ($d) => (string) ($d['body'] ?? ''))->implode(' ');
        $this->assertStringNotContainsString('₹', $allBodies);
    }
}
