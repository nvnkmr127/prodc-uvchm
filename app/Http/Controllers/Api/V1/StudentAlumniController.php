<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\AlumniAchievement;
use App\Models\Batch;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentAlumniController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $batch = trim((string) $request->query('batch', ''));
        $country = trim((string) $request->query('country', ''));
        $q = trim((string) $request->query('q', ''));

        $query = Student::query()
            ->where('status', 'graduated')
            ->where('alumni_status', 'approved')
            ->with([
                'alumniAchievements' => fn ($rel) => $rel->where('is_public', true)->latest('achieved_on'),
            ])
            ->orderBy('name');

        if ($batch !== '') {
            if (is_numeric($batch)) {
                $query->where('batch_id', (int) $batch);
            } else {
                $batchIds = Batch::query()->where('name', 'like', "%{$batch}%")->pluck('id');
                $query->whereIn('batch_id', $batchIds);
            }
        }

        if ($country !== '') {
            $query->where('alumni_country', 'like', "%{$country}%");
        }

        if ($q !== '') {
            $query->where(function ($sub) use ($q): void {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('current_employer', 'like', "%{$q}%")
                    ->orWhere('job_title', 'like', "%{$q}%")
                    ->orWhere('alumni_city', 'like', "%{$q}%");
            });
        }

        $paginator = $query->paginate(max(1, min(50, $request->integer('per_page', 20))));
        $students = collect($paginator->items());
        $batches = Batch::query()
            ->whereIn('id', $students->pluck('batch_id')->filter()->unique())
            ->with('course:id,name')
            ->get()
            ->keyBy('id');

        $items = $students->map(static function (Student $s) use ($batches): array {
            $batchModel = $s->batch_id !== null ? $batches->get((int) $s->batch_id) : null;

            return [
                'id' => $s->id,
                'name' => $s->name,
                'batch' => $batchModel?->name,
                'course' => $batchModel?->course?->name,
                'current_employer' => $s->current_employer,
                'job_title' => $s->job_title,
                'city' => $s->alumni_city,
                'country' => $s->alumni_country,
                'achievements' => $s->alumniAchievements->map(static fn (AlumniAchievement $a): array => [
                    'id' => $a->id,
                    'title' => $a->title,
                    'description' => $a->description,
                    'achieved_on' => $a->achieved_on?->toDateString(),
                ])->values()->all(),
            ];
        })->values()->all();

        return ApiResponse::ok($items, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function updateCareer(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'current_employer' => ['nullable', 'string', 'max:255'],
            'job_title' => ['nullable', 'string', 'max:255'],
            'alumni_city' => ['nullable', 'string', 'max:120'],
            'alumni_country' => ['nullable', 'string', 'max:120'],
        ]);

        /** @var Student $student */
        $student = $request->user();

        $payload = [
            'current_employer' => $validated['current_employer'] ?? $student->current_employer,
            'job_title' => $validated['job_title'] ?? $student->job_title,
            'alumni_city' => $validated['alumni_city'] ?? $student->alumni_city,
            'alumni_country' => $validated['alumni_country'] ?? $student->alumni_country,
        ];

        if ($student->alumni_status !== 'approved') {
            $payload['alumni_status'] = 'pending';
        }

        $student->update($payload);

        return ApiResponse::ok([
            'id' => $student->id,
            'current_employer' => $student->current_employer,
            'job_title' => $student->job_title,
            'city' => $student->alumni_city,
            'country' => $student->alumni_country,
            'alumni_status' => $student->alumni_status,
        ]);
    }

    public function storeAchievement(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1500'],
            'achieved_on' => ['nullable', 'date'],
            'is_public' => ['sometimes', 'boolean'],
        ]);

        /** @var Student $student */
        $student = $request->user();

        $achievement = AlumniAchievement::create([
            'student_id' => $student->id,
            'title' => (string) $validated['title'],
            'description' => $validated['description'] ?? null,
            'achieved_on' => $validated['achieved_on'] ?? null,
            'is_public' => (bool) ($validated['is_public'] ?? true),
        ]);

        return ApiResponse::ok($achievement, [], 201);
    }
}
