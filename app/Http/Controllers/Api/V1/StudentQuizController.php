<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\QuizAttempt;
use App\Services\AiPracticeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class StudentQuizController extends Controller
{
    public function store(Request $request, AiPracticeService $service): JsonResponse
    {
        try {
            $attempt = $service->buildQuiz($request->user());
        } catch (RuntimeException $e) {
            return ApiResponse::fail('QUIZ_ERROR', $e->getMessage(), 422);
        }

        return ApiResponse::ok($this->formatAttempt($attempt, withAnswers: false), status: 201);
    }

    public function submit(Request $request, QuizAttempt $quiz, AiPracticeService $service): JsonResponse
    {
        $owner = $request->user();

        if ($quiz->owner_type !== $owner->getMorphClass() || $quiz->owner_id !== $owner->getKey()) {
            return ApiResponse::fail('FORBIDDEN', 'Not your quiz.', 403);
        }

        $data = $request->validate([
            'answers' => ['required', 'array'],
            'answers.*.question_id' => ['required', 'integer'],
            'answers.*.response' => ['nullable', 'string', 'max:2000'],
        ]);

        $responses = collect($data['answers'])->pluck('response', 'question_id')->all();

        try {
            $attempt = $service->submitQuiz($quiz, $responses);
        } catch (RuntimeException $e) {
            return ApiResponse::fail('QUIZ_ERROR', $e->getMessage(), 422);
        }

        return ApiResponse::ok($this->formatAttempt($attempt, withAnswers: true));
    }

    public function history(Request $request): JsonResponse
    {
        $owner = $request->user();

        $attempts = QuizAttempt::where('owner_type', $owner->getMorphClass())
            ->where('owner_id', $owner->getKey())
            ->whereNotNull('submitted_at')
            ->latest('submitted_at')
            ->paginate(min(max($request->integer('per_page', 20), 1), 100));

        return ApiResponse::ok(
            $attempts->through(fn (QuizAttempt $a) => [
                'id' => $a->id,
                'score' => $a->score,
                'max_score' => $a->max_score,
                'percentage' => $a->max_score > 0 ? round($a->score * 100 / $a->max_score, 1) : 0,
                'submitted_at' => $a->submitted_at?->toIso8601String(),
            ])->items(),
            [
                'page' => $attempts->currentPage(),
                'per_page' => $attempts->perPage(),
                'total' => $attempts->total(),
            ]
        );
    }

    private function formatAttempt(QuizAttempt $attempt, bool $withAnswers): array
    {
        $data = [
            'id' => $attempt->id,
            'score' => $attempt->score,
            'max_score' => $attempt->max_score,
            'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            'questions' => $attempt->answers->map(function ($a) use ($withAnswers) {
                $q = [
                    'question_id' => $a->question_id,
                    'type' => $a->question->type,
                    'question' => $a->question->question,
                    'difficulty' => $a->question->difficulty,
                ];

                if ($a->question->type === 'mcq') {
                    $q['options'] = $a->question->options;
                }

                if ($withAnswers) {
                    $q['your_response'] = $a->response;
                    $q['is_correct'] = $a->is_correct;
                    $q['correct_answer'] = $a->question->answer;
                    $q['ai_score'] = $a->ai_score;
                    $q['ai_feedback'] = $a->ai_feedback;
                }

                return $q;
            }),
        ];

        return $data;
    }
}
