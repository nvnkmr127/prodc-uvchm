<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Batch;
use App\Services\AiPracticeService;
use Illuminate\Http\JsonResponse;

class StaffPracticeController extends Controller
{
    public function weakTopics(Batch $batch, AiPracticeService $service): JsonResponse
    {
        return ApiResponse::ok(['batch_id' => $batch->id] + $service->batchWeakTopics($batch->id));
    }
}
