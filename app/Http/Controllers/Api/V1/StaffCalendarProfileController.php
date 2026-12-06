<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProfileUpdateRequest;
use App\Http\Resources\Api\V1\StaffMeResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\UnifiedCalendarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffCalendarProfileController extends Controller
{
    public function calendar(Request $request, UnifiedCalendarService $calendarService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $calendarService->getCalendarEvents($user);

        return ApiResponse::ok([
            'events' => $data['events'],
        ]);
    }

    public function updateFollowUpDate(Request $request, UnifiedCalendarService $calendarService): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'integer'],
            'start' => ['required', 'date'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $result = $calendarService->updateFollowUpDate(
            $user,
            (int) $validated['id'],
            (string) $validated['start']
        );

        if (! $result['success']) {
            $code = $result['status'] === 404 ? 'NOT_FOUND' : 'FORBIDDEN';

            return ApiResponse::fail($code, $result['message'], $result['status']);
        }

        return ApiResponse::ok(['message' => $result['message']]);
    }

    public function updateProfile(ProfileUpdateRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->fill($request->validated());

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return ApiResponse::ok(new StaffMeResource($user));
    }

    public function destroyProfile(Request $request): JsonResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $user->tokens()->delete();
        $user->delete();

        return ApiResponse::ok(['deleted' => true]);
    }
}
