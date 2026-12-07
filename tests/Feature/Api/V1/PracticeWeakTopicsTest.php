<?php

namespace Tests\Feature\Api\V1;

use App\Models\Batch;
use App\Models\Course;
use App\Models\LearningCourse;
use App\Models\LearningLesson;
use App\Models\LearningModule;
use App\Models\LessonQuestion;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PracticeWeakTopicsTest extends TestCase
{
    use RefreshDatabase;

    public function test_faculty_sees_batch_topics_sorted_weakest_first(): void
    {
        $batch = $this->batch('HM-2026');
        $otherBatch = $this->batch('HM-2025');
        $lesson = $this->lesson();

        $hygiene = $this->question($lesson, ['hygiene']);
        $service = $this->question($lesson, ['service']);

        $student = Student::factory()->create(['batch_id' => $batch->id, 'status' => 'active']);
        $this->answer($student, $hygiene, correct: [false, false, false, false, true]);
        $this->answer($student, $service, correct: [true, true, true, true, false]);

        $outsider = Student::factory()->create(['batch_id' => $otherBatch->id, 'status' => 'active']);
        $this->answer($outsider, $hygiene, correct: [true, true, true, true, true]);

        $this->withToken($this->facultyToken())
            ->getJson("/api/v1/staff/practice/batch/{$batch->id}/weak-topics")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.topics.0.topic', 'hygiene')
            ->assertJsonPath('data.topics.0.answers', 5)
            ->assertJsonPath('data.topics.0.accuracy', 20.0)
            ->assertJsonPath('data.topics.1.topic', 'service')
            ->assertJsonPath('data.topics.1.accuracy', 80.0)
            ->assertJsonPath('data.students_practised', 1);
    }

    public function test_topics_with_too_few_answers_are_left_out(): void
    {
        $batch = $this->batch('HM-2026');
        $question = $this->question($this->lesson(), ['plating']);
        $student = Student::factory()->create(['batch_id' => $batch->id, 'status' => 'active']);
        $this->answer($student, $question, correct: [false, false]);

        $this->withToken($this->facultyToken())
            ->getJson("/api/v1/staff/practice/batch/{$batch->id}/weak-topics")
            ->assertOk()
            ->assertJsonPath('data.topics', []);
    }

    public function test_student_token_is_rejected(): void
    {
        $batch = $this->batch('HM-2026');
        $student = Student::factory()->create(['batch_id' => $batch->id, 'status' => 'active']);
        $token = $student->createToken('student', ['student'])->plainTextToken;

        $this->withToken($token)
            ->getJson("/api/v1/staff/practice/batch/{$batch->id}/weak-topics")
            ->assertForbidden();
    }

    private function facultyToken(): string
    {
        Role::firstOrCreate(['name' => 'faculty', 'guard_name' => 'web']);
        $faculty = User::factory()->create(['status' => 'active']);
        $faculty->assignRole('faculty');

        return $faculty->createToken('staff', ['staff'])->plainTextToken;
    }

    private function batch(string $name): Batch
    {
        $course = Course::firstOrCreate(['code' => 'HM'], ['name' => 'HM']);

        return Batch::create(['name' => $name, 'course_id' => $course->id]);
    }

    private function lesson(): LearningLesson
    {
        $course = LearningCourse::create(['title' => 'Food Safety']);
        $module = LearningModule::create(['course_id' => $course->id, 'title' => 'Basics']);

        return LearningLesson::create(['module_id' => $module->id, 'title' => 'Kitchen hygiene']);
    }

    /** @param  array<int, string>  $tags */
    private function question(LearningLesson $lesson, array $tags): LessonQuestion
    {
        return LessonQuestion::create([
            'lesson_id' => $lesson->id,
            'type' => 'mcq',
            'question' => 'Q?',
            'options' => ['a', 'b'],
            'answer' => 'a',
            'topic_tags' => $tags,
            'status' => 'approved',
        ]);
    }

    /** @param  array<int, bool>  $correct  one submitted attempt per entry */
    private function answer(Student $student, LessonQuestion $question, array $correct): void
    {
        foreach ($correct as $isCorrect) {
            $attempt = QuizAttempt::create([
                'owner_type' => $student->getMorphClass(),
                'owner_id' => $student->id,
                'lesson_ids' => [$question->lesson_id],
                'score' => $isCorrect ? 1 : 0,
                'max_score' => 1,
                'submitted_at' => now(),
            ]);

            QuizAttemptAnswer::create([
                'quiz_attempt_id' => $attempt->id,
                'question_id' => $question->id,
                'response' => $isCorrect ? 'a' : 'b',
                'is_correct' => $isCorrect,
            ]);
        }
    }
}
