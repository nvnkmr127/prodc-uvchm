<?php

namespace App\Services\Learning;

use App\Models\Learner;
use App\Models\LearningCourse;
use App\Models\Student;
use App\Models\StudentCertificate;
use App\Services\NotificationService;
use App\Services\ResumeService;
use App\Support\SignedFile;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CertificateService
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly ResumeService $resumes,
    ) {}

    public function issueIfCompleted(Model $owner, LearningCourse $course): ?StudentCertificate
    {
        $existing = StudentCertificate::query()
            ->where('owner_type', $owner->getMorphClass())
            ->where('owner_id', $owner->getKey())
            ->where('course_id', $course->id)
            ->first();

        if ($existing) {
            return $existing;
        }

        $kind = $owner instanceof Learner ? 'online' : 'student';
        $code = strtoupper(Str::random(10));
        $recipientName = (string) $owner->getAttribute('name');

        $pdf = Pdf::loadView('certificates.completion', [
            'recipientName' => $recipientName,
            'courseTitle' => $course->title,
            'kind' => $kind,
            'verifyCode' => $code,
            'verifyUrl' => url("/verify/{$code}"),
            'issuedAt' => now('Asia/Kolkata'),
        ]);

        $r2Key = "certificates/{$kind}/{$owner->getKey()}/{$course->id}-{$code}.pdf";
        Storage::disk('r2')->put($r2Key, $pdf->output());

        $certificate = StudentCertificate::create([
            'owner_type' => $owner->getMorphClass(),
            'owner_id' => $owner->getKey(),
            'course_id' => $course->id,
            'kind' => $kind,
            'verify_code' => $code,
            'r2_key' => $r2Key,
            'issued_at' => now(),
        ]);

        if ($owner instanceof Student) {
            $resume = $this->resumes->getOrCreate($owner);
            $profile = $resume->profile ?? [];
            $certs = (array) ($profile['certificates'] ?? []);
            if (! in_array($course->title, $certs, true)) {
                $certs[] = $course->title;
                $profile['certificates'] = $certs;
                $resume->update(['profile' => $profile]);
            }
        }

        if ($owner instanceof Student || $owner instanceof Learner) {
            $this->notifications->notify(
                $owner,
                'certificate_issued',
                'Certificate ready',
                "Your certificate for {$course->title} is ready to download.",
                ['certificate_id' => $certificate->id, 'course_id' => $course->id],
                'learning',
            );
        }

        return $certificate;
    }

    public function signedUrl(StudentCertificate $certificate): ?string
    {
        if (! $certificate->r2_key) {
            return null;
        }

        return SignedFile::url($certificate->r2_key, 60);
    }
}
