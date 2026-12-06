<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Batch;
use App\Models\Course;
use App\Models\User;
use App\Services\AnnouncementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class AnnouncementWebController extends Controller
{
    public function __construct(
        private readonly AnnouncementService $service,
    ) {}

    public function index(Request $request): View
    {
        $announcements = Announcement::query()
            ->with('creator:id,name')
            ->latest('id')
            ->paginate(20);

        $batches = Batch::query()->orderBy('name')->get(['id', 'name']);
        $courses = Course::query()->orderBy('name')->get(['id', 'name']);
        $roles = Role::query()->orderBy('name')->pluck('name');

        /** @var User|null $user */
        $user = $request->user();
        $pushStats = ($user !== null && $user->can('manage settings'))
            ? $this->service->pushStats()
            : null;

        return view('admin.announcements.index', compact(
            'announcements',
            'batches',
            'courses',
            'roles',
            'pushStats',
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:2000'],
            'all' => ['sometimes', 'boolean'],
            'batches' => ['sometimes', 'array'],
            'batches.*' => ['integer', 'min:1'],
            'courses' => ['sometimes', 'array'],
            'courses.*' => ['integer', 'min:1'],
            'roles' => ['sometimes', 'array'],
            'roles.*' => ['string', 'max:100'],
            'channel' => ['nullable', 'string', Rule::in(array_keys((array) config('push.channels', [])))],
            'send_at' => ['nullable', 'date'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $announcement = $this->service->createAndMaybeDispatch($user, [
            'title' => (string) $validated['title'],
            'body' => (string) $validated['body'],
            'audience' => [
                'all' => (bool) ($validated['all'] ?? false),
                'batches' => $validated['batches'] ?? [],
                'courses' => $validated['courses'] ?? [],
                'roles' => $validated['roles'] ?? [],
            ],
            'channel' => $validated['channel'] ?? 'announcements',
            'send_at' => $validated['send_at'] ?? null,
        ]);

        $status = $announcement->sent_at !== null
            ? "Announcement sent to {$announcement->recipients_count} recipient(s)."
            : 'Announcement scheduled.';

        return redirect()->route('admin.announcements.index')->with('success', $status);
    }
}
