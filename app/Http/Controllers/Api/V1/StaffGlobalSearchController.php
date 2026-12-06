<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\GlobalSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffGlobalSearchController extends Controller
{
    public function search(Request $request, GlobalSearchService $searchService): JsonResponse
    {
        $results = $searchService->search((string) $request->input('q', ''));

        return ApiResponse::ok($results);
    }

    public function serverTime(): JsonResponse
    {
        $now = now('Asia/Kolkata');

        return ApiResponse::ok([
            'server_time' => $now->toIso8601String(),
            'timezone' => 'Asia/Kolkata',
        ]);
    }
}
