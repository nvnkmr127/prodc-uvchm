<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_dashboard_stats_and_role_guards(): void
    {
        Role::firstOrCreate(['name' => 'faculty', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'college-admin', 'guard_name' => 'web']);

        $faculty = User::factory()->create(['status' => 'active']);
        $faculty->assignRole('faculty');
        $facultyToken = $faculty->createToken('staff', ['staff'])->plainTextToken;

        $this->withToken($facultyToken)
            ->getJson('/api/v1/staff/faculty/dashboard')
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->withToken($facultyToken)
            ->getJson('/api/v1/staff/dashboard/college-admin')
            ->assertStatus(403);

        $this->withToken($facultyToken)
            ->postJson('/api/v1/staff/dashboard/metrics', ['metrics' => ['navigation' => []]])
            ->assertStatus(200)
            ->assertJson(['success' => true, 'data' => ['recorded' => true]]);

        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('college-admin');
        $adminToken = $admin->createToken('staff', ['staff'])->plainTextToken;

        $this->withToken($adminToken)
            ->getJson('/api/v1/staff/dashboard/college-admin')
            ->assertStatus(200)
            ->assertJson(['success' => true]);
    }
}
