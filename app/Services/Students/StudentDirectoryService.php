<?php

namespace App\Services\Students;

use App\Models\Attendance;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Student;
use App\Models\StudentFee;
use App\Services\EnrollmentService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class StudentDirectoryService
{
    public function __construct(
        private readonly EnrollmentService $enrollment,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<Student>
     */
    public function list(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $perPage = max(1, min(50, $perPage));

        $query = Student::query()
            ->latest('id');

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        if (! empty($filters['course_id'])) {
            $query->where('course_id', (int) $filters['course_id']);
        }

        if (! empty($filters['batch_id'])) {
            $query->where('batch_id', (int) $filters['batch_id']);
        }

        if (! empty($filters['search'])) {
            $term = '%'.(string) $filters['search'].'%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('enrollment_number', 'like', $term)
                    ->orWhere('student_mobile', 'like', $term)
                    ->orWhere('father_mobile', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        /** @var LengthAwarePaginator<Student> */
        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Student
    {
        if (empty($data['enrollment_number'])) {
            if (! empty($data['batch_id'])) {
                $batch = Batch::find($data['batch_id']);
                if ($batch instanceof Batch) {
                    $data['enrollment_number'] = $this->enrollment->generateForBatch($batch);
                }
            } elseif (! empty($data['course_id'])) {
                $course = Course::find($data['course_id']);
                if ($course instanceof Course) {
                    $data['enrollment_number'] = $this->enrollment->generateForCourse($course);
                }
            }
        }

        return Student::create($data + ['status' => $data['status'] ?? 'active']);
    }

    /**
     * @return Collection<int, Student>
     */
    public function searchSuggestions(string $term, int $limit = 15): Collection
    {
        $clean = trim($term);
        if ($clean === '') {
            return new Collection;
        }

        $like = "%{$clean}%";

        return Student::query()
            ->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)
                    ->orWhere('enrollment_number', 'like', $like)
                    ->orWhere('student_mobile', 'like', $like);
            })
            ->select(['id', 'name', 'enrollment_number', 'student_mobile', 'batch_id', 'status'])
            ->limit($limit)
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    public function attendanceSummary(Student $student, ?string $month = null): array
    {
        $query = Attendance::query()->where('student_id', $student->id);

        if ($month) {
            $query->where('attendance_date', 'like', "{$month}%");
        }

        $records = $query->orderByDesc('attendance_date')->limit(100)->get();
        $total = $records->count();
        $present = $records->whereIn('status', ['present', 'late', 'half_day'])->count();

        return [
            'total_days' => $total,
            'present_days' => $present,
            'absent_days' => $records->where('status', 'absent')->count(),
            'percentage' => $total > 0 ? round(($present / $total) * 100, 1) : 0.0,
            'records' => $records,
        ];
    }

    /**
     * @return Collection<int, StudentFee>
     */
    public function unpaidFees(Student $student): Collection
    {
        return StudentFee::query()
            ->where('student_id', $student->id)
            ->whereIn('status', ['unpaid', 'partial'])
            ->get();
    }
}
