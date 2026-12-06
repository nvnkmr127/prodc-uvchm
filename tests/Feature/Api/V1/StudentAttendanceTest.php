<?php

namespace Tests\Feature\Api\V1;

use App\Models\Attendance;
use App\Models\Attendance\ParentContact;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentAttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_and_parent_can_read_attendance_summary_and_monthly(): void
    {
        $student = Student::factory()->create(['father_mobile' => '9876543210']);
        $contact = ParentContact::create([
            'student_id' => $student->id,
            'contact_type' => 'primary',
            'contact_name' => 'Parent',
            'relationship' => 'father',
            'primary_phone' => '9876543210',
            'is_active' => true,
        ]);

        Attendance::create([
            'student_id' => $student->id,
            'attendance_date' => now()->format('Y-m-d'),
            'status' => 'present',
        ]);
        Attendance::create([
            'student_id' => $student->id,
            'attendance_date' => now()->subDay()->format('Y-m-d'),
            'status' => 'absent',
        ]);

        $studentToken = $student->createToken('Phone', ['student', 'device:mobile'])->plainTextToken;
        $this->withToken($studentToken)
            ->getJson('/api/v1/attendance/summary')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'student_id' => $student->id,
                    'total_classes' => 2,
                    'present_classes' => 1,
                    'absent_classes' => 1,
                    'percentage' => 50,
                ],
            ]);

        $this->withToken($studentToken)
            ->getJson('/api/v1/attendance?month='.now()->format('Y-m'))
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => ['total_records' => 2],
            ]);

        $parentToken = $contact->createToken('Parent', ['parent'])->plainTextToken;
        $this->withToken($parentToken)
            ->withHeader('X-Student-Id', (string) $student->id)
            ->getJson('/api/v1/parent/attendance/summary')
            ->assertStatus(200)
            ->assertJson(['data' => ['percentage' => 50]]);
    }
}
