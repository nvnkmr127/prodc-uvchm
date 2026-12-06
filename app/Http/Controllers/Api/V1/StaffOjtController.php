<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\OjtLogbook;
use App\Models\User;
use App\Services\OjtService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffOjtController extends Controller
{
    public function __construct(
        private readonly OjtService $ojt,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = OjtLogbook::query()
            ->with(['student:id,name,enrollment_number', 'approver:id,name'])
            ->orderByDesc('log_date')
            ->orderByDesc('id')
            ->limit(50);

        if ($request->boolean('pending')) {
            $query->whereNull('approved_by');
        }

        return ApiResponse::ok($query->get());
    }

    public function approve(Request $request, OjtLogbook $log): JsonResponse
    {
        /** @var User $staff */
        $staff = $request->user();
        $approved = $this->ojt->approve($log, $staff);

        return ApiResponse::ok($this->ojt->formatLog($approved));
    }
}
