<?php

namespace Tests\Feature\Api\V1;

use App\Models\OjtLogbook;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResumeBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_autofill_update_polish_once_and_render_pdf_to_r2(): void
    {
        Storage::fake('r2');
        config(['services.openrouter.key' => 'test-openrouter-key']);

        Http::fake([
            'https://openrouter.ai/*' => Http::response([
                'choices' => [
                    ['message' => ['content' => 'Hospitality graduate skilled in front office and guest relations.']],
                ],
            ], 200),
        ]);

        $student = Student::factory()->create(['name' => 'Priya Sharma']);

        OjtLogbook::create([
            'student_id' => $student->id,
            'hotel' => 'ITC Kakatiya',
            'department' => 'Front Office',
            'log_date' => '2026-11-15',
            'activities' => 'Check-in operations',
        ]);

        $token = $student->createToken('Phone', ['student'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/resume')
            ->assertOk()
            ->assertJsonPath('data.profile.full_name', 'Priya Sharma')
            ->assertJsonPath('data.profile.ojt_experience.0.hotel', 'ITC Kakatiya');

        $this->withToken($token)
            ->putJson('/api/v1/resume', [
                'profile' => ['full_name' => 'Priya Sharma', 'headline' => 'Front Office Trainee', 'skills' => ['Opera PMS', 'Guest Service']],
                'template_no' => 3,
            ])
            ->assertOk()
            ->assertJsonPath('data.template_no', 3);

        // Polish calls OpenRouter once and saves
        $this->withToken($token)
            ->postJson('/api/v1/resume/polish')
            ->assertOk()
            ->assertJsonPath('data.ai_summary', 'Hospitality graduate skilled in front office and guest relations.');

        // Second call uses saved summary without hitting OpenRouter again
        $this->withToken($token)->postJson('/api/v1/resume/polish')->assertOk();
        Http::assertSentCount(1);

        // Render PDF to R2
        $this->withToken($token)
            ->postJson('/api/v1/resume/render?template=3')
            ->assertOk()
            ->assertJsonPath('data.template_no', 3)
            ->assertJsonStructure(['data' => ['r2_key', 'url', 'expires_in']]);

        Storage::disk('r2')->assertExists("resumes/{$student->id}/resume-t3.pdf");
    }
}
