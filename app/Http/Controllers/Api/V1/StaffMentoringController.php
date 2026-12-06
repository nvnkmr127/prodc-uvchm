<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreMentoringSlotRequest;
use App\Http\Responses\ApiResponse;
use App\Models\MentoringBooking;
use App\Models\MentoringSlot;
use App\Models\User;
use App\Services\MentoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffMentoringController extends Controller
{
    public function __construct(
        private readonly MentoringService $mentoring,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $mentor */
        $mentor = $request->user();

        $slots = MentoringSlot::query()
            ->where('mentor_id', $mentor->id)
            ->with(['bookings.student:id,name,enrollment_number'])
            ->orderByDesc('starts_at')
            ->limit(50)
            ->get();

        return ApiResponse::ok($slots);
    }

    public function store(StoreMentoringSlotRequest $request): JsonResponse
    {
        /** @var User $mentor */
        $mentor = $request->user();
        $slot = $this->mentoring->createSlot($mentor, $request->validated());

        return ApiResponse::ok($slot, [], 201);
    }

    public function destroy(Request $request, MentoringSlot $slot): JsonResponse
    {
        /** @var User $mentor */
        $mentor = $request->user();
        if ((int) $slot->mentor_id !== (int) $mentor->id) {
            return ApiResponse::fail('FORBIDDEN', 'Unauthorized.', 403);
        }

        $slot->delete();

        return ApiResponse::ok(['deleted' => true]);
    }

    public function updateBookingStatus(Request $request, MentoringBooking $booking): JsonResponse
    {
        /** @var User $mentor */
        $mentor = $request->user();
        $booking->loadMissing('slot');
        if ((int) ($booking->slot?->mentor_id ?? 0) !== (int) $mentor->id) {
            return ApiResponse::fail('FORBIDDEN', 'Unauthorized.', 403);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:confirmed,completed,cancelled'],
        ]);

        $booking->update(['status' => $validated['status']]);

        return ApiResponse::ok($booking->fresh());
    }
}
