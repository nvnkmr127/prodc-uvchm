<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Admin\StudentRequestController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\LeaveApplication;
use App\Models\StudentDocument;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StaffApprovalsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $leaveApplications = $user->can('manage hr')
            ? LeaveApplication::where('status', 'Pending')->latest('id')->limit(50)->get()
            : collect();

        $profileRequests = $user->can('manage students')
            ? DB::table('student_profile_requests')->where('status', 'pending')->latest('id')->limit(50)->get()
            : collect();

        $documents = $user->can('manage students')
            ? StudentDocument::where('status', 'pending')->with('student:id,name,enrollment_number')->latest('id')->limit(50)->get()
            : collect();

        return ApiResponse::ok([
            'leave_applications' => $leaveApplications,
            'profile_requests' => $profileRequests,
            'documents' => $documents,
        ]);
    }

    public function decideProfileRequest(
        Request $request,
        int $id,
        StudentRequestController $webController,
    ): JsonResponse {
        $request->validate([
            'action' => ['required', 'in:approve,reject'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);

        $webController->action($request, $id);

        $updated = DB::table('student_profile_requests')->find($id);
        if (! $updated) {
            return ApiResponse::fail('NOT_FOUND', 'Request not found.', 404);
        }

        return ApiResponse::ok($updated);
    }
}
