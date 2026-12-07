<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\LearningLesson;
use App\Models\LessonQuestion;
use App\Models\LessonTranscript;
use App\Services\AiPracticeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class StaffQuestionBankController extends Controller
{
    public function storeTranscript(Request $request, LearningLesson $lesson, AiPracticeService $service): JsonResponse
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'min:200', 'max:500000'],
            'source' => ['required', Rule::in(LessonTranscript::SOURCES)],
            'segments' => ['nullable', 'array'],
            'segments.*.start' => ['required_with:segments', 'numeric', 'min:0'],
            'segments.*.end' => ['required_with:segments', 'numeric', 'min:0'],
            'segments.*.text' => ['required_with:segments', 'string'],
        ]);

        $transcript = $service->saveTranscript(
            $lesson,
            $data['text'],
            $data['source'],
            $data['segments'] ?? null,
            $request->user()?->id,
        );

        return ApiResponse::ok([
            'lesson_id' => $lesson->id,
            'language' => $transcript->language,
            'word_count' => $transcript->word_count,
            'questions_queued' => true,
        ], status: 201);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['draft', 'approved', 'rejected'])],
            'lesson_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = LessonQuestion::query()
            ->with('lesson:id,title')
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($data['lesson_id'] ?? null, fn ($q, $id) => $q->where('lesson_id', $id))
            ->latest('id')
            ->paginate($data['per_page'] ?? 25);

        return ApiResponse::ok($page->items(), [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }

    public function store(Request $request, LearningLesson $lesson, AiPracticeService $service): JsonResponse
    {
        $data = $request->validate(['type' => ['required', Rule::in(['mcq', 'short'])]] + $this->questionRules('required'));

        try {
            $question = $service->createQuestion($lesson, $data, (int) $request->user()?->id);
        } catch (RuntimeException $e) {
            return ApiResponse::fail('INVALID_QUESTION', $e->getMessage(), 422);
        }

        return ApiResponse::ok($question, status: 201);
    }

    public function update(Request $request, LessonQuestion $question, AiPracticeService $service): JsonResponse
    {
        $changes = $request->validate($this->questionRules('sometimes'));

        return $this->review($request, $question, $question->status, $changes, $service);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function questionRules(string $presence): array
    {
        return [
            'question' => [$presence, 'string', 'max:2000'],
            'options' => ['sometimes', 'nullable', 'array', 'max:6'],
            'options.*' => ['string', 'max:500'],
            'answer' => [$presence, 'string', 'max:2000'],
            'explanation' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'difficulty' => ['sometimes', Rule::in(['easy', 'medium', 'hard'])],
            'topic_tags' => ['sometimes', 'array', 'max:3'],
            'topic_tags.*' => ['string', 'max:50'],
        ];
    }

    public function approve(Request $request, LessonQuestion $question, AiPracticeService $service): JsonResponse
    {
        return $this->review($request, $question, 'approved', [], $service);
    }

    public function reject(Request $request, LessonQuestion $question, AiPracticeService $service): JsonResponse
    {
        return $this->review($request, $question, 'rejected', [], $service);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function review(Request $request, LessonQuestion $question, string $status, array $changes, AiPracticeService $service): JsonResponse
    {
        try {
            $question = $service->reviewQuestion($question, $status, (int) $request->user()?->id, $changes);
        } catch (RuntimeException $e) {
            return ApiResponse::fail('INVALID_QUESTION', $e->getMessage(), 422);
        }

        return ApiResponse::ok($question);
    }
}
