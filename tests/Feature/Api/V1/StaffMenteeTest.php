<?php

namespace Tests\Feature\Api\V1;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffMenteeTest extends TestCase
{
    use RefreshDatabase;

    public function test_mentor_can_list_mentees_log_notes_escalate_and_toggle_availability(): void
    {
        $mentor = User::factory()->create(['status' => 'active', 'is_available' => true]);
        $otherFaculty = User::factory()->create(['status' => 'active']);
        $mentee = Student::factory()->create(['mentor_id' => $mentor->id, 'status' => 'active']);
        $otherStudent = Student::factory()->create(['mentor_id' => $otherFaculty->id, 'status' => 'active']);

        $token = $mentor->createToken('staff', ['staff'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/staff/my-mentees')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonFragment(['id' => $mentee->id]);

        $this->withToken($token)
            ->getJson("/api/v1/staff/my-mentees/{$otherStudent->id}")
            ->assertStatus(403);

        $this->withToken($token)
            ->postJson("/api/v1/staff/my-mentees/{$mentee->id}/notes", [
                'notes' => 'Discussed exam preparation.',
                'outcome' => 'Positive',
            ])
            ->assertStatus(201);

        $this->withToken($token)
            ->postJson("/api/v1/staff/my-mentees/{$mentee->id}/escalate")
            ->assertStatus(200)
            ->assertJson(['data' => ['needs_escalation' => true]]);

        $this->withToken($token)
            ->postJson('/api/v1/staff/my-availability')
            ->assertStatus(200)
            ->assertJson(['data' => ['is_available' => false]]);
    }
}
