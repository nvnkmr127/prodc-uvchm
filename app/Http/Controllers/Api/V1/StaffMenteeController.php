<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Student;
use App\Models\User;
use App\Services\MenteeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffMenteeController extends Controller
{
    public function index(Request $request, MenteeService $menteeService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::ok($menteeService->listMentees($user));
    }

    public function show(Request $request, Student $student, MenteeService $menteeService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $menteeService->isAssignedOrElevated($user, $student)) {
            return ApiResponse::fail('FORBIDDEN', 'Unauthorized.', 403);
        }

        $followUps = $student->followUps()->latest('id')->limit(20)->get();

        return ApiResponse::ok([
            'student' => $student->only(['id', 'name', 'enrollment_number', 'batch_id', 'student_mobile', 'needs_escalation']),
            'follow_ups' => $followUps,
        ]);
    }

    public function addNote(Request $request, Student $student, MenteeService $menteeService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $menteeService->isAssignedOrElevated($user, $student)) {
            return ApiResponse::fail('FORBIDDEN', 'Unauthorized.', 403);
        }

        $validated = $request->validate([
            'notes' => ['required', 'string', 'max:1000'],
            'outcome' => ['nullable', 'string', 'max:100'],
            'interaction_type' => ['nullable', 'string', 'max:50'],
            'follow_up_date' => ['nullable', 'date'],
        ]);

        $menteeService->addNote($user, $student, $validated);

        return ApiResponse::ok(['logged' => true], [], 201);
    }

    public function toggleEscalation(Request $request, Student $student, MenteeService $menteeService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $menteeService->isAssignedOrElevated($user, $student)) {
            return ApiResponse::fail('FORBIDDEN', 'Unauthorized.', 403);
        }

        $escalated = $menteeService->toggleEscalation($user, $student);

        return ApiResponse::ok(['needs_escalation' => $escalated]);
    }

    public function toggleAvailability(Request $request, MenteeService $menteeService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $isAvailable = $menteeService->toggleAvailability($user);

        return ApiResponse::ok(['is_available' => $isAvailable]);
    }
}
