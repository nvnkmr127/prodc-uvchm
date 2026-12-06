<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BookMentoringSlotRequest;
use App\Http\Requests\Api\V1\StoreMentoringFeedbackRequest;
use App\Http\Responses\ApiResponse;
use App\Models\MentoringBooking;
use App\Models\MentoringSlot;
use App\Models\Student;
use App\Models\User;
use App\Services\MentoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class StudentMentoringController extends Controller
{
    public function __construct(
        private readonly MentoringService $mentoring,
    ) {}

    public function mentors(Request $request): JsonResponse
    {
        $department = $request->filled('department') ? $request->string('department')->trim()->toString() : null;

        return ApiResponse::ok($this->mentoring->listMentors($department));
    }

    public function slots(User $mentor): JsonResponse
    {
        return ApiResponse::ok($this->mentoring->listAvailableSlots($mentor->id));
    }

    public function bookings(Request $request): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->user();
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        $rows = MentoringBooking::query()
            ->where('student_id', $student->id)
            ->with(['slot.mentor:id,name,department', 'feedback'])
            ->latest('id')
            ->get()
            ->map(fn (MentoringBooking $booking) => [
                'id' => $booking->id,
                'slot_id' => $booking->slot_id,
                'mentor_name' => $booking->slot?->mentor?->name,
                'mentor_department' => $booking->slot?->mentor?->department,
                'starts_at' => $booking->slot?->starts_at?->toIso8601String(),
                'ends_at' => $booking->slot?->ends_at?->toIso8601String(),
                'mode' => $booking->slot?->mode,
                'status' => $booking->status,
                'topic' => $booking->topic,
                'feedback' => $booking->feedback ? [
                    'rating' => $booking->feedback->rating,
                    'comment' => $booking->feedback->comment,
                ] : null,
            ])
            ->values()
            ->all();

        return ApiResponse::ok($rows);
    }

    public function storeBooking(BookMentoringSlotRequest $request): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->user();
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        $slot = MentoringSlot::findOrFail((int) $request->validated('slot_id'));

        try {
            $booking = $this->mentoring->bookSlot(
                $student,
                $slot,
                $request->validated('topic'),
            );
        } catch (InvalidArgumentException $e) {
            return ApiResponse::fail('BOOKING_ERROR', $e->getMessage(), 422);
        }

        return ApiResponse::ok($booking, [], 201);
    }

    public function storeFeedback(StoreMentoringFeedbackRequest $request, MentoringBooking $booking): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->user();
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        try {
            $feedback = $this->mentoring->submitFeedback(
                $student,
                $booking,
                (int) $request->validated('rating'),
                $request->validated('comment'),
            );
        } catch (InvalidArgumentException $e) {
            return ApiResponse::fail('FORBIDDEN', $e->getMessage(), 403);
        }

        return ApiResponse::ok($feedback, [], 201);
    }
}
