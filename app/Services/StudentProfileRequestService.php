<?php

namespace App\Services;

use App\Models\Student;
use App\Models\StudentPortalActivityLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StudentProfileRequestService
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function submit(Student $student, string $fieldGroup, array $input, ?UploadedFile $photo = null): int
    {
        $newData = [];
        $proofFile = null;

        if ($fieldGroup === 'photo' && $photo !== null) {
            $filename = 'temp_'.Str::random(40).'.'.$photo->getClientOriginalExtension();
            $path = 'private/temp_uploads/'.$filename;
            Storage::put($path, $photo->getContent());
            $newData = ['photo_preview' => $filename];
            $proofFile = $path;
        } elseif ($fieldGroup === 'address') {
            $newData = ['address' => (string) ($input['address'] ?? '')];
        } elseif ($fieldGroup === 'personal') {
            $newData = [
                'type' => (string) ($input['mobile_type'] ?? 'student'),
                'mobile' => (string) ($input['mobile_number'] ?? ''),
            ];
        } elseif ($fieldGroup === 'dob') {
            $newData = ['dob' => (string) ($input['dob'] ?? '')];
        }

        $id = (int) DB::table('student_profile_requests')->insertGetId([
            'student_id' => $student->id,
            'field_group' => $fieldGroup,
            'new_data' => json_encode($newData),
            'proof_file' => $proofFile,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        StudentPortalActivityLog::logActivity($student->id, 'profile_update_request', [
            'field_group' => $fieldGroup,
        ]);

        $approvers = User::permission('manage students')->get();
        if ($approvers->isNotEmpty()) {
            app(NotificationService::class)->notify(
                $approvers,
                'profile_request_submitted',
                'Profile change request',
                "{$student->name} requested a {$fieldGroup} update.",
                ['request_id' => $id, 'student_id' => $student->id],
                'approvals',
            );
        }

        return $id;
    }
}
