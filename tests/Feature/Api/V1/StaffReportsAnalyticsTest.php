<?php

namespace Tests\Feature\Api\V1;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffReportsAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_with_manage_reports_can_fetch_student_analytics_and_reports(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $manageReports = Permission::firstOrCreate(['name' => 'manage reports', 'guard_name' => 'web']);

        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $staff->givePermissionTo($manageReports);
        $token = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        Student::factory()->create(['status' => 'active', 'date_of_birth' => '2006-05-10']);

        $this->withToken($token)->getJson('/api/v1/staff/analytics/student')->assertOk()->assertJsonPath('data.active_students', 1);
        $this->withToken($token)->getJson('/api/v1/staff/reports/age')->assertOk()->assertJsonPath('data.18_to_21', 1);
        $this->withToken($token)->getJson('/api/v1/staff/reports/students')->assertOk()->assertJsonPath('data.0.status', 'active');
        $this->withToken($token)->getJson('/api/v1/staff/reports/admissions')->assertOk();
    }

    public function test_staff_without_manage_reports_receives_403(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $token = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/staff/reports/students')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/staff/analytics/student')->assertForbidden();
    }
}
