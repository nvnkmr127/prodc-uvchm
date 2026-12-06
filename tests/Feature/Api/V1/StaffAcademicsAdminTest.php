<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffAcademicsAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_with_manage_courses_can_manage_courses_batches_and_subjects(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $manageCourses = Permission::firstOrCreate(['name' => 'manage courses', 'guard_name' => 'web']);

        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $staff->givePermissionTo($manageCourses);
        $token = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        $courseRes = $this->withToken($token)
            ->postJson('/api/v1/staff/courses', ['name' => 'Advanced Diploma', 'code' => 'ADHM'])
            ->assertCreated();

        $courseId = (int) $courseRes->json('data.id');

        $this->withToken($token)
            ->postJson('/api/v1/staff/batches', ['name' => 'ADHM-2026', 'course_id' => $courseId])
            ->assertCreated();

        $this->withToken($token)
            ->postJson('/api/v1/staff/subjects', ['name' => 'Culinary Arts', 'code' => 'CA101', 'requires_lab' => true])
            ->assertCreated();

        $this->withToken($token)->getJson('/api/v1/staff/courses')->assertOk()->assertJsonPath('data.0.code', 'ADHM');
        $this->withToken($token)->getJson('/api/v1/staff/batches')->assertOk()->assertJsonPath('data.0.name', 'ADHM-2026');
        $this->withToken($token)->getJson('/api/v1/staff/subjects')->assertOk()->assertJsonPath('data.0.code', 'CA101');
    }

    public function test_staff_without_permissions_receives_403(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $token = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/staff/courses')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/staff/classrooms')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/staff/lab-allocation')->assertForbidden();
    }
}
