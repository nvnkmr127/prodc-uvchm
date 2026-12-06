<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreMarkRequest;
use App\Http\Requests\Api\V1\StoreSyllabusItemRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Mark;
use App\Models\SyllabusItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffAcademicsController extends Controller
{
    public function storeSyllabus(StoreSyllabusItemRequest $request): JsonResponse
    {
        $data = $request->validated();
        $item = SyllabusItem::create([
            ...$data,
            'unit_number' => $data['unit_number'] ?? 1,
            'is_practical' => (bool) ($data['is_practical'] ?? false),
        ]);

        return ApiResponse::ok($item->load(['subject:id,name,code', 'term:id,name']), [], 201);
    }

    public function toggleSyllabusComplete(Request $request, SyllabusItem $item): JsonResponse
    {
        $completed = $request->boolean('is_completed', ! $item->is_completed);

        $item->forceFill([
            'is_completed' => $completed,
            'completed_at' => $completed ? now('Asia/Kolkata') : null,
            'completed_by' => $completed ? $request->user()?->id : null,
        ])->save();

        return ApiResponse::ok($item->fresh());
    }

    public function storeMark(StoreMarkRequest $request): JsonResponse
    {
        $data = $request->validated();
        $mark = Mark::create([
            ...$data,
            'recorded_by' => $request->user()?->id,
            'assessed_at' => $data['assessed_at'] ?? now('Asia/Kolkata')->toDateString(),
        ]);

        return ApiResponse::ok($mark->load(['subject:id,name,code', 'term:id,name']), [], 201);
    }
}
