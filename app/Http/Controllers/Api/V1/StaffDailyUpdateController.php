<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDailyUpdateRequest;
use App\Http\Responses\ApiResponse;
use App\Models\DailyUpdate;
use App\Models\User;
use App\Services\DailyUpdateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class StaffDailyUpdateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DailyUpdate::query()->latest('published_at')->limit(50);

        if ($request->filled('batch_id')) {
            $query->where('batch_id', (int) $request->input('batch_id'));
        }

        return ApiResponse::ok($query->get());
    }

    public function store(StoreDailyUpdateRequest $request, DailyUpdateService $service): JsonResponse
    {
        /** @var User $faculty */
        $faculty = $request->user();
        $validated = $request->validated();

        /** @var array<int, UploadedFile> $files */
        $files = $request->file('attachments', []);

        $update = $service->post(
            $faculty,
            (int) $validated['batch_id'],
            isset($validated['subject_id']) ? (int) $validated['subject_id'] : null,
            (string) $validated['title'],
            (string) $validated['body'],
            $files,
        );

        return ApiResponse::ok($update, [], 201);
    }
}
