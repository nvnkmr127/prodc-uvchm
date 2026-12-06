<?php

namespace Tests\Feature\Api\V1;

use App\Models\Learner;
use App\Models\LearningCourse;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LearnersAndCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_catalog_admin_learner_creation_unlock_and_learner_otp_login(): void
    {
        Queue::fake();
        OtpService::clearTestingCodes();
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);

        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('super-admin');
        $adminToken = $admin->createToken('StaffApp', ['staff'])->plainTextToken;

        $course = LearningCourse::create([
            'title' => 'Bartending Pro',
            'slug' => 'bartending-pro',
            'price' => 2499,
            'validity_days' => 365,
            'is_published' => true,
        ]);

        // Public catalog (no auth)
        $this->getJson('/api/v1/catalog')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Bartending Pro');

        $this->getJson("/api/v1/catalog/{$course->id}")
            ->assertOk()
            ->assertJsonPath('data.slug', 'bartending-pro');

        // Admin creates learner
        $learnerRes = $this->withToken($adminToken)
            ->postJson('/api/v1/staff/learners', [
                'name' => 'Online Learner',
                'mobile' => '9876500001',
                'email' => 'learner@example.com',
            ])
            ->assertCreated();

        $learnerId = (int) $learnerRes->json('data.id');

        // Unlock requires payment_reference
        $this->withToken($adminToken)
            ->postJson('/api/v1/staff/learning/unlock', [
                'owner_type' => 'learner',
                'owner_id' => $learnerId,
                'course_id' => $course->id,
            ])
            ->assertStatus(422);

        $this->withToken($adminToken)
            ->postJson('/api/v1/staff/learning/unlock', [
                'owner_type' => 'learner',
                'owner_id' => $learnerId,
                'course_id' => $course->id,
                'payment_reference' => 'UPI-123456',
            ])
            ->assertCreated();

        // Learner OTP login
        $this->postJson('/api/v1/auth/learner/request-otp', ['mobile' => '9876500001'])->assertOk();
        $code = OtpService::lastCodeFor("learner:{$learnerId}", 'learner_login');
        $this->assertNotNull($code);

        $verifyRes = $this->postJson('/api/v1/auth/learner/verify-otp', [
            'mobile' => '9876500001',
            'otp' => $code,
            'device_id' => 'dev-1',
            'device_name' => 'Pixel',
        ])->assertOk();

        $learnerToken = (string) $verifyRes->json('data.token');

        // Learner can access /learner/me and /courses, but NOT student-only /attendance/summary
        $this->withToken($learnerToken)->getJson('/api/v1/learner/me')->assertOk();
        $this->withToken($learnerToken)
            ->getJson('/api/v1/courses')
            ->assertOk()
            ->assertJsonPath('data.0.is_enrolled', true);
        $this->withToken($learnerToken)->getJson('/api/v1/attendance/summary')->assertForbidden();
    }
}
