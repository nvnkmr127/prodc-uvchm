<?php

namespace Tests\Feature\Api\V1;

use App\Models\OjtLogbook;
use App\Models\Student;
use App\Models\StudentResume;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReadinessScoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_fetch_placement_readiness_score_breakdown(): void
    {
        $student = Student::factory()->create();

        OjtLogbook::create([
            'student_id' => $student->id,
            'hotel' => 'Novotel',
            'department' => 'F&B',
            'log_date' => '2026-12-01',
            'activities' => 'Banquet setup',
        ]);

        StudentResume::create([
            'student_id' => $student->id,
            'profile' => ['headline' => 'Trainee', 'skills' => ['Service']],
            'ai_summary' => 'Polished summary.',
            'ai_generated_at' => now(),
            'template_no' => 1,
            'r2_key' => "resumes/{$student->id}/resume-t1.pdf",
        ]);

        $token = $student->createToken('Phone', ['student'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/readiness-score')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.score', 80)
            ->assertJsonPath('data.breakdown.resume.score', 25);
    }
}
