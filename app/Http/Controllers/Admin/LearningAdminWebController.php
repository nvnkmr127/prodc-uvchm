<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LearningCourse;
use App\Models\LearningLesson;
use App\Models\LearningModule;
use App\Services\Learning\ContentKeyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LearningAdminWebController extends Controller
{
    public function index(): View
    {
        $courses = LearningCourse::query()
            ->withCount(['modules', 'enrollments'])
            ->latest('id')
            ->get();

        return view('admin.learning.index', compact('courses'));
    }

    public function show(LearningCourse $course): View
    {
        $course->load(['modules.lessons']);

        return view('admin.learning.show', compact('course'));
    }

    public function storeCourse(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'validity_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        $course = LearningCourse::create([
            'title' => (string) $validated['title'],
            'slug' => Str::slug((string) $validated['title']).'-'.Str::lower(Str::random(4)),
            'description' => $validated['description'] ?? null,
            'price' => (float) $validated['price'],
            'validity_days' => (int) ($validated['validity_days'] ?? 365),
            'is_published' => false,
        ]);

        return redirect()->route('admin.learning.show', $course)->with('success', 'Course created.');
    }

    public function togglePublish(LearningCourse $course): RedirectResponse
    {
        $course->update(['is_published' => ! $course->is_published]);

        return redirect()->back()->with('success', $course->is_published ? 'Course published.' : 'Course unpublished.');
    }

    public function storeModule(Request $request, LearningCourse $course): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'position' => ['nullable', 'integer', 'min:1'],
        ]);

        $course->modules()->create([
            'title' => (string) $validated['title'],
            'position' => (int) ($validated['position'] ?? ($course->modules()->count() + 1)),
        ]);

        return redirect()->back()->with('success', 'Module added.');
    }

    public function storeLesson(Request $request, LearningModule $module): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:video,audio,textbook'],
            'duration_seconds' => ['nullable', 'integer', 'min:0'],
            'is_free_preview' => ['nullable', 'boolean'],
            'file' => ['nullable', 'file', 'max:512000'],
        ]);

        $lesson = $module->lessons()->create([
            'title' => (string) $validated['title'],
            'type' => (string) $validated['type'],
            'position' => $module->lessons()->count() + 1,
            'duration_seconds' => (int) ($validated['duration_seconds'] ?? 0),
            'is_free_preview' => $request->boolean('is_free_preview'),
            'packaging_status' => 'pending',
        ]);

        /** @var UploadedFile|null $file */
        $file = $request->file('file');
        if ($file !== null) {
            if ($lesson->type === 'textbook') {
                $encrypted = ContentKeyService::encryptTextbookBytes($file->getContent());
                $prefix = "textbooks/{$module->course_id}/lesson-{$lesson->id}";
                Storage::disk('r2')->put("{$prefix}/book.enc", $encrypted['ciphertext']);
                $lesson->update([
                    'r2_prefix' => $prefix,
                    'encryption_key' => $encrypted['key_hex'],
                    'encryption_iv' => $encrypted['iv_b64'],
                    'packaging_status' => 'ready',
                ]);
            } else {
                $prefix = "{$lesson->type}s/{$module->course_id}/lesson-{$lesson->id}";
                $ext = $file->getClientOriginalExtension() ?: 'mp4';
                Storage::disk('r2')->put("{$prefix}/source.{$ext}", $file->getContent());
                $lesson->update([
                    'r2_prefix' => $prefix,
                    'packaging_status' => 'pending',
                ]);
            }
        }

        return redirect()->back()->with('success', 'Lesson added.');
    }

    public function markReady(Request $request, LearningLesson $lesson): RedirectResponse
    {
        $validated = $request->validate([
            'encryption_key' => ['required', 'string', 'min:16', 'max:128'],
            'r2_prefix' => ['nullable', 'string', 'max:500'],
        ]);

        $lesson->update([
            'encryption_key' => (string) $validated['encryption_key'],
            'r2_prefix' => $validated['r2_prefix'] ?? $lesson->r2_prefix,
            'packaging_status' => 'ready',
        ]);

        return redirect()->back()->with('success', 'Lesson marked ready.');
    }
}
