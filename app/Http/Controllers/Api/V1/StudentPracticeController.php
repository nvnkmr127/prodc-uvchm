<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\AiPracticeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentPracticeController extends Controller
{
    public function summary(Request $request, AiPracticeService $service): JsonResponse
    {
        return ApiResponse::ok($service->summary($request->user()));
    }
}
