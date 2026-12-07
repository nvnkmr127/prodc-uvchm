<?php

namespace App\Services;

use App\Jobs\GenerateLessonQuestions;
use App\Models\InterviewSession;
use App\Models\InterviewTurn;
use App\Models\LearningLesson;
use App\Models\LearningProgress;
use App\Models\LessonQuestion;
use App\Models\LessonTranscript;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class AiPracticeService
{
    private const QUIZ_SIZE = 10;

    private const INTERVIEW_LIMIT_PER_MONTH = 4;

    private const WEAK_TOPIC_MIN_ANSWERS = 5;

    private const WEAK_TOPIC_LIMIT = 10;

    private const TRANSCRIPT_PROMPT_CHARS = 24000;

    private const INTERVIEW_BANK_QUESTIONS = 8;

    private const INTERVIEW_TRANSCRIPT_CHARS = 8000;

    public function buildQuiz(Model $owner): QuizAttempt
    {
        $watchedLessonIds = $this->watchedLessonIds($owner);

        if ($watchedLessonIds->isEmpty()) {
            throw new RuntimeException('Watch at least one lesson before taking a quiz.');
        }

        $questions = $this->pickQuestions($owner, $watchedLessonIds);

        if ($questions->isEmpty()) {
            throw new RuntimeException('No approved questions available for your watched lessons.');
        }

        $attempt = QuizAttempt::create([
            'owner_type' => $owner->getMorphClass(),
            'owner_id' => $owner->getKey(),
            'lesson_ids' => $watchedLessonIds->values()->all(),
            'max_score' => $questions->count(),
        ]);

        foreach ($questions as $q) {
            QuizAttemptAnswer::create([
                'quiz_attempt_id' => $attempt->id,
                'question_id' => $q->id,
            ]);
        }

        return $attempt->load('answers.question');
    }

    /**
     * @param  array<int, string|null>  $responses  question_id => response
     */
    public function submitQuiz(QuizAttempt $attempt, array $responses): QuizAttempt
    {
        if ($attempt->submitted_at !== null) {
            throw new RuntimeException('Quiz already submitted.');
        }

        $score = 0;

        foreach ($attempt->answers()->with('question')->get() as $answer) {
            $response = $responses[$answer->question_id] ?? null;
            $answer->response = $response;

            if ($answer->question->type === 'mcq') {
                $answer->is_correct = $response !== null
                    && strtolower(trim((string) $response)) === strtolower(trim($answer->question->answer));
                $answer->ai_score = $answer->is_correct ? 1 : 0;
            } else {
                $grading = $this->gradeShortAnswer($answer->question, (string) $response);
                $answer->ai_score = $grading['score'];
                $answer->ai_feedback = $grading['feedback'];
                $answer->is_correct = $grading['score'] >= 3;
            }

            if ($answer->is_correct) {
                $score++;
            }

            $answer->save();
        }

        $attempt->update(['score' => $score, 'submitted_at' => now()]);

        return $attempt->fresh()->load('answers.question');
    }

    public function startInterview(Student $student, string $role, int $minutes): InterviewSession
    {
        $thisMonth = now()->startOfMonth();
        $count = InterviewSession::where('student_id', $student->id)
            ->where('created_at', '>=', $thisMonth)
            ->count();

        if ($count >= self::INTERVIEW_LIMIT_PER_MONTH) {
            throw new RuntimeException('Monthly interview limit reached ('.self::INTERVIEW_LIMIT_PER_MONTH.').');
        }

        $watchedLessonIds = $this->watchedLessonIds($student);

        $session = InterviewSession::create([
            'student_id' => $student->id,
            'role' => $role,
            'minutes' => $minutes,
            'lesson_ids' => $watchedLessonIds->values()->all(),
            'status' => 'active',
            'model' => (string) config('services.openrouter.model'),
            'started_at' => now(),
        ]);

        $firstQuestion = $this->generateInterviewQuestion($session, null);

        InterviewTurn::create([
            'interview_session_id' => $session->id,
            'position' => 1,
            'question' => $firstQuestion,
        ]);

        return $session->load('turns');
    }

    public function answerInterview(InterviewSession $session, string $answer): InterviewTurn
    {
        if ($session->status !== 'active') {
            throw new RuntimeException('Interview is not active.');
        }

        $currentTurn = $session->turns()->whereNull('answer')->orderBy('position')->first();

        if (! $currentTurn) {
            throw new RuntimeException('No pending question.');
        }

        $currentTurn->update(['answer' => $answer]);

        $nextQuestion = $this->generateInterviewQuestion($session, $answer);

        $nextTurn = InterviewTurn::create([
            'interview_session_id' => $session->id,
            'position' => $currentTurn->position + 1,
            'question' => $nextQuestion,
        ]);

        return $nextTurn;
    }

    public function finishInterview(InterviewSession $session): InterviewSession
    {
        if ($session->status !== 'active') {
            throw new RuntimeException('Interview is not active.');
        }

        $turns = $session->turns()->whereNotNull('answer')->get();
        $scoring = $this->scoreInterview($session, $turns);

        $session->update([
            'status' => 'finished',
            'scores' => $scoring['scores'],
            'summary' => $scoring['summary'],
            'tokens_used' => $session->tokens_used + $scoring['tokens'],
            'finished_at' => now(),
        ]);

        foreach ($scoring['turn_feedback'] as $turnId => $fb) {
            InterviewTurn::where('id', $turnId)->update([
                'feedback' => $fb['feedback'],
                'score' => $fb['score'],
            ]);
        }

        return $session->fresh()->load('turns');
    }

    /**
     * @return array{quizzes_taken: int, avg_quiz_score: float, interviews_done: int, interviews_this_month: int, avg_interview_score: float|null}
     */
    public function summary(Model $owner): array
    {
        $quizzes = QuizAttempt::where('owner_type', $owner->getMorphClass())
            ->where('owner_id', $owner->getKey())
            ->whereNotNull('submitted_at');

        $quizCount = $quizzes->count();
        $avgQuiz = $quizCount > 0
            ? round($quizzes->selectRaw('AVG(score * 100.0 / NULLIF(max_score, 0)) as avg')->value('avg') ?? 0, 1)
            : 0;

        $interviewBase = InterviewSession::where('student_id', $owner->getKey())
            ->where('status', 'finished');

        $interviewCount = (clone $interviewBase)->count();
        $interviewsThisMonth = InterviewSession::where('student_id', $owner->getKey())
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();

        $avgInterview = $interviewCount > 0
            ? round((clone $interviewBase)->get()->avg(fn ($s) => collect($s->scores ?? [])->avg()) ?? 0, 1)
            : null;

        return [
            'quizzes_taken' => $quizCount,
            'avg_quiz_score' => $avgQuiz,
            'interviews_done' => $interviewCount,
            'interviews_this_month' => $interviewsThisMonth,
            'interviews_remaining' => max(0, self::INTERVIEW_LIMIT_PER_MONTH - $interviewsThisMonth),
            'avg_interview_score' => $avgInterview,
        ];
    }

    /**
     * @return array{students_practised: int, topics: array<int, array{topic: string, answers: int, correct: int, accuracy: float}>}
     */
    public function batchWeakTopics(int $batchId): array
    {
        // Raw table, not Student: its global scope hides batches outside the selected academic year.
        $studentIds = DB::table('students')->where('batch_id', $batchId)->select('id');

        // ponytail: aggregates in PHP; move to SQL JSON_TABLE if a batch's answers reach 100k+.
        $rows = DB::table('quiz_attempt_answers')
            ->join('quiz_attempts', 'quiz_attempts.id', '=', 'quiz_attempt_answers.quiz_attempt_id')
            ->join('lesson_questions', 'lesson_questions.id', '=', 'quiz_attempt_answers.question_id')
            ->where('quiz_attempts.owner_type', (new Student)->getMorphClass())
            ->whereIn('quiz_attempts.owner_id', $studentIds)
            ->whereNotNull('quiz_attempts.submitted_at')
            ->get(['quiz_attempts.owner_id', 'lesson_questions.topic_tags', 'quiz_attempt_answers.is_correct']);

        $topics = [];
        foreach ($rows as $row) {
            foreach (json_decode((string) $row->topic_tags, true) ?: [] as $tag) {
                $topics[$tag]['answers'] = ($topics[$tag]['answers'] ?? 0) + 1;
                $topics[$tag]['correct'] = ($topics[$tag]['correct'] ?? 0) + ($row->is_correct ? 1 : 0);
            }
        }

        $ranked = collect($topics)
            ->filter(fn ($t) => $t['answers'] >= self::WEAK_TOPIC_MIN_ANSWERS)
            ->map(fn ($t, $tag) => [
                'topic' => (string) $tag,
                'answers' => $t['answers'],
                'correct' => $t['correct'],
                'accuracy' => round($t['correct'] * 100 / $t['answers'], 1),
            ])
            ->sortBy('accuracy')
            ->take(self::WEAK_TOPIC_LIMIT)
            ->values()
            ->all();

        return [
            'students_practised' => $rows->pluck('owner_id')->unique()->count(),
            'topics' => $ranked,
        ];
    }

    /**
     * @param  array<int, array{start: float, end: float, text: string}>|null  $segments
     */
    public function saveTranscript(LearningLesson $lesson, string $text, string $source, ?array $segments, ?int $uploadedBy): LessonTranscript
    {
        $transcript = LessonTranscript::updateOrCreate(
            ['lesson_id' => $lesson->id, 'language' => 'en'],
            [
                'text' => $text,
                'source' => $source,
                'segments' => $segments,
                'word_count' => str_word_count($text),
                'uploaded_by' => $uploadedBy,
            ],
        );

        GenerateLessonQuestions::dispatch($lesson->id);

        return $transcript;
    }

    /**
     * Replaces the lesson's unreviewed AI drafts; approved and rejected questions are kept.
     */
    public function generateQuestions(LearningLesson $lesson): int
    {
        $transcript = LessonTranscript::where('lesson_id', $lesson->id)->where('language', 'en')->first();

        if (! $transcript) {
            return 0;
        }

        // ponytail: first 24k chars only; chunk the transcript if lessons outgrow the model's context.
        $text = mb_substr($transcript->text, 0, self::TRANSCRIPT_PROMPT_CHARS);

        $result = $this->chat([
            ['role' => 'system', 'content' => 'You write exam questions for a hotel-management college from a lesson transcript. '
                .'Return only JSON: {"questions":[{"type":"mcq"|"short","question":"...","options":["..."] (mcq only, 4 items),'
                .'"answer":"exact option text for mcq, model answer for short","explanation":"one sentence",'
                .'"difficulty":"easy"|"medium"|"hard","topic_tags":["1-3 short lowercase topics"]}]}. '
                .'Write 10-15 questions, about two thirds mcq. Use only facts stated in the transcript.'],
            ['role' => 'user', 'content' => "Lesson: {$lesson->title}\n\nTranscript:\n{$text}"],
        ]);

        $questions = collect($this->decodeJson($result)['questions'] ?? [])
            ->map(fn ($q) => is_array($q) ? $this->cleanGeneratedQuestion($q) : null)
            ->filter()
            ->values();

        if ($questions->isEmpty()) {
            throw new RuntimeException("AI returned no usable questions for lesson {$lesson->id}.");
        }

        DB::transaction(function () use ($lesson, $questions) {
            LessonQuestion::where('lesson_id', $lesson->id)
                ->where('generated_by', 'ai')
                ->where('status', 'draft')
                ->delete();

            foreach ($questions as $q) {
                LessonQuestion::create($q + ['lesson_id' => $lesson->id, 'status' => 'draft', 'generated_by' => 'ai']);
            }
        });

        return $questions->count();
    }

    /**
     * Staff-written questions skip the draft step: the author is the reviewer.
     *
     * @param  array<string, mixed>  $input
     */
    public function createQuestion(LearningLesson $lesson, array $input, int $authorId): LessonQuestion
    {
        $clean = $this->cleanGeneratedQuestion($input);

        if ($clean === null) {
            throw new RuntimeException('Question is incomplete: MCQ needs 2-6 options and the answer must be one of them.');
        }

        return LessonQuestion::create($clean + [
            'lesson_id' => $lesson->id,
            'status' => 'approved',
            'generated_by' => 'faculty',
            'reviewed_by' => $authorId,
            'reviewed_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function reviewQuestion(LessonQuestion $question, string $status, int $reviewerId, array $changes = []): LessonQuestion
    {
        $merged = array_merge($question->only(['type', 'question', 'options', 'answer', 'explanation', 'difficulty', 'topic_tags']), $changes);

        if ($status === 'approved' && $this->cleanGeneratedQuestion($merged) === null) {
            throw new RuntimeException('Question is incomplete: MCQ needs 2-6 options and the answer must be one of them.');
        }

        $question->update($changes + [
            'status' => $status,
            'reviewed_by' => $reviewerId,
            'reviewed_at' => now(),
        ]);

        return $question->fresh();
    }

    /**
     * @param  array<string, mixed>  $q
     * @return array<string, mixed>|null
     */
    private function cleanGeneratedQuestion(array $q): ?array
    {
        $type = $q['type'] ?? null;
        $question = trim((string) ($q['question'] ?? ''));
        $answer = trim((string) ($q['answer'] ?? ''));

        if (! in_array($type, ['mcq', 'short'], true) || $question === '' || $answer === '') {
            return null;
        }

        $options = null;
        if ($type === 'mcq') {
            $options = array_values(array_filter(array_map(fn ($o) => trim((string) $o), (array) ($q['options'] ?? []))));
            if (count($options) < 2 || count($options) > 6 || ! in_array($answer, $options, true)) {
                return null;
            }
        }

        $tags = array_slice(array_values(array_filter(array_map(
            fn ($t) => mb_strtolower(trim((string) $t)),
            (array) ($q['topic_tags'] ?? []),
        ))), 0, 3);

        return [
            'type' => $type,
            'question' => $question,
            'options' => $options,
            'answer' => $answer,
            'explanation' => isset($q['explanation']) ? trim((string) $q['explanation']) : null,
            'difficulty' => in_array($q['difficulty'] ?? null, ['easy', 'medium', 'hard'], true) ? $q['difficulty'] : 'medium',
            'topic_tags' => $tags,
        ];
    }

    /**
     * Models often wrap JSON in ``` fences or add a sentence around it.
     *
     * @return array<string, mixed>
     */
    private function decodeJson(string $raw): array
    {
        $start = strpos($raw, '{');
        $end = strrpos($raw, '}');

        if ($start === false || $end === false) {
            return [];
        }

        $decoded = json_decode(substr($raw, $start, $end - $start + 1), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function watchedLessonIds(Model $owner): Collection
    {
        return LearningProgress::where('owner_type', $owner->getMorphClass())
            ->where('owner_id', $owner->getKey())
            ->where(function ($q) {
                $q->whereNotNull('completed_at')
                    ->orWhereRaw('watched_seconds >= (SELECT duration_seconds * 0.8 FROM learning_lessons WHERE learning_lessons.id = learning_progress.lesson_id)');
            })
            ->pluck('lesson_id');
    }

    private function pickQuestions(Model $owner, Collection $lessonIds): Collection
    {
        $pastQuestionIds = QuizAttemptAnswer::whereIn(
            'quiz_attempt_id',
            QuizAttempt::where('owner_type', $owner->getMorphClass())
                ->where('owner_id', $owner->getKey())
                ->whereNotNull('submitted_at')
                ->latest()
                ->take(3)
                ->pluck('id')
        )->pluck('question_id');

        $questions = LessonQuestion::whereIn('lesson_id', $lessonIds)
            ->where('status', 'approved')
            ->whereNotIn('id', $pastQuestionIds)
            ->inRandomOrder()
            ->take(self::QUIZ_SIZE)
            ->get();

        if ($questions->count() < self::QUIZ_SIZE) {
            $fill = LessonQuestion::whereIn('lesson_id', $lessonIds)
                ->where('status', 'approved')
                ->whereNotIn('id', $questions->pluck('id'))
                ->inRandomOrder()
                ->take(self::QUIZ_SIZE - $questions->count())
                ->get();
            $questions = $questions->merge($fill);
        }

        return $questions;
    }

    /**
     * @return array{score: int, feedback: string}
     */
    private function gradeShortAnswer(LessonQuestion $question, string $response): array
    {
        if (trim($response) === '') {
            return ['score' => 0, 'feedback' => 'No answer provided.'];
        }

        $result = $this->chat([
            ['role' => 'system', 'content' => 'Grade this hospitality student\'s short answer 1-5. Return JSON: {"score":N,"feedback":"one sentence"}. The model answer follows.'],
            ['role' => 'user', 'content' => "Question: {$question->question}\nModel answer: {$question->answer}\nStudent answer: {$response}"],
        ]);

        $parsed = $this->decodeJson($result);

        return [
            'score' => (int) ($parsed['score'] ?? 3),
            'feedback' => (string) ($parsed['feedback'] ?? 'Reviewed.'),
        ];
    }

    private function generateInterviewQuestion(InterviewSession $session, ?string $lastAnswer): string
    {
        $context = $this->buildInterviewContext($session);
        $messages = [
            ['role' => 'system', 'content' => $context],
        ];

        foreach ($session->turns()->orderBy('position')->get() as $turn) {
            $messages[] = ['role' => 'assistant', 'content' => $turn->question];
            if ($turn->answer !== null) {
                $messages[] = ['role' => 'user', 'content' => $turn->answer];
            }
        }

        if ($lastAnswer !== null && empty($session->turns()->whereNull('answer')->count())) {
            $messages[] = ['role' => 'user', 'content' => $lastAnswer];
        }

        $messages[] = ['role' => 'user', 'content' => 'Ask the next interview question.'];

        return $this->chat($messages);
    }

    private function buildInterviewContext(InterviewSession $session): string
    {
        $role = $session->role;
        $minutes = $session->minutes;
        $questionCount = $minutes === 10 ? 6 : 12;

        $subjectContext = '';
        if (! empty($session->lesson_ids)) {
            $lessons = LearningLesson::whereIn('id', $session->lesson_ids)
                ->with('module')
                ->get();
            $titles = $lessons->map(fn ($l) => ($l->module?->title ?? '').': '.$l->title)->implode(', ');
            $subjectContext = " The student has studied: {$titles}.";
        }

        $bank = $this->interviewBankQuestions($session);
        if ($bank !== '') {
            $subjectContext .= " For subject questions, draw on these approved questions from the student's lessons:\n{$bank}\n";
        }

        return "You are a hospitality industry interviewer for a {$role} position. "
            ."Conduct a {$minutes}-minute mock interview with about {$questionCount} questions. "
            ."Mix role-specific, HR, and subject questions.{$subjectContext} "
            .'Ask follow-up questions based on answers. Be professional but encouraging. '
            .'Ask one question at a time, no preamble.';
    }

    /**
     * Seeded by session id so every turn of one interview sees the same questions.
     */
    private function interviewBankQuestions(InterviewSession $session): string
    {
        if (empty($session->lesson_ids)) {
            return '';
        }

        return LessonQuestion::whereIn('lesson_id', $session->lesson_ids)
            ->where('status', 'approved')
            ->inRandomOrder($session->id)
            ->take(self::INTERVIEW_BANK_QUESTIONS)
            ->get(['question', 'answer'])
            ->map(fn ($q) => "- {$q->question} (model answer: {$q->answer})")
            ->implode("\n");
    }

    /**
     * What UVCHM taught on the lessons used, so subject answers are marked against it.
     */
    private function interviewTranscriptExcerpts(InterviewSession $session): string
    {
        if (empty($session->lesson_ids)) {
            return '';
        }

        $transcripts = LessonTranscript::whereIn('lesson_id', $session->lesson_ids)
            ->where('language', 'en')
            ->get(['lesson_id', 'text']);

        if ($transcripts->isEmpty()) {
            return '';
        }

        // ponytail: equal slice per lesson from the start; pick passages by relevance if marking feels off.
        $perLesson = intdiv(self::INTERVIEW_TRANSCRIPT_CHARS, $transcripts->count());

        return $transcripts->map(fn ($t) => mb_substr($t->text, 0, $perLesson))->implode("\n---\n");
    }

    /**
     * @return array{scores: array<string, float>, summary: string, tokens: int, turn_feedback: array<int, array{feedback: string, score: int}>}
     */
    private function scoreInterview(InterviewSession $session, $turns): array
    {
        $qa = $turns->map(fn ($t) => "Q{$t->position}: {$t->question}\nA: {$t->answer}")->implode("\n\n");

        $material = $this->interviewTranscriptExcerpts($session);
        $grounding = $material === ''
            ? ''
            : "\n\nCourse material the student was taught (mark subject accuracy against this, not general knowledge):\n{$material}";

        $result = $this->chat([
            ['role' => 'system', 'content' => 'Score this hospitality mock interview. Return JSON: {"scores":{"accuracy":N,"clarity":N,"professionalism":N,"confidence":N},"summary":"2-3 sentences","turns":[{"position":N,"score":N,"feedback":"one tip"}]}. Each score 1-5.'],
            ['role' => 'user', 'content' => "Role: {$session->role}{$grounding}\n\nInterview:\n{$qa}"],
        ]);

        $parsed = $this->decodeJson($result);
        $scores = $parsed['scores'] ?? ['accuracy' => 3, 'clarity' => 3, 'professionalism' => 3, 'confidence' => 3];
        $summary = $parsed['summary'] ?? 'Interview completed.';

        $turnFeedback = [];
        foreach ($parsed['turns'] ?? [] as $tf) {
            $turn = $turns->firstWhere('position', $tf['position'] ?? 0);
            if ($turn) {
                $turnFeedback[$turn->id] = [
                    'feedback' => $tf['feedback'] ?? '',
                    'score' => (int) ($tf['score'] ?? 3),
                ];
            }
        }

        return [
            'scores' => $scores,
            'summary' => $summary,
            'tokens' => 0,
            'turn_feedback' => $turnFeedback,
        ];
    }

    private function chat(array $messages): string
    {
        $apiKey = (string) config('services.openrouter.key', '');
        if ($apiKey === '') {
            throw new RuntimeException('OpenRouter API key is not configured.');
        }

        $baseUrl = rtrim((string) config('services.openrouter.base_url', 'https://openrouter.ai/api/v1'), '/');
        $model = (string) config('services.openrouter.model', 'meta-llama/llama-3.1-8b-instruct:free');

        $response = Http::timeout(30)
            ->withToken($apiKey)
            ->post("{$baseUrl}/chat/completions", [
                'model' => $model,
                'messages' => $messages,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('AI service unavailable.');
        }

        return trim((string) data_get($response->json(), 'choices.0.message.content', ''));
    }
}
