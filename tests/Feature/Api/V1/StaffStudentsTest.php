<?php

namespace Tests\Feature\Api\V1;

use App\Models\Batch;
use App\Models\Course;
use App\Models\MentorGroup;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffStudentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_with_manage_students_can_crud_students_and_mentor_allocations(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $perm = Permission::firstOrCreate(['name' => 'manage students', 'guard_name' => 'web']);

        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $staff->givePermissionTo($perm);
        $token = $staff->createToken('StaffApp', ['staff', 'device:mobile'])->plainTextToken;

        $course = Course::create(['name' => 'DHM', 'code' => 'DHM']);
        $batch = Batch::create(['name' => 'DHM-2026', 'course_id' => $course->id]);

        $studentRes = $this->withToken($token)
            ->postJson('/api/v1/staff/students', [
                'name' => 'Ananya Rao',
                'student_mobile' => '9876543211',
                'course_id' => $course->id,
                'batch_id' => $batch->id,
                'enrollment_number' => 'DHM-2026-001',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Ananya Rao');

        $studentId = (int) $studentRes->json('data.id');

        $this->withToken($token)
            ->getJson('/api/v1/staff/students?search=Ananya')
            ->assertOk()
            ->assertJsonPath('data.0.id', $studentId);

        $this->withToken($token)
            ->patchJson("/api/v1/staff/students/{$studentId}/status", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->withToken($token)
            ->postJson("/api/v1/staff/students/{$studentId}/reactivate")
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $groupRes = $this->withToken($token)
            ->postJson('/api/v1/staff/mentor-groups', [
                'name' => 'Group Alpha',
                'faculty_id' => $staff->id,
            ])
            ->assertCreated();

        $groupId = (int) $groupRes->json('data.id');

        $this->withToken($token)
            ->postJson('/api/v1/staff/mentor-allocations/assign-group', [
                'student_ids' => [$studentId],
                'mentor_group_id' => $groupId,
            ])
            ->assertOk()
            ->assertJsonPath('data.updated', 1);

        $student = Student::findOrFail($studentId);
        $this->assertSame($groupId, $student->mentor_group_id);
        $this->assertInstanceOf(MentorGroup::class, $student->mentorGroup);
    }

    public function test_staff_without_manage_students_receives_403(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $token = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/staff/students')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/staff/mentor-allocations')->assertForbidden();
    }
}
