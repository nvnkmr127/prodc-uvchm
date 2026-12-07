<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Admin\PlacementAuthController;
use App\Http\Controllers\Admin\PlacementController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\InterviewSession;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffPlacementPortalController extends Controller
{
    public function showLoginForm(): JsonResponse
    {
        return ApiResponse::ok(['pin_required' => true]);
    }

    public function login(Request $request): mixed
    {
        return app(PlacementAuthController::class)->login($request);
    }

    public function logout(Request $request): mixed
    {
        return app(PlacementAuthController::class)->logout($request);
    }

    public function index(Request $request): JsonResponse
    {
        $query = Student::query()
            ->where('status', 'active')
            ->orderBy('name');

        if ($request->filled('placement_status')) {
            $query->where('placement_status', $request->string('placement_status')->trim()->toString());
        }

        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->trim()->toString().'%';
            $query->where('name', 'like', $term);
        }

        $p = $query->paginate(max(1, min(50, $request->integer('per_page', 25))), [
            'id', 'name', 'enrollment_number', 'placement_status', 'placed_at', 'placement_designation', 'current_employer',
        ]);

        $interviews = InterviewSession::query()
            ->whereIn('student_id', $p->getCollection()->pluck('id'))
            ->where('status', 'finished')
            ->latest('finished_at')
            ->get(['id', 'student_id', 'role', 'scores', 'summary', 'finished_at'])
            ->unique('student_id')
            ->keyBy('student_id');

        $items = $p->getCollection()->map(fn (Student $s) => $s->toArray() + [
            'latest_interview' => $interviews->get($s->id)?->only(['id', 'role', 'scores', 'summary', 'finished_at']),
        ]);

        return ApiResponse::ok($items->all(), [
            'current_page' => $p->currentPage(),
            'last_page' => $p->lastPage(),
            'total' => $p->total(),
        ]);
    }

    public function update(Request $request, Student $student): JsonResponse
    {
        $validated = $request->validate([
            'placement_status' => ['required', 'string', 'max:50'],
            'placement_designation' => ['nullable', 'string', 'max:255'],
            'current_employer' => ['nullable', 'string', 'max:255'],
            'placed_at' => ['nullable', 'date'],
        ]);

        $student->update($validated);

        return ApiResponse::ok($student->fresh());
    }

    public function bulkUpdate(Request $request): mixed
    {
        return app(PlacementController::class)->bulkUpdate($request);
    }

    public function export(Request $request): mixed
    {
        return app(PlacementController::class)->export($request);
    }
}
