<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\GlobalSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GlobalSearchController extends Controller
{
    public function search(Request $request, GlobalSearchService $searchService): JsonResponse
    {
        $results = $searchService->search((string) $request->input('q', ''));

        return response()->json($results);
    }
}
