<?php

namespace Tests\Feature\Api\V1;

use App\Jobs\SendPush;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffLeaveTest extends TestCase
{
    use RefreshDatabase;

    public function test_faculty_can_apply_for_leave_and_hr_can_approve(): void
    {
        Queue::fake();

        Role::firstOrCreate(['name' => 'faculty', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'manage hr', 'guard_name' => 'web']);

        $faculty = User::factory()->create(['status' => 'active']);
        $faculty->assignRole('faculty');

        $hr = User::factory()->create(['status' => 'active']);
        $hr->givePermissionTo('manage hr');

        $leaveType = LeaveType::create(['name' => 'Casual Leave', 'days_allowed' => 12]);
        LeaveBalance::create([
            'user_id' => $faculty->id,
            'leave_type_id' => $leaveType->id,
            'year' => (int) date('Y'),
            'total_days' => 12,
            'used_days' => 0,
            'remaining_days' => 12,
        ]);

        $facultyToken = $faculty->createToken('staff', ['staff'])->plainTextToken;
        $hrToken = $hr->createToken('staff', ['staff'])->plainTextToken;

        $apply = $this->withToken($facultyToken)
            ->postJson('/api/v1/staff/faculty/my-leave', [
                'leave_type_id' => $leaveType->id,
                'start_date' => now()->addDay()->format('Y-m-d'),
                'end_date' => now()->addDays(2)->format('Y-m-d'),
                'reason' => 'Family function',
            ])
            ->assertStatus(201);

        $appId = $apply->json('data.id');

        $this->withToken($facultyToken)
            ->getJson('/api/v1/staff/faculty/my-leave')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.applications');

        // Non-HR cannot list or approve
        $this->withToken($facultyToken)
            ->getJson('/api/v1/staff/leave-applications')
            ->assertStatus(403);

        // HR approves and deducts 2 days
        $this->withToken($hrToken)
            ->postJson("/api/v1/staff/leave-applications/{$appId}/update-status", [
                'status' => 'Approved',
            ])
            ->assertStatus(200)
            ->assertJson(['data' => ['status' => 'Approved']]);

        $this->assertDatabaseHas('leave_balances', [
            'user_id' => $faculty->id,
            'leave_type_id' => $leaveType->id,
            'remaining_days' => 10,
        ]);

        Queue::assertPushed(SendPush::class, 2);
    }
}
