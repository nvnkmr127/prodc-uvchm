<?php

namespace Tests\Feature\Api\V1;

use App\Models\InterviewSession;
use App\Models\OjtLogbook;
use App\Models\QuizAttempt;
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

        // 20 attendance (no records) + 20 fees (none) + 4 OJT (1 log) + 20 resume + 0 practice
        $this->withToken($token)
            ->getJson('/api/v1/readiness-score')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.score', 64)
            ->assertJsonPath('data.breakdown.resume.score', 20)
            ->assertJsonPath('data.breakdown.practice.score', 0)
            ->assertJsonPath('data.breakdown.practice.quiz_percentage', null);
    }

    public function test_practice_component_averages_quiz_and_interview_results(): void
    {
        $student = Student::factory()->create();

        QuizAttempt::create([
            'owner_type' => $student->getMorphClass(),
            'owner_id' => $student->id,
            'lesson_ids' => [],
            'score' => 6,
            'max_score' => 10,
            'submitted_at' => now(),
        ]);

        InterviewSession::create([
            'student_id' => $student->id,
            'role' => 'Front Office',
            'minutes' => 10,
            'status' => 'finished',
            'scores' => ['accuracy' => 4, 'clarity' => 4, 'professionalism' => 4, 'confidence' => 4],
            'started_at' => now(),
            'finished_at' => now(),
        ]);

        $token = $student->createToken('Phone', ['student'])->plainTextToken;

        // quiz 60%, interview 4/5 = 80% → 70% of 20 = 14
        $this->withToken($token)
            ->getJson('/api/v1/readiness-score')
            ->assertOk()
            ->assertJsonPath('data.breakdown.practice.quiz_percentage', 60)
            ->assertJsonPath('data.breakdown.practice.interview_percentage', 80)
            ->assertJsonPath('data.breakdown.practice.score', 14);
    }
}
