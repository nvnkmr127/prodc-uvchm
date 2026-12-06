<?php

namespace App\Services;

use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\User;
use App\Support\SignedFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StudentDocumentService
{
    public function upload(Student $student, string $type, UploadedFile $file): StudentDocument
    {
        $ext = $file->getClientOriginalExtension() ?: 'bin';
        $key = "students/{$student->id}/documents/".Str::uuid().".{$ext}";

        Storage::disk('r2')->put($key, $file->getContent());

        return StudentDocument::create([
            'student_id' => $student->id,
            'type' => $type,
            'r2_key' => $key,
            'mime' => (string) ($file->getMimeType() ?: $file->getClientMimeType()),
            'size' => (int) $file->getSize(),
            'status' => 'pending',
        ]);
    }

    public function signedUrl(StudentDocument $document): string
    {
        return SignedFile::url($document->r2_key, 60);
    }

    public function review(StudentDocument $document, User $reviewer, string $status, ?string $remarks = null): StudentDocument
    {
        $document->update([
            'status' => $status,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'remarks' => $remarks,
        ]);

        $student = $document->student;
        if ($student) {
            $label = strtoupper($document->type);
            $title = $status === 'approved' ? 'Document approved' : 'Document rejected';
            $body = $status === 'approved'
                ? "Your {$label} document has been approved."
                : "Your {$label} document was rejected.".($remarks ? " Reason: {$remarks}" : '');

            app(NotificationService::class)->notify(
                $student,
                'document_reviewed',
                $title,
                $body,
                ['document_id' => $document->id, 'status' => $status],
                'account'
            );
        }

        return $document->fresh(['reviewer:id,name']) ?? $document;
    }
}
