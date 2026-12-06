<?php

namespace Tests\Feature\Api\V1;

use App\Models\Attendance\ParentContact;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_fetch_id_card_and_submit_update_request(): void
    {
        $student = Student::factory()->create([
            'enrollment_number' => 'UVCHM2026501',
            'name' => 'Kiran Kumar',
        ]);
        $token = $student->createToken('Phone', ['student', 'device:mobile'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/me/id-card')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'student_id' => $student->id,
                    'enrollment_number' => 'UVCHM2026501',
                    'name' => 'Kiran Kumar',
                ],
            ])
            ->assertJsonStructure(['data' => ['qr_payload']]);

        $this->withToken($token)
            ->postJson('/api/v1/me/update-request', [
                'field_group' => 'address',
                'address' => '12-34 MG Road, Vijayawada, AP',
            ])
            ->assertStatus(201)
            ->assertJson([
                'success' => true,
                'data' => ['status' => 'pending'],
            ]);

        $this->assertDatabaseHas('student_profile_requests', [
            'student_id' => $student->id,
            'field_group' => 'address',
            'status' => 'pending',
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/me/update-requests')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    public function test_parent_can_view_child_id_card_but_cannot_submit_update_request(): void
    {
        $child = Student::factory()->create(['father_mobile' => '9876543210']);
        $contact = ParentContact::create([
            'student_id' => $child->id,
            'contact_type' => 'primary',
            'contact_name' => 'Parent',
            'relationship' => 'father',
            'primary_phone' => '9876543210',
            'is_active' => true,
        ]);
        $token = $contact->createToken('Parent', ['parent'])->plainTextToken;

        $this->withToken($token)
            ->withHeader('X-Student-Id', (string) $child->id)
            ->getJson('/api/v1/parent/me/id-card')
            ->assertStatus(200)
            ->assertJson(['data' => ['student_id' => $child->id]]);

        $this->withToken($token)
            ->postJson('/api/v1/me/update-request', [
                'field_group' => 'address',
                'address' => '12-34 MG Road, Vijayawada, AP',
            ])
            ->assertStatus(403);
    }
}
