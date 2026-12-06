<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\LeaveApplication;
use App\Models\User;
use App\Services\LeaveApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffLeaveController extends Controller
{
    public function facultyIndex(Request $request, LeaveApplicationService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::ok($service->facultySummary($user));
    }

    public function store(Request $request, LeaveApplicationService $service): JsonResponse
    {
        $validated = $request->validate([
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $result = $service->submit($user, [
            'leave_type_id' => (int) $validated['leave_type_id'],
            'start_date' => (string) $validated['start_date'],
            'end_date' => (string) $validated['end_date'],
            'reason' => (string) $validated['reason'],
        ]);

        if (! $result['success']) {
            return ApiResponse::fail('INSUFFICIENT_LEAVE_BALANCE', $result['message'], 422);
        }

        return ApiResponse::ok($result['application'] ?? null, [], 201);
    }

    public function adminIndex(): JsonResponse
    {
        $applications = LeaveApplication::query()
            ->latest('id')
            ->limit(100)
            ->get();

        return ApiResponse::ok($applications);
    }

    public function updateStatus(
        Request $request,
        LeaveApplication $application,
        LeaveApplicationService $service,
    ): JsonResponse {
        $validated = $request->validate([
            'status' => ['required', 'in:Approved,Rejected'],
        ]);

        /** @var User $approver */
        $approver = $request->user();
        $result = $service->updateStatus($approver, $application, (string) $validated['status']);

        if (! $result['success']) {
            return ApiResponse::fail('INSUFFICIENT_LEAVE_BALANCE', $result['message'], 422);
        }

        return ApiResponse::ok($result['application'] ?? null);
    }
}
