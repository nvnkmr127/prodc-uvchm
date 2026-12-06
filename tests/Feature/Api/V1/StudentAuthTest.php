<?php

namespace Tests\Feature\Api\V1;

use App\Models\Student;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StudentAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        OtpService::clearTestingCodes();
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200)]);
    }

    public function test_student_can_login_with_student_mobile_and_fetch_me(): void
    {
        $student = Student::factory()->create([
            'enrollment_number' => 'UVCHM2026001',
            'student_mobile' => '9876543210',
            'father_mobile' => '9123456789',
        ]);

        $this->postJson('/api/v1/auth/student/request-otp', [
            'enrollment_number' => 'UVCHM2026001',
            'mobile' => '9876543210',
        ])->assertStatus(200)->assertJson(['success' => true, 'data' => ['sent' => true]]);

        $code = (string) OtpService::lastCodeFor("student:{$student->id}", 'student_login');

        $verify = $this->postJson('/api/v1/auth/student/verify-otp', [
            'enrollment_number' => 'UVCHM2026001',
            'otp' => $code,
            'device_id' => 'device-a',
            'device_name' => 'Pixel 8',
        ])->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => ['token', 'expires_at', 'student' => ['id', 'enrollment_number', 'name']],
            ]);

        $token = $verify->json('data.token');

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $student->id,
                    'enrollment_number' => 'UVCHM2026001',
                ],
            ]);
    }

    public function test_fathers_number_cannot_log_in_as_student(): void
    {
        Student::factory()->create([
            'enrollment_number' => 'UVCHM2026002',
            'student_mobile' => '9876543210',
            'father_mobile' => '9123456789',
        ]);

        $this->postJson('/api/v1/auth/student/request-otp', [
            'enrollment_number' => 'UVCHM2026002',
            'mobile' => '9123456789',
        ])->assertStatus(422)
            ->assertJson([
                'success' => false,
                'error' => ['code' => 'INVALID_CREDENTIALS'],
            ]);
    }

    public function test_new_device_login_revokes_previous_mobile_token_and_logout_revokes_current(): void
    {
        $student = Student::factory()->create([
            'enrollment_number' => 'UVCHM2026003',
            'student_mobile' => '9876543211',
        ]);

        $this->postJson('/api/v1/auth/student/request-otp', [
            'enrollment_number' => 'UVCHM2026003',
            'mobile' => '9876543211',
        ])->assertStatus(200);

        $code1 = (string) OtpService::lastCodeFor("student:{$student->id}", 'student_login');
        $token1 = $this->postJson('/api/v1/auth/student/verify-otp', [
            'enrollment_number' => 'UVCHM2026003',
            'otp' => $code1,
            'device_id' => 'device-a',
            'device_name' => 'Phone A',
        ])->json('data.token');

        $this->postJson('/api/v1/auth/student/request-otp', [
            'enrollment_number' => 'UVCHM2026003',
            'mobile' => '9876543211',
        ])->assertStatus(200);

        $code2 = (string) OtpService::lastCodeFor("student:{$student->id}", 'student_login');
        $token2 = $this->postJson('/api/v1/auth/student/verify-otp', [
            'enrollment_number' => 'UVCHM2026003',
            'otp' => $code2,
            'device_id' => 'device-b',
            'device_name' => 'Phone B',
        ])->json('data.token');

        $this->withToken($token1)->getJson('/api/v1/me')->assertStatus(401);
        $this->withToken($token2)->getJson('/api/v1/me')->assertStatus(200);

        $this->withToken($token2)->postJson('/api/v1/auth/logout', ['device_id' => 'device-b'])
            ->assertStatus(200);

        $this->app['auth']->forgetGuards();
        $this->withToken($token2)->getJson('/api/v1/me')->assertStatus(401);
    }
}
