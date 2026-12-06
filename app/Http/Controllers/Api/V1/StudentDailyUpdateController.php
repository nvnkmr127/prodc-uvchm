<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\DailyUpdate;
use App\Models\Student;
use App\Services\DailyUpdateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentDailyUpdateController extends Controller
{
    public function __construct(
        private readonly DailyUpdateService $dailyUpdates,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $student = $request->attributes->get('parent_student') ?? $request->user();
        if (! $student instanceof Student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        $subjectId = $request->filled('subject_id') ? $request->integer('subject_id') : null;
        $perPage = $request->integer('per_page', 20);
        $paginator = $this->dailyUpdates->feedForStudent($student, $subjectId, $perPage);

        $items = $paginator->getCollection()->map(fn (DailyUpdate $update) => [
            'id' => $update->id,
            'batch_id' => $update->batch_id,
            'subject_id' => $update->subject_id,
            'subject' => $update->subject ? [
                'id' => $update->subject->id,
                'name' => $update->subject->name,
                'code' => $update->subject->code,
            ] : null,
            'faculty_name' => $update->faculty?->name,
            'title' => $update->title,
            'body' => $update->body,
            'attachments' => collect($update->attachments ?? [])->values()->map(fn ($att, $idx) => [
                'index' => $idx,
                'name' => $att['name'] ?? 'attachment',
                'mime' => $att['mime'] ?? 'application/octet-stream',
                'size' => $att['size'] ?? 0,
            ])->all(),
            'is_read' => (bool) ($update->getAttribute('is_read') ?? false),
            'published_at' => $update->published_at->toIso8601String(),
        ])->values()->all();

        return ApiResponse::ok($items, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function markRead(Request $request, DailyUpdate $dailyUpdate): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->user();
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        if ((int) $dailyUpdate->batch_id !== (int) $student->batch_id) {
            return ApiResponse::fail('FORBIDDEN', 'You do not have access to this update.', 403);
        }

        $read = $this->dailyUpdates->markRead($dailyUpdate, $student);

        return ApiResponse::ok([
            'daily_update_id' => $dailyUpdate->id,
            'read_at' => $read->read_at->toIso8601String(),
        ]);
    }

    public function attachmentUrl(Request $request, DailyUpdate $dailyUpdate, int $index): JsonResponse
    {
        $student = $request->attributes->get('parent_student') ?? $request->user();
        if (! $student instanceof Student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        if ((int) $dailyUpdate->batch_id !== (int) $student->batch_id) {
            return ApiResponse::fail('FORBIDDEN', 'You do not have access to this update.', 403);
        }

        $url = $this->dailyUpdates->attachmentUrl($dailyUpdate, $index);
        if (! $url) {
            return ApiResponse::fail('NOT_FOUND', 'Attachment not found.', 404);
        }

        return ApiResponse::ok([
            'url' => $url,
            'expires_in' => 60,
        ]);
    }
}
