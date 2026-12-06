<?php

namespace App\Services\Admissions;

use App\Models\Admission;
use App\Models\Course;
use App\Models\FollowUp;
use App\Models\Student;
use App\Models\User;
use App\Services\EnrollmentService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AdmissionService
{
    public function __construct(
        private readonly EnrollmentService $enrollment,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<Admission>
     */
    public function list(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $perPage = max(1, min(50, $perPage));
        $query = Admission::query()->with(['course', 'enquiry'])->latest('id');

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        if (! empty($filters['course_id'])) {
            $query->where('course_id', (int) $filters['course_id']);
        }

        if (! empty($filters['search'])) {
            $term = '%'.(string) $filters['search'].'%';
            $query->where(function ($q) use ($term) {
                $q->where('full_name', 'like', $term)
                    ->orWhere('phone_number', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        /** @var LengthAwarePaginator<Admission> */
        return $query->paginate($perPage);
    }

    public function approve(Admission $admission, User $actor, bool $createStudent = false): Admission
    {
        if ($admission->status !== 'pending') {
            throw new InvalidArgumentException('Only pending admissions can be approved.');
        }

        DB::transaction(function () use ($admission, $actor, $createStudent) {
            $admission->update([
                'status' => 'approved',
                'approved_at' => now(),
                'approved_by' => $actor->id,
            ]);

            if ($createStudent) {
                $this->createStudentFromAdmission($admission);
            }

            FollowUp::create([
                'admission_id' => $admission->id,
                'user_id' => $actor->id,
                'follow_up_date' => now(),
                'notes' => 'Admission approved and processed.',
                'status' => 'completed',
            ]);
        });

        return $admission->fresh(['course', 'enquiry', 'followUps']) ?? $admission;
    }

    public function reject(Admission $admission, User $actor, string $reason): Admission
    {
        if ($admission->status !== 'pending') {
            throw new InvalidArgumentException('Only pending admissions can be rejected.');
        }

        DB::transaction(function () use ($admission, $actor, $reason) {
            $admission->update([
                'status' => 'rejected',
                'rejected_at' => now(),
                'rejected_by' => $actor->id,
                'rejection_reason' => $reason,
            ]);

            FollowUp::create([
                'admission_id' => $admission->id,
                'user_id' => $actor->id,
                'follow_up_date' => now(),
                'notes' => 'Admission rejected. Reason: '.$reason,
                'status' => 'completed',
            ]);
        });

        return $admission->fresh(['course', 'enquiry', 'followUps']) ?? $admission;
    }

    public function addFollowUp(Admission $admission, User $actor, string $notes, string $status, ?string $followUpDate = null): FollowUp
    {
        return FollowUp::create([
            'admission_id' => $admission->id,
            'user_id' => $actor->id,
            'follow_up_date' => $followUpDate ?? now(),
            'notes' => $notes,
            'status' => $status,
        ]);
    }

    private function createStudentFromAdmission(Admission $admission): void
    {
        $course = $admission->course;
        $enrollmentNumber = $course instanceof Course
            ? $this->enrollment->generateForCourse($course)
            : null;

        Student::create([
            'name' => $admission->full_name,
            'email' => $admission->email,
            'phone_number' => $admission->phone_number,
            'address' => $admission->address,
            'date_of_birth' => $admission->date_of_birth,
            'guardian_name' => $admission->getAttribute('guardian_name'),
            'guardian_phone' => $admission->getAttribute('guardian_phone'),
            'enrollment_number' => $enrollmentNumber,
            'course_id' => $admission->course_id,
            'admission_date' => now(),
            'status' => 'active',
            'batch_id' => null,
        ]);
    }
}
