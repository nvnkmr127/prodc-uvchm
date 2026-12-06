<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePlacementOpportunityRequest;
use App\Http\Responses\ApiResponse;
use App\Models\PlacementApplication;
use App\Models\PlacementOpportunity;
use App\Models\User;
use App\Services\PlacementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class StaffPlacementController extends Controller
{
    public function __construct(
        private readonly PlacementService $placements,
    ) {}

    public function index(): JsonResponse
    {
        $opportunities = PlacementOpportunity::query()
            ->withCount('applications')
            ->latest('id')
            ->limit(50)
            ->get();

        return ApiResponse::ok($opportunities);
    }

    public function store(StorePlacementOpportunityRequest $request): JsonResponse
    {
        /** @var User $staff */
        $staff = $request->user();
        $opportunity = $this->placements->createOpportunity($staff, $request->validated());

        return ApiResponse::ok($opportunity, [], 201);
    }

    public function updateApplicationStatus(Request $request, PlacementApplication $application): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:applied,shortlisted,interview,offered,placed,rejected'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'offer' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        /** @var UploadedFile|null $offerFile */
        $offerFile = $request->file('offer');

        $updated = $this->placements->updateApplicationStatus(
            $application,
            (string) $validated['status'],
            $validated['remarks'] ?? null,
            $offerFile,
        );

        return ApiResponse::ok($updated);
    }
}
