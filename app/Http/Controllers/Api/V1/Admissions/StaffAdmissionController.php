<?php

namespace App\Http\Controllers\Api\V1\Admissions;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Admission;
use App\Models\User;
use App\Services\Admissions\AdmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class StaffAdmissionController extends Controller
{
    public function __construct(
        private readonly AdmissionService $admissions,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->admissions->list(
            $request->only(['status', 'course_id', 'search']),
            $request->integer('per_page', 25),
        );

        return ApiResponse::ok($paginator->items(), [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function show(Admission $admission): JsonResponse
    {
        return ApiResponse::ok($admission->load(['course', 'enquiry', 'followUps']));
    }

    public function approve(Request $request, Admission $admission): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $updated = $this->admissions->approve($admission, $actor, $request->boolean('create_student'));
        } catch (InvalidArgumentException $e) {
            return ApiResponse::fail('INVALID_STATE', $e->getMessage(), 422);
        }

        return ApiResponse::ok($updated);
    }

    public function reject(Request $request, Admission $admission): JsonResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:500'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $updated = $this->admissions->reject($admission, $actor, (string) $validated['rejection_reason']);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::fail('INVALID_STATE', $e->getMessage(), 422);
        }

        return ApiResponse::ok($updated);
    }

    public function addFollowUp(Request $request, Admission $admission): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['required', 'string', 'max:1000'],
            'follow_up_date' => ['nullable', 'date'],
            'status' => ['required', 'in:pending,completed,cancelled'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        $followUp = $this->admissions->addFollowUp(
            $admission,
            $actor,
            (string) $validated['notes'],
            (string) $validated['status'],
            isset($validated['follow_up_date']) ? (string) $validated['follow_up_date'] : null,
        );

        return ApiResponse::ok($followUp, [], 201);
    }

    public function finalizeAndApprove(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'admission_id' => ['required', 'integer', 'exists:admissions,id'],
            'create_student' => ['nullable', 'boolean'],
        ]);

        $admission = Admission::findOrFail((int) $validated['admission_id']);

        return $this->approve($request, $admission);
    }
}
