<?php

namespace Tests\Feature\Api\V1;

use App\Models\Admission;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffAdmissionsEnquiriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_with_manage_admissions_can_manage_enquiries_admissions_and_visitors(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $perm = Permission::firstOrCreate(['name' => 'manage admissions', 'guard_name' => 'web']);

        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $staff->givePermissionTo($perm);
        $token = $staff->createToken('StaffApp', ['staff', 'device:mobile'])->plainTextToken;

        $course = Course::create(['name' => 'DHM', 'code' => 'DHM']);

        $enquiryRes = $this->withToken($token)
            ->postJson('/api/v1/staff/enquiries', [
                'student_name' => 'Kiran Kumar',
                'phone_number' => '9876543210',
                'course_id' => $course->id,
                'source' => 'Walk-in',
            ])
            ->assertCreated()
            ->assertJsonPath('data.student_name', 'Kiran Kumar');

        $enquiryId = (int) $enquiryRes->json('data.id');

        $this->withToken($token)
            ->getJson('/api/v1/staff/enquiries/check-mobile?phone=9876543210')
            ->assertOk()
            ->assertJsonPath('data.duplicate', true);

        $this->withToken($token)
            ->postJson("/api/v1/staff/enquiries/{$enquiryId}/quick-update", [
                'field' => 'status',
                'value' => 'Interested',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'Interested');

        $admission = Admission::create([
            'enquiry_id' => $enquiryId,
            'course_id' => $course->id,
            'full_name' => 'Kiran Kumar',
            'phone_number' => '9876543210',
            'status' => 'pending',
        ]);

        $this->withToken($token)
            ->postJson("/api/v1/staff/admissions/{$admission->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->withToken($token)
            ->postJson('/api/v1/staff/visitors', [
                'visitor_name' => 'Raju',
                'phone_number' => '9988776655',
                'purpose_of_visit' => 'Campus tour',
                'check_in_time' => now()->toDateTimeString(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.visitor_name', 'Raju');
    }

    public function test_staff_without_manage_admissions_receives_403(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $token = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/staff/enquiries')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/staff/admissions')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/staff/visitors')->assertForbidden();
    }
}
