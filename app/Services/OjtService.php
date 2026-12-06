<?php

namespace App\Services;

use App\Models\OjtLogbook;
use App\Models\Student;
use App\Models\User;
use App\Support\SignedFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class OjtService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function listForStudent(Student $student): array
    {
        return OjtLogbook::query()
            ->where('student_id', $student->id)
            ->with('approver:id,name')
            ->orderByDesc('log_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (OjtLogbook $log) => $this->formatLog($log))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createLog(Student $student, array $data): OjtLogbook
    {
        return OjtLogbook::create([
            'student_id' => $student->id,
            'hotel' => (string) $data['hotel'],
            'department' => (string) $data['department'],
            'log_date' => $data['log_date'],
            'activities' => (string) $data['activities'],
        ]);
    }

    public function uploadSignoffPhoto(OjtLogbook $log, UploadedFile $file): OjtLogbook
    {
        $ext = $file->getClientOriginalExtension() ?: 'jpg';
        $key = "ojt-signoffs/{$log->student_id}/".Str::uuid().".{$ext}";

        Storage::disk('r2')->put($key, $file->getContent());

        if ($log->supervisor_photo_r2_key) {
            Storage::disk('r2')->delete($log->supervisor_photo_r2_key);
        }

        $log->update(['supervisor_photo_r2_key' => $key]);

        return $log->fresh() ?? $log;
    }

    public function approve(OjtLogbook $log, User $staff): OjtLogbook
    {
        $log->update([
            'approved_by' => $staff->id,
            'approved_at' => now(),
        ]);

        return $log->fresh() ?? $log;
    }

    public function signedPhotoUrl(OjtLogbook $log): ?string
    {
        if (! $log->supervisor_photo_r2_key) {
            return null;
        }

        return SignedFile::url($log->supervisor_photo_r2_key, 60);
    }

    /**
     * @return array<string, mixed>
     */
    public function formatLog(OjtLogbook $log): array
    {
        return [
            'id' => $log->id,
            'student_id' => $log->student_id,
            'hotel' => $log->hotel,
            'department' => $log->department,
            'log_date' => $log->log_date->format('Y-m-d'),
            'activities' => $log->activities,
            'has_signoff_photo' => (bool) $log->supervisor_photo_r2_key,
            'is_approved' => $log->approved_by !== null,
            'approved_by_name' => $log->approver?->name,
            'approved_at' => $log->approved_at?->toIso8601String(),
        ];
    }
}
