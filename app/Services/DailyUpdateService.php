<?php

namespace App\Services;

use App\Models\DailyUpdate;
use App\Models\DailyUpdateRead;
use App\Models\Student;
use App\Models\User;
use App\Support\SignedFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DailyUpdateService
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function post(
        User $faculty,
        int $batchId,
        ?int $subjectId,
        string $title,
        string $body,
        array $files = [],
    ): DailyUpdate {
        $attachments = [];
        foreach ($files as $file) {
            $ext = $file->getClientOriginalExtension() ?: 'bin';
            $key = "daily-updates/{$batchId}/".Str::uuid().".{$ext}";
            Storage::disk('r2')->put($key, $file->getContent());

            $attachments[] = [
                'key' => $key,
                'name' => $file->getClientOriginalName(),
                'mime' => (string) ($file->getMimeType() ?: $file->getClientMimeType()),
                'size' => (int) $file->getSize(),
            ];
        }

        $update = DailyUpdate::create([
            'batch_id' => $batchId,
            'subject_id' => $subjectId,
            'faculty_id' => $faculty->id,
            'title' => $title,
            'body' => $body,
            'attachments' => $attachments,
            'published_at' => now(),
        ]);

        $students = Student::query()
            ->where('batch_id', $batchId)
            ->where('status', 'active')
            ->get();

        if ($students->isNotEmpty()) {
            $this->notifications->notify(
                $students,
                'daily_update',
                $title,
                Str::limit($body, 120),
                ['daily_update_id' => $update->id, 'batch_id' => $batchId],
                'classes',
            );
        }

        return $update;
    }

    /**
     * Paginated daily updates feed for a student's batch, with read status.
     *
     * @return LengthAwarePaginator<DailyUpdate>
     */
    public function feedForStudent(Student $student, ?int $subjectId = null, int $perPage = 20): LengthAwarePaginator
    {
        $perPage = max(1, min(50, $perPage));

        $query = DailyUpdate::query()
            ->where('batch_id', $student->batch_id ?? 0)
            ->with(['subject:id,name,code', 'faculty:id,name'])
            ->withExists([
                'reads as is_read' => fn ($q) => $q->where('student_id', $student->id),
            ])
            ->latest('published_at')
            ->latest('id');

        if ($subjectId !== null) {
            $query->where('subject_id', $subjectId);
        }

        return $query->paginate($perPage);
    }

    public function markRead(DailyUpdate $update, Student $student): DailyUpdateRead
    {
        return DailyUpdateRead::firstOrCreate(
            ['daily_update_id' => $update->id, 'student_id' => $student->id],
            ['read_at' => now()],
        );
    }

    public function attachmentUrl(DailyUpdate $update, int $index): ?string
    {
        $attachments = $update->attachments ?? [];
        $item = $attachments[$index] ?? null;
        if (! is_array($item) || empty($item['key'])) {
            return null;
        }

        return SignedFile::url((string) $item['key'], 60);
    }
}
