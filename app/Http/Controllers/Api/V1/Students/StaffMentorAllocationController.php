<?php

namespace App\Http\Controllers\Api\V1\Students;

use App\Http\Controllers\Admin\MentorAllocationController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\MentorGroup;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffMentorAllocationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $groups = MentorGroup::query()
            ->with(['faculty:id,name', 'counselor:id,name'])
            ->withCount('students')
            ->orderBy('name')
            ->get();

        $unassigned = Student::query()
            ->where('status', 'active')
            ->whereNull('mentor_id')
            ->whereNull('mentor_group_id')
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name', 'enrollment_number', 'batch_id']);

        return ApiResponse::ok([
            'groups' => $groups,
            'unassigned_students' => $unassigned,
        ]);
    }

    public function assign(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', 'exists:students,id'],
            'mentor_id' => ['nullable', 'integer', 'exists:users,id'],
            'counselor_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $updates = array_filter([
            'mentor_id' => $validated['mentor_id'] ?? null,
            'counselor_id' => $validated['counselor_id'] ?? null,
        ], fn ($v) => $v !== null);

        $count = $updates !== [] ? Student::whereIn('id', $validated['student_ids'])->update($updates) : 0;

        return ApiResponse::ok(['updated' => $count]);
    }

    public function assignGroup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', 'exists:students,id'],
            'mentor_group_id' => ['required', 'integer', 'exists:mentor_groups,id'],
        ]);

        $group = MentorGroup::findOrFail((int) $validated['mentor_group_id']);
        $count = Student::whereIn('id', $validated['student_ids'])->update([
            'mentor_group_id' => $group->id,
            'mentor_id' => $group->faculty_id,
            'counselor_id' => $group->counselor_id,
        ]);

        return ApiResponse::ok(['updated' => $count]);
    }

    public function unassign(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', 'exists:students,id'],
        ]);

        $count = Student::whereIn('id', $validated['student_ids'])->update([
            'mentor_group_id' => null,
            'mentor_id' => null,
            'counselor_id' => null,
        ]);

        return ApiResponse::ok(['updated' => $count]);
    }

    public function storeGroup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'faculty_id' => ['nullable', 'integer', 'exists:users,id'],
            'counselor_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $group = MentorGroup::create($validated);

        return ApiResponse::ok($group, [], 201);
    }

    public function updateGroup(Request $request, MentorGroup $group): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'faculty_id' => ['nullable', 'integer', 'exists:users,id'],
            'counselor_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $group->update($validated);

        return ApiResponse::ok($group->fresh());
    }

    public function destroyGroup(MentorGroup $group): JsonResponse
    {
        Student::where('mentor_group_id', $group->id)->update(['mentor_group_id' => null]);
        $group->delete();

        return ApiResponse::ok(['deleted' => true]);
    }

    public function exportGroup(MentorGroup $group): mixed
    {
        return app(MentorAllocationController::class)->exportGroupCsv($group);
    }

    public function exportEscalations(Request $request): mixed
    {
        return app(MentorAllocationController::class)->exportEscalations($request);
    }
}
