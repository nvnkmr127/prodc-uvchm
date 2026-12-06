<?php

namespace Tests\Feature\Api\V1;

use App\Jobs\SendPush;
use App\Models\Student;
use App\Models\User;
use App\Services\StudentProfileRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class StaffApprovalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_approvals_inbox_and_profile_request_decision_send_pushes(): void
    {
        Queue::fake();

        Permission::firstOrCreate(['name' => 'manage students', 'guard_name' => 'web']);
        $admin = User::factory()->create(['status' => 'active']);
        $admin->givePermissionTo('manage students');

        $student = Student::factory()->create();
        $requestId = app(StudentProfileRequestService::class)->submit($student, 'address', [
            'address' => '99 New Campus Road, Vijayawada',
        ]);

        // Approver received push on submission
        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => User::class,
            'notifiable_id' => $admin->id,
            'type' => 'profile_request_submitted',
        ]);

        $token = $admin->createToken('staff', ['staff'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/staff/approvals')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.profile_requests');

        $this->withToken($token)
            ->postJson("/api/v1/staff/approvals/profile-requests/{$requestId}", [
                'action' => 'approve',
            ])
            ->assertStatus(200)
            ->assertJson(['data' => ['status' => 'approved']]);

        // Student received push on decision
        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => Student::class,
            'notifiable_id' => $student->id,
            'type' => 'profile_request_reviewed',
        ]);

        Queue::assertPushed(SendPush::class, 2);
    }
}
