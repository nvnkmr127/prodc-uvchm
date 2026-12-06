<?php

namespace App\Services\Admissions;

use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Models\Student;
use App\Models\User;
use App\Services\LeadDistributionService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class EnquiryService
{
    public function __construct(
        private readonly LeadDistributionService $leadDistribution,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<Enquiry>
     */
    public function list(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $perPage = max(1, min(50, $perPage));

        $query = Enquiry::query()
            ->with(['course:id,name', 'assignedTo:id,name'])
            ->latest('id');

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        if (! empty($filters['course_id'])) {
            $query->where('course_id', (int) $filters['course_id']);
        }

        if (! empty($filters['source'])) {
            $query->where('source', (string) $filters['source']);
        }

        if (! empty($filters['assigned_to_user_id'])) {
            $query->where('assigned_to_user_id', (int) $filters['assigned_to_user_id']);
        }

        if (! empty($filters['search'])) {
            $term = '%'.(string) $filters['search'].'%';
            $query->where(function ($q) use ($term) {
                $q->where('student_name', 'like', $term)
                    ->orWhere('phone_number', 'like', $term)
                    ->orWhere('source', 'like', $term);
            });
        }

        /** @var LengthAwarePaginator<Enquiry> */
        return $query->paginate($perPage);
    }

    /**
     * @return array{duplicate: bool, type?: string, message?: string, record_id?: int}
     */
    public function checkDuplicateMobile(string $phone): array
    {
        $cleanPhone = (string) preg_replace('/[^0-9]/', '', $phone);
        $suffix = strlen($cleanPhone) >= 10 ? substr($cleanPhone, -10) : $cleanPhone;

        if ($suffix === '') {
            return ['duplicate' => false];
        }

        $duplicateEnquiry = Enquiry::where('phone_number', 'LIKE', "%{$suffix}")->first();
        if ($duplicateEnquiry) {
            return [
                'duplicate' => true,
                'type' => 'enquiry',
                'record_id' => $duplicateEnquiry->id,
                'message' => "A lead already exists for this number ({$duplicateEnquiry->student_name}).",
            ];
        }

        $duplicateStudent = Student::where('student_mobile', 'LIKE', "%{$suffix}")
            ->orWhere('father_mobile', 'LIKE', "%{$suffix}")
            ->first();
        if ($duplicateStudent) {
            return [
                'duplicate' => true,
                'type' => 'student',
                'record_id' => $duplicateStudent->id,
                'message' => "This number is already registered to student '{$duplicateStudent->name}'.",
            ];
        }

        return ['duplicate' => false];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Enquiry
    {
        $dup = $this->checkDuplicateMobile((string) $data['phone_number']);
        if ($dup['duplicate']) {
            throw new InvalidArgumentException((string) ($dup['message'] ?? 'Duplicate phone number.'));
        }

        $assignedTo = $data['assigned_to_user_id'] ?? $this->leadDistribution->getNextCounselorId() ?? $actor->id;
        unset($data['assigned_to_user_id']);

        return Enquiry::create($data + [
            'assigned_to_user_id' => $assignedTo,
            'status' => $data['status'] ?? 'New',
        ]);
    }

    public function quickUpdate(Enquiry $enquiry, string $field, mixed $value): Enquiry
    {
        if ($field === 'next_follow_up_date') {
            $value = $value ? Carbon::parse((string) $value)->format('Y-m-d') : null;
            if ($value && $enquiry->status === 'New') {
                $enquiry->status = 'Contacted';
            }
        } elseif ($field === 'test_attended' || $field === 'include_uniform' || $field === 'include_books') {
            $value = ($value === null || $value === '') ? null : (int) $value;
        } elseif ($field === 'source') {
            $value = $value !== null ? trim((string) $value) : null;
        }

        $enquiry->setAttribute($field, $value);
        $enquiry->save();

        return $enquiry->fresh(['course', 'assignedTo']) ?? $enquiry;
    }

    public function addFollowUp(Enquiry $enquiry, User $actor, string $notes, ?string $followUpDate = null, ?string $nextFollowUpDate = null, ?string $status = null): FollowUp
    {
        $followUp = FollowUp::create([
            'enquiry_id' => $enquiry->id,
            'user_id' => $actor->id,
            'follow_up_date' => $followUpDate ?? now(),
            'notes' => $notes,
            'status' => $status ?? 'completed',
        ]);

        if ($nextFollowUpDate) {
            $enquiry->update([
                'next_follow_up_date' => Carbon::parse($nextFollowUpDate)->format('Y-m-d'),
                'status' => $enquiry->status === 'New' ? 'Contacted' : $enquiry->status,
            ]);
        }

        return $followUp;
    }

    /**
     * @return Collection<int, Enquiry>
     */
    public function ajaxSearch(string $term, int $limit = 15): Collection
    {
        if (trim($term) === '') {
            return new Collection;
        }

        $like = '%'.trim($term).'%';

        return Enquiry::query()
            ->where(function ($q) use ($like) {
                $q->where('student_name', 'like', $like)
                    ->orWhere('phone_number', 'like', $like);
            })
            ->with('course:id,name')
            ->limit($limit)
            ->get();
    }
}
