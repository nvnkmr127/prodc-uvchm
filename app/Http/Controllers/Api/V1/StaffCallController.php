<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SyncCallsRequest;
use App\Http\Requests\Api\V1\UploadCallRecordingRequest;
use App\Http\Responses\ApiResponse;
use App\Models\CallLog;
use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Models\Student;
use App\Models\User;
use App\Services\Calls\CallRecordingService;
use App\Services\Calls\CallStats;
use App\Services\Calls\CallSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class StaffCallController extends Controller
{
    public function __construct(
        private readonly CallSyncService $syncService,
        private readonly CallRecordingService $recordings,
    ) {}

    public function numbers(Request $request): JsonResponse
    {
        /** @var User $staff */
        $staff = $request->user();

        return ApiResponse::ok($this->syncService->visibleMatchKeys($staff));
    }

    public function callerDirectory(Request $request): JsonResponse
    {
        /** @var User $staff */
        $staff = $request->user();

        return ApiResponse::ok($this->syncService->callerDirectory($staff));
    }

    public function sync(SyncCallsRequest $request): JsonResponse
    {
        /** @var User $staff */
        $staff = $request->user();
        $validated = $request->validated();

        $result = $this->syncService->sync(
            $staff,
            $validated['calls'],
            $validated['device_id'] ?? null,
        );

        return ApiResponse::ok($result);
    }

    public function index(Request $request): JsonResponse
    {
        $query = CallLog::query()
            ->with(['user:id,name', 'links', 'followUp'])
            ->orderByDesc('started_at')
            ->orderByDesc('id');

        CallStats::applyFilters($query, $request->only(['range', 'from', 'to', 'status', 'staff_id', 'q']));

        $paginator = $query->cursorPaginate(max(1, min(50, $request->integer('per_page', 25))));

        return ApiResponse::ok($paginator->items(), [
            'next_cursor' => $paginator->nextCursor()?->encode(),
        ]);
    }

    public function stats(Request $request): JsonResponse
    {
        $query = CallLog::query();
        CallStats::applyFilters($query, $request->only(['range', 'from', 'to', 'status', 'staff_id', 'q']));

        return ApiResponse::ok(CallStats::kpis($query));
    }

    public function addNote(Request $request, CallLog $call): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['required', 'string', 'max:1000'],
            'outcome' => ['nullable', 'string', 'max:100'],
            'next_follow_up_date' => ['nullable', 'date'],
        ]);

        /** @var User $staff */
        $staff = $request->user();
        $links = $call->links()->get();
        $studentId = $links->pluck('student_id')->filter()->first();
        $enquiryLink = $links->firstWhere('linkable_type', Enquiry::class);

        $followUp = FollowUp::create([
            'student_id' => $studentId,
            'enquiry_id' => $enquiryLink?->linkable_id,
            'user_id' => $staff->id,
            'follow_up_date' => $validated['next_follow_up_date'] ?? now(),
            'notes' => $validated['notes'],
            'outcome' => $validated['outcome'] ?? null,
            'interaction_type' => 'call',
            'status' => 'completed',
        ]);

        $call->update(['follow_up_id' => $followUp->id]);

        return ApiResponse::ok($followUp, [], 201);
    }

    public function studentCalls(Student $student): JsonResponse
    {
        $calls = CallLog::query()
            ->whereHas('links', fn ($q) => $q->where('student_id', $student->id))
            ->with(['user:id,name', 'followUp'])
            ->orderByDesc('started_at')
            ->limit(100)
            ->get();

        return ApiResponse::ok($calls);
    }

    public function enquiryCalls(Enquiry $enquiry): JsonResponse
    {
        $calls = CallLog::query()
            ->whereHas('links', fn ($q) => $q->where('linkable_type', Enquiry::class)->where('linkable_id', $enquiry->id))
            ->with(['user:id,name', 'followUp'])
            ->orderByDesc('started_at')
            ->limit(100)
            ->get();

        return ApiResponse::ok($calls);
    }

    public function destroy(Request $request, CallLog $call): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        /** @var User $staff */
        $staff = $request->user();

        $call->forceFill([
            'deleted_reason' => (string) $validated['reason'],
            'deleted_by' => $staff->id,
        ])->save();

        $call->delete();

        return ApiResponse::ok(['deleted' => true]);
    }

    public function uploadRecording(UploadCallRecordingRequest $request): JsonResponse
    {
        /** @var User $staff */
        $staff = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('recording');
        $duration = $request->filled('duration_seconds') ? $request->integer('duration_seconds') : null;

        try {
            $recording = $this->recordings->upload($staff, $file, $duration);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::fail('RECORDING_REJECTED', $e->getMessage(), 422);
        }

        return ApiResponse::ok($recording, [], 201);
    }

    public function recording(Request $request, CallLog $call): JsonResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();

        try {
            $url = $this->recordings->signedPlaybackUrl($viewer, $call);
        } catch (AccessDeniedHttpException $e) {
            return ApiResponse::fail('FORBIDDEN', $e->getMessage(), 403);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::fail('NOT_FOUND', $e->getMessage(), 404);
        }

        return ApiResponse::ok([
            'url' => $url,
            'expires_in' => 60,
        ]);
    }
}
