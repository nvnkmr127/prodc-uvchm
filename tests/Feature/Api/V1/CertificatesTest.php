<?php

namespace Tests\Feature\Api\V1;

use App\Jobs\SendPush;
use App\Models\Learner;
use App\Models\LearningCourse;
use App\Models\LearningEnrollment;
use App\Models\LearningLesson;
use App\Models\LearningModule;
use App\Models\Student;
use App\Models\StudentCertificate;
use App\Models\StudentResume;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CertificatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_completing_course_issues_certificate_updates_resume_and_verifies_publicly(): void
    {
        Queue::fake();
        Storage::fake('r2');

        $course = LearningCourse::create([
            'title' => 'Mixology Essentials',
            'price' => 1200,
            'validity_days' => 365,
            'is_published' => true,
        ]);
        $module = LearningModule::create(['course_id' => $course->id, 'title' => 'Bar Basics', 'position' => 1]);
        $lesson = LearningLesson::create([
            'module_id' => $module->id,
            'title' => 'Classic Cocktails',
            'type' => 'video',
            'position' => 1,
            'duration_seconds' => 120,
            'is_free_preview' => false,
        ]);

        $student = Student::factory()->create(['name' => 'Arjun Reddy']);
        LearningEnrollment::create([
            'owner_type' => $student->getMorphClass(),
            'owner_id' => $student->id,
            'course_id' => $course->id,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addDays(30),
        ]);

        $token = $student->createToken('Phone', ['student'])->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/v1/lessons/{$lesson->id}/progress", [
                'watched_seconds' => 120,
                'completed' => true,
            ])
            ->assertOk();

        $cert = StudentCertificate::firstOrFail();
        $this->assertSame('student', $cert->kind);
        Storage::disk('r2')->assertExists((string) $cert->r2_key);
        Queue::assertPushed(SendPush::class);

        $resume = StudentResume::where('student_id', $student->id)->firstOrFail();
        $this->assertContains('Mixology Essentials', $resume->profile['certificates'] ?? []);

        $this->withToken($token)
            ->getJson('/api/v1/certificates')
            ->assertOk()
            ->assertJsonPath('data.0.verify_code', $cert->verify_code);

        $this->get("/verify/{$cert->verify_code}")
            ->assertOk()
            ->assertSee('Arjun Reddy')
            ->assertSee('Mixology Essentials');
    }

    public function test_online_learner_certificate_uses_online_wording(): void
    {
        Queue::fake();
        Storage::fake('r2');

        $course = LearningCourse::create([
            'title' => 'Barista Skills',
            'price' => 999,
            'validity_days' => 180,
            'is_published' => true,
        ]);
        $module = LearningModule::create(['course_id' => $course->id, 'title' => 'Espresso', 'position' => 1]);
        $lesson = LearningLesson::create([
            'module_id' => $module->id,
            'title' => 'Extraction',
            'type' => 'video',
            'position' => 1,
            'duration_seconds' => 60,
        ]);

        $learner = Learner::create(['name' => 'Meera Nair', 'mobile' => '9876540000', 'is_active' => true]);
        LearningEnrollment::create([
            'owner_type' => $learner->getMorphClass(),
            'owner_id' => $learner->id,
            'course_id' => $course->id,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addDays(30),
        ]);

        $token = $learner->createToken('Phone', ['learner'])->plainTextToken;
        $this->withToken($token)
            ->postJson("/api/v1/lessons/{$lesson->id}/progress", ['watched_seconds' => 60, 'completed' => true])
            ->assertOk();

        $cert = StudentCertificate::firstOrFail();
        $this->assertSame('online', $cert->kind);

        $this->get("/verify/{$cert->verify_code}")
            ->assertOk()
            ->assertSee('Online course completion');
    }
}
