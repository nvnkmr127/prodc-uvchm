<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\LeaveApplication;
use App\Models\LeaveType;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentLeaveController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Student $student */
        $student = $request->user();

        $leaves = LeaveApplication::where('student_id', $student->id)
            ->with('leaveType:id,name')
            ->latest('id')
            ->paginate($request->integer('per_page', 20, 1));

        return ApiResponse::ok(
            $leaves->through(fn (LeaveApplication $l) => [
                'id' => $l->id,
                'leave_type' => $l->leaveType?->name,
                'start_date' => $l->start_date,
                'end_date' => $l->end_date,
                'reason' => $l->reason,
                'status' => $l->status,
                'is_half_day' => (bool) $l->is_half_day,
                'admin_notes' => $l->admin_notes,
                'created_at' => $l->created_at?->toIso8601String(),
            ])->items(),
            [
                'page' => $leaves->currentPage(),
                'per_page' => $leaves->perPage(),
                'total' => $leaves->total(),
            ]
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:1000'],
            'is_half_day' => ['sometimes', 'boolean'],
        ]);

        /** @var Student $student */
        $student = $request->user();

        $application = LeaveApplication::create([
            'student_id' => $student->id,
            'leave_type_id' => $data['leave_type_id'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'reason' => $data['reason'],
            'is_half_day' => $data['is_half_day'] ?? false,
        ]);

        return ApiResponse::ok([
            'id' => $application->id,
            'status' => $application->status,
            'message' => 'Leave application submitted.',
        ], status: 201);
    }
}
