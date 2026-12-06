<?php

namespace Tests\Feature\Api\V1;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffPlacementPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_list_and_update_student_placement_status(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $token = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        $student = Student::factory()->create(['status' => 'active', 'name' => 'Vikram']);

        $this->withToken($token)
            ->getJson('/api/v1/staff/placement-portal')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Vikram');

        $this->withToken($token)
            ->putJson("/api/v1/staff/placement-portal/update/{$student->id}", [
                'placement_status' => 'Placed',
                'placement_designation' => 'Commis Chef',
                'current_employer' => 'Marriott',
            ])
            ->assertOk()
            ->assertJsonPath('data.placement_status', 'Placed');
    }
}
