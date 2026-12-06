<?php

namespace Tests\Feature\Api\V1;

use App\Models\Enquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StaffCalendarProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_follow_up_update_and_profile_endpoints(): void
    {
        $staff = User::factory()->create([
            'name' => 'Old Name',
            'email' => 'staff.cal@uvchm.test',
            'password' => Hash::make('secret123'),
            'status' => 'active',
        ]);
        $other = User::factory()->create(['status' => 'active']);
        $token = $staff->createToken('staff', ['staff'])->plainTextToken;

        $ownEnquiry = Enquiry::create([
            'student_name' => 'Ravi Kumar',
            'phone_number' => '9876543210',
            'status' => 'Follow-up',
            'assigned_to_user_id' => $staff->id,
            'next_follow_up_date' => now()->toDateString(),
        ]);

        $otherEnquiry = Enquiry::create([
            'student_name' => 'Sita Devi',
            'phone_number' => '9876543211',
            'status' => 'Follow-up',
            'assigned_to_user_id' => $other->id,
            'next_follow_up_date' => now()->toDateString(),
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/staff/calendar')
            ->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonFragment(['title' => 'Ravi Kumar'])
            ->assertJsonMissing(['title' => 'Sita Devi']);

        $newDate = now()->addDays(3)->toDateString();

        $this->withToken($token)
            ->postJson('/api/v1/staff/follow-up-calendar/update', [
                'id' => $ownEnquiry->id,
                'start' => $newDate,
            ])
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->withToken($token)
            ->postJson('/api/v1/staff/follow-up-calendar/update', [
                'id' => $otherEnquiry->id,
                'start' => $newDate,
            ])
            ->assertStatus(403);

        $this->withToken($token)
            ->patchJson('/api/v1/staff/profile', [
                'name' => 'New Name',
                'email' => 'staff.cal@uvchm.test',
            ])
            ->assertStatus(200)
            ->assertJson(['data' => ['name' => 'New Name']]);

        $this->withToken($token)
            ->deleteJson('/api/v1/staff/profile', [
                'password' => 'secret123',
            ])
            ->assertStatus(200)
            ->assertJson(['data' => ['deleted' => true]]);
    }
}
