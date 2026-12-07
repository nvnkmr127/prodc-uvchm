<?php

namespace Tests\Feature\Api\V1;

use App\Jobs\GenerateLessonQuestions;
use App\Models\InterviewSession;
use App\Models\LearningCourse;
use App\Models\LearningLesson;
use App\Models\LearningModule;
use App\Models\LearningProgress;
use App\Models\LessonQuestion;
use App\Models\LessonTranscript;
use App\Models\Student;
use App\Models\User;
use App\Services\AiPracticeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class QuestionBankTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.openrouter.key' => 'test-key', 'services.openrouter.base_url' => 'https://ai.test/v1']);
    }

    public function test_admin_upload_stores_transcript_and_queues_generation(): void
    {
        Queue::fake();
        $lesson = $this->lesson();

        $this->withToken($this->staffToken('college-admin'))
            ->postJson("/api/v1/staff/learning/lessons/{$lesson->id}/transcript", [
                'text' => str_repeat('Always wash hands before handling food. ', 20),
                'source' => 'whisper',
            ])
            ->assertCreated()
            ->assertJsonPath('data.word_count', 120)
            ->assertJsonMissingPath('data.text');

        $this->assertDatabaseHas('lesson_transcripts', ['lesson_id' => $lesson->id, 'language' => 'en', 'source' => 'whisper']);
        Queue::assertPushed(GenerateLessonQuestions::class, fn ($job) => $job->lessonId === $lesson->id);
    }

    public function test_generation_keeps_valid_drafts_and_leaves_reviewed_questions_alone(): void
    {
        $lesson = $this->lesson();
        LessonTranscript::create(['lesson_id' => $lesson->id, 'language' => 'en', 'source' => 'manual', 'text' => 'Wash hands.']);
        $approved = $this->storedQuestion($lesson, 'approved');
        $oldDraft = $this->storedQuestion($lesson, 'draft');

        $json = json_encode(['questions' => [
            ['type' => 'mcq', 'question' => 'When wash hands?', 'options' => ['Before', 'Never'], 'answer' => 'Before', 'difficulty' => 'easy', 'topic_tags' => ['Hygiene']],
            ['type' => 'short', 'question' => 'Why wash hands?', 'answer' => 'To stop germs spreading.'],
            ['type' => 'mcq', 'question' => 'Answer not an option', 'options' => ['A', 'B'], 'answer' => 'C'],
            ['type' => 'essay', 'question' => 'Bad type', 'answer' => 'x'],
        ]]);
        Http::fake(['ai.test/*' => Http::response(['choices' => [['message' => ['content' => "```json\n{$json}\n```"]]]])]);

        $created = app(AiPracticeService::class)->generateQuestions($lesson);

        $this->assertSame(2, $created);
        $this->assertModelExists($approved);
        $this->assertModelMissing($oldDraft);
        $this->assertDatabaseHas('lesson_questions', ['question' => 'When wash hands?', 'status' => 'draft', 'generated_by' => 'ai', 'difficulty' => 'easy']);
        $this->assertSame(['hygiene'], LessonQuestion::where('question', 'When wash hands?')->first()->topic_tags);
    }

    public function test_admin_can_edit_then_approve_and_cannot_approve_broken_mcq(): void
    {
        $question = $this->storedQuestion($this->lesson(), 'draft');
        $token = $this->staffToken('college-admin');

        $this->withToken($token)
            ->putJson("/api/v1/staff/learning/questions/{$question->id}", ['answer' => 'Not an option'])
            ->assertOk();

        $this->withToken($token)
            ->postJson("/api/v1/staff/learning/questions/{$question->id}/approve")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'INVALID_QUESTION');

        $this->withToken($token)
            ->putJson("/api/v1/staff/learning/questions/{$question->id}", ['answer' => 'Before'])
            ->assertOk();

        $this->withToken($token)
            ->postJson("/api/v1/staff/learning/questions/{$question->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertNotNull($question->fresh()->reviewed_at);
    }

    public function test_admin_lists_drafts_and_can_reject(): void
    {
        $lesson = $this->lesson();
        $draft = $this->storedQuestion($lesson, 'draft');
        $this->storedQuestion($lesson, 'approved');
        $token = $this->staffToken('college-admin');

        $this->withToken($token)
            ->getJson('/api/v1/staff/learning/questions?status=draft')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $draft->id);

        $this->withToken($token)
            ->postJson("/api/v1/staff/learning/questions/{$draft->id}/reject")
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');
    }

    public function test_admin_written_question_is_saved_approved_and_validated(): void
    {
        $lesson = $this->lesson();
        $token = $this->staffToken('college-admin');

        $this->withToken($token)
            ->postJson("/api/v1/staff/learning/lessons/{$lesson->id}/questions", [
                'type' => 'mcq', 'question' => 'Ideal fridge temperature?', 'options' => ['1-4 °C', '10 °C'], 'answer' => '1-4 °C',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.generated_by', 'faculty');

        $this->withToken($token)
            ->postJson("/api/v1/staff/learning/lessons/{$lesson->id}/questions", [
                'type' => 'mcq', 'question' => 'Broken', 'options' => ['A', 'B'], 'answer' => 'C',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'INVALID_QUESTION');
    }

    public function test_interview_uses_bank_questions_and_marks_against_transcript(): void
    {
        $lesson = $this->lesson();
        $this->storedQuestion($lesson, 'approved');
        LessonTranscript::create(['lesson_id' => $lesson->id, 'language' => 'en', 'source' => 'manual', 'text' => 'Chill food at 1 to 4 degrees.']);

        $student = Student::factory()->create(['status' => 'active']);
        LearningProgress::create(['owner_type' => $student->getMorphClass(), 'owner_id' => $student->id, 'lesson_id' => $lesson->id, 'watched_seconds' => 600, 'completed_at' => now()]);
        $token = $student->createToken('Phone', ['student'])->plainTextToken;

        Http::fake(['ai.test/*' => Http::response(['choices' => [['message' => ['content' => 'Tell me about yourself.']]]])]);

        $id = $this->withToken($token)
            ->postJson('/api/v1/interviews', ['role' => 'Front Office', 'minutes' => 10])
            ->assertCreated()
            ->json('data.id');

        $this->withToken($token)->postJson("/api/v1/interviews/{$id}/answer", ['answer' => 'I love service.'])->assertOk();
        $this->withToken($token)->postJson("/api/v1/interviews/{$id}/finish")->assertOk();

        Http::assertSent(fn ($r) => str_contains(json_encode($r['messages']), 'model answer: Before'));
        Http::assertSent(fn ($r) => str_contains(json_encode($r['messages']), 'Chill food at 1 to 4 degrees.'));
    }

    public function test_faculty_cannot_manage_question_bank(): void
    {
        $question = $this->storedQuestion($this->lesson(), 'draft');

        $this->withToken($this->staffToken('faculty'))
            ->postJson("/api/v1/staff/learning/questions/{$question->id}/approve")
            ->assertForbidden();
    }

    public function test_placement_portal_shows_latest_finished_interview(): void
    {
        $student = Student::factory()->create(['status' => 'active']);
        InterviewSession::create(['student_id' => $student->id, 'role' => 'Housekeeping', 'minutes' => 10, 'status' => 'finished', 'summary' => 'Old', 'started_at' => now()->subDays(9), 'finished_at' => now()->subDays(9)]);
        InterviewSession::create(['student_id' => $student->id, 'role' => 'Front Office', 'minutes' => 10, 'status' => 'finished', 'summary' => 'Newest', 'started_at' => now()->subDay(), 'finished_at' => now()->subDay()]);
        InterviewSession::create(['student_id' => $student->id, 'role' => 'Bartending', 'minutes' => 10, 'status' => 'active', 'started_at' => now()]);

        $this->withToken($this->staffToken('staff'))
            ->getJson('/api/v1/staff/placement-portal')
            ->assertOk()
            ->assertJsonPath('data.0.id', $student->id)
            ->assertJsonPath('data.0.latest_interview.role', 'Front Office')
            ->assertJsonPath('data.0.latest_interview.summary', 'Newest');
    }

    private function staffToken(string $role): string
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole($role);

        return $user->createToken('staff', ['staff'])->plainTextToken;
    }

    private function lesson(): LearningLesson
    {
        $course = LearningCourse::create(['title' => 'Food Safety']);
        $module = LearningModule::create(['course_id' => $course->id, 'title' => 'Basics']);

        return LearningLesson::create(['module_id' => $module->id, 'title' => 'Kitchen hygiene']);
    }

    private function storedQuestion(LearningLesson $lesson, string $status): LessonQuestion
    {
        return LessonQuestion::create([
            'lesson_id' => $lesson->id,
            'type' => 'mcq',
            'question' => 'When should you wash hands?',
            'options' => ['Before', 'Never'],
            'answer' => 'Before',
            'topic_tags' => ['hygiene'],
            'status' => $status,
            'generated_by' => 'ai',
        ]);
    }
}
