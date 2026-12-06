<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDailyUpdateRequest;
use App\Models\Batch;
use App\Models\DailyUpdate;
use App\Models\Subject;
use App\Models\User;
use App\Services\DailyUpdateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;

class DailyUpdateWebController extends Controller
{
    public function index(): View
    {
        $batches = Batch::orderBy('name')->get(['id', 'name']);
        $subjects = Subject::orderBy('name')->get(['id', 'name']);
        $updates = DailyUpdate::with(['batch:id,name', 'subject:id,name', 'faculty:id,name'])
            ->latest('published_at')
            ->limit(30)
            ->get();

        return view('admin.daily_updates.index', compact('batches', 'subjects', 'updates'));
    }

    public function store(StoreDailyUpdateRequest $request, DailyUpdateService $service): RedirectResponse
    {
        /** @var User $faculty */
        $faculty = auth()->user();
        $validated = $request->validated();

        /** @var array<int, UploadedFile> $files */
        $files = $request->file('attachments', []);

        $service->post(
            $faculty,
            (int) $validated['batch_id'],
            isset($validated['subject_id']) ? (int) $validated['subject_id'] : null,
            (string) $validated['title'],
            (string) $validated['body'],
            $files,
        );

        return back()->with('success', 'Daily update posted and students notified.');
    }
}
