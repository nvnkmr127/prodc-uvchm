<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Announcement;
use App\Models\User;
use App\Services\AnnouncementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StaffAnnouncementController extends Controller
{
    public function __construct(
        private readonly AnnouncementService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min(50, $request->integer('per_page', 20)));
        $paginator = Announcement::query()
            ->with('creator:id,name')
            ->latest('id')
            ->paginate($perPage);

        return ApiResponse::ok($paginator->items(), [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:2000'],
            'audience' => ['required', 'array'],
            'audience.all' => ['sometimes', 'boolean'],
            'audience.batches' => ['sometimes', 'array'],
            'audience.batches.*' => ['integer', 'min:1'],
            'audience.courses' => ['sometimes', 'array'],
            'audience.courses.*' => ['integer', 'min:1'],
            'audience.roles' => ['sometimes', 'array'],
            'audience.roles.*' => ['string', 'max:100'],
            'channel' => ['nullable', 'string', Rule::in(array_keys((array) config('push.channels', [])))],
            'send_at' => ['nullable', 'date'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $announcement = $this->service->createAndMaybeDispatch($user, $validated);

        return ApiResponse::ok($announcement->load('creator:id,name'), [], 201);
    }

    public function pushStats(): JsonResponse
    {
        return ApiResponse::ok($this->service->pushStats());
    }
}
