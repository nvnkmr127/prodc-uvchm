<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\PlacementApplication;
use App\Models\PlacementOpportunity;
use App\Models\Student;
use App\Services\PlacementService;
use App\Services\ReadinessScoreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class StudentPlacementController extends Controller
{
    public function __construct(
        private readonly PlacementService $placements,
    ) {}

    public function opportunities(Request $request): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->user();
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        return ApiResponse::ok($this->placements->listOpportunitiesForStudent($student));
    }

    public function apply(Request $request, PlacementOpportunity $opportunity): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->user();
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        try {
            $application = $this->placements->apply($student, $opportunity);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::fail('INELIGIBLE', $e->getMessage(), 422);
        }

        return ApiResponse::ok($application, [], 201);
    }

    public function applications(Request $request): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->user();
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        $rows = PlacementApplication::query()
            ->where('student_id', $student->id)
            ->with('opportunity')
            ->latest('id')
            ->get()
            ->map(fn (PlacementApplication $app) => [
                'id' => $app->id,
                'opportunity_id' => $app->opportunity_id,
                'title' => $app->opportunity?->title,
                'employer' => $app->opportunity?->employer,
                'country' => $app->opportunity?->country,
                'type' => $app->opportunity?->type,
                'status' => $app->status,
                'remarks' => $app->remarks,
                'has_offer' => (bool) $app->offer_r2_key,
                'applied_at' => $app->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return ApiResponse::ok($rows);
    }

    public function offerUrl(Request $request, PlacementApplication $application): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->user();
        if (! $student || (int) $application->student_id !== (int) $student->id) {
            return ApiResponse::fail('FORBIDDEN', 'Unauthorized.', 403);
        }

        $url = $this->placements->offerSignedUrl($application);
        if (! $url) {
            return ApiResponse::fail('NOT_FOUND', 'Offer letter not available.', 404);
        }

        return ApiResponse::ok(['url' => $url, 'expires_in' => 60]);
    }

    public function readinessScore(Request $request, ReadinessScoreService $readiness): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->user();
        if (! $student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        return ApiResponse::ok($readiness->calculate($student));
    }
}
