<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\InterviewSession;
use App\Models\Student;
use App\Services\AiPracticeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class StudentInterviewController extends Controller
{
    private const VALID_ROLES = [
        'Front Office', 'F&B Service', 'Food Production',
        'Housekeeping', 'Bartending', 'Cruise/International',
    ];

    public function store(Request $request, AiPracticeService $service): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', 'string', 'in:'.implode(',', self::VALID_ROLES)],
            'minutes' => ['required', 'integer', 'in:10,20'],
        ]);

        /** @var Student $student */
        $student = $request->user();

        try {
            $session = $service->startInterview($student, $data['role'], (int) $data['minutes']);
        } catch (RuntimeException $e) {
            return ApiResponse::fail('INTERVIEW_ERROR', $e->getMessage(), 422);
        }

        return ApiResponse::ok($this->formatSession($session), status: 201);
    }

    public function answer(Request $request, InterviewSession $interview, AiPracticeService $service): JsonResponse
    {
        if ($interview->student_id !== $request->user()->id) {
            return ApiResponse::fail('FORBIDDEN', 'Not your interview.', 403);
        }

        $data = $request->validate([
            'answer' => ['required', 'string', 'max:5000'],
        ]);

        try {
            $turn = $service->answerInterview($interview, $data['answer']);
        } catch (RuntimeException $e) {
            return ApiResponse::fail('INTERVIEW_ERROR', $e->getMessage(), 422);
        }

        return ApiResponse::ok([
            'position' => $turn->position,
            'question' => $turn->question,
        ]);
    }

    public function finish(Request $request, InterviewSession $interview, AiPracticeService $service): JsonResponse
    {
        if ($interview->student_id !== $request->user()->id) {
            return ApiResponse::fail('FORBIDDEN', 'Not your interview.', 403);
        }

        try {
            $session = $service->finishInterview($interview);
        } catch (RuntimeException $e) {
            return ApiResponse::fail('INTERVIEW_ERROR', $e->getMessage(), 422);
        }

        return ApiResponse::ok($this->formatSession($session));
    }

    public function show(Request $request, InterviewSession $interview): JsonResponse
    {
        if ($interview->student_id !== $request->user()->id) {
            return ApiResponse::fail('FORBIDDEN', 'Not your interview.', 403);
        }

        $interview->load('turns');

        return ApiResponse::ok($this->formatSession($interview));
    }

    private function formatSession(InterviewSession $session): array
    {
        return [
            'id' => $session->id,
            'role' => $session->role,
            'minutes' => $session->minutes,
            'status' => $session->status,
            'scores' => $session->scores,
            'summary' => $session->summary,
            'started_at' => $session->started_at?->toIso8601String(),
            'finished_at' => $session->finished_at?->toIso8601String(),
            'turns' => $session->turns->map(fn ($t) => [
                'position' => $t->position,
                'question' => $t->question,
                'answer' => $t->answer,
                'feedback' => $t->feedback,
                'score' => $t->score,
            ]),
        ];
    }
}
