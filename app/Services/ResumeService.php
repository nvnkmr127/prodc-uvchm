<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\OjtLogbook;
use App\Models\Student;
use App\Models\StudentResume;
use App\Support\SignedFile;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ResumeService
{
    public const MAX_TEMPLATES = 12;

    public function getOrCreate(Student $student): StudentResume
    {
        $existing = StudentResume::where('student_id', $student->id)->first();
        if ($existing) {
            return $existing;
        }

        return StudentResume::create([
            'student_id' => $student->id,
            'profile' => $this->autofillProfile($student),
            'template_no' => 1,
        ]);
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    public function updateProfile(Student $student, array $profile, ?int $templateNo = null): StudentResume
    {
        $resume = $this->getOrCreate($student);
        $updates = ['profile' => $profile];
        if ($templateNo !== null) {
            $updates['template_no'] = max(1, min(self::MAX_TEMPLATES, $templateNo));
        }

        $resume->update($updates);

        return $resume->fresh() ?? $resume;
    }

    public function polishWithAi(Student $student): StudentResume
    {
        $resume = $this->getOrCreate($student);

        // Saved once: do not re-call OpenRouter if already generated.
        if ($resume->ai_generated_at !== null && ! empty($resume->ai_summary)) {
            return $resume;
        }

        $apiKey = (string) config('services.openrouter.key', '');
        if ($apiKey === '') {
            throw new RuntimeException('OpenRouter API key is not configured.');
        }

        $profile = $resume->profile ?? $this->autofillProfile($student);
        $baseUrl = rtrim((string) config('services.openrouter.base_url', 'https://openrouter.ai/api/v1'), '/');
        $model = (string) config('services.openrouter.model', 'meta-llama/llama-3.1-8b-instruct:free');

        $response = Http::timeout(20)
            ->withToken($apiKey)
            ->post("{$baseUrl}/chat/completions", [
                'model' => $model,
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'You are a hospitality career coach. Write a concise, ATS-friendly 3-sentence career summary and 3 action-verb bullet points for a hotel management student resume. Plain text only.',
                    ],
                    [
                        'role' => 'user',
                        'content' => json_encode($profile, JSON_THROW_ON_ERROR),
                    ],
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('OpenRouter polish request failed.');
        }

        $summary = trim((string) data_get($response->json(), 'choices.0.message.content', ''));
        if ($summary === '') {
            throw new RuntimeException('OpenRouter returned an empty summary.');
        }

        $resume->update([
            'ai_summary' => $summary,
            'ai_generated_at' => now(),
        ]);

        return $resume->fresh() ?? $resume;
    }

    /**
     * @return array{template_no: int, r2_key: string, url: string, expires_in: int}
     */
    public function renderPdfToR2(Student $student, ?int $templateNo = null): array
    {
        $resume = $this->getOrCreate($student);
        $template = max(1, min(self::MAX_TEMPLATES, $templateNo ?? (int) $resume->template_no));

        $pdf = Pdf::loadView('resumes.ats', [
            'student' => $student,
            'resume' => $resume,
            'profile' => $resume->profile ?? $this->autofillProfile($student),
            'templateNo' => $template,
        ]);

        $key = "resumes/{$student->id}/resume-t{$template}.pdf";
        Storage::disk('r2')->put($key, $pdf->output());

        $resume->update([
            'template_no' => $template,
            'r2_key' => $key,
        ]);

        return [
            'template_no' => $template,
            'r2_key' => $key,
            'url' => SignedFile::url($key, 60),
            'expires_in' => 60,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function autofillProfile(Student $student): array
    {
        $totalAttendance = Attendance::query()->where('student_id', $student->id)->count();
        $presentAttendance = $totalAttendance > 0
            ? Attendance::query()->where('student_id', $student->id)->whereIn('status', ['present', 'late', 'half_day'])->count()
            : 0;

        $ojtLogs = OjtLogbook::query()
            ->where('student_id', $student->id)
            ->select(['hotel', 'department', 'log_date'])
            ->orderByDesc('log_date')
            ->limit(10)
            ->get()
            ->unique(fn (OjtLogbook $l) => $l->hotel.'|'.$l->department)
            ->map(fn (OjtLogbook $l) => [
                'hotel' => $l->hotel,
                'department' => $l->department,
                'date' => $l->log_date->format('Y-m-d'),
            ])
            ->values()
            ->all();

        return [
            'full_name' => $student->name,
            'email' => $student->email,
            'phone' => $student->student_mobile,
            'course' => $student->course?->name ?? 'Hospitality Management',
            'enrollment_number' => $student->enrollment_number,
            'attendance_percentage' => $totalAttendance > 0 ? round(($presentAttendance / $totalAttendance) * 100, 1) : null,
            'headline' => 'Hospitality & Hotel Management Candidate',
            'skills' => ['Front Office Operations', 'Food & Beverage Service', 'Housekeeping', 'Guest Relations'],
            'ojt_experience' => $ojtLogs,
            'languages' => ['English', 'Telugu'],
        ];
    }
}
