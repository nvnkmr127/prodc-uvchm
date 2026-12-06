<?php

namespace Tests\Feature\Api\V1;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffGlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_global_search_and_server_time(): void
    {
        $staff = User::factory()->create(['status' => 'active']);
        $token = $staff->createToken('staff', ['staff'])->plainTextToken;

        $student = Student::factory()->create([
            'name' => 'Aarav Sharma',
            'enrollment_number' => 'UVCHM2026999',
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/staff/global-search?q=Aarav')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
            ])
            ->assertJsonFragment([
                'id' => $student->id,
                'name' => 'Aarav Sharma',
            ]);

        $this->withToken($token)
            ->getJson('/api/v1/staff/search?q=a')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'students' => [],
                    'courses' => [],
                ],
            ]);

        $this->withToken($token)
            ->getJson('/api/v1/staff/server-time')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => ['timezone' => 'Asia/Kolkata'],
            ]);
    }
}
