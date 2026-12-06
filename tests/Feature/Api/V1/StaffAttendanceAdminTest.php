<?php

namespace Tests\Feature\Api\V1;

use App\Models\Attendance;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffAttendanceAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_with_manage_attendance_can_read_update_and_delete_daily_attendance(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $manageAtt = Permission::firstOrCreate(['name' => 'manage attendance', 'guard_name' => 'web']);

        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $staff->givePermissionTo($manageAtt);
        $token = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        $student = Student::factory()->create(['status' => 'active']);
        $att = Attendance::create([
            'student_id' => $student->id,
            'attendance_date' => now('Asia/Kolkata')->toDateString(),
            'status' => 'absent',
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/staff/daily-attendance')
            ->assertOk()
            ->assertJsonPath('data.0.id', $att->id);

        $this->withToken($token)
            ->putJson("/api/v1/staff/daily-attendance/{$att->id}", ['status' => 'present'])
            ->assertOk()
            ->assertJsonPath('data.status', 'present');

        $this->withToken($token)
            ->deleteJson("/api/v1/staff/daily-attendance/{$att->id}")
            ->assertOk();
    }

    public function test_staff_without_manage_attendance_receives_403(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $token = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/staff/daily-attendance')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/staff/reports/attendance')->assertForbidden();
    }
}
