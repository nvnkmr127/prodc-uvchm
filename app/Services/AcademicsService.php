<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Mark;
use App\Models\Student;
use App\Models\SyllabusItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AcademicsService
{
    /**
     * Build syllabus progress + subject list for a student's course.
     *
     * @return array<string, mixed>
     */
    public function getStudentSyllabus(Student $student, ?int $subjectId = null, ?int $termId = null): array
    {
        $courseId = $student->batch?->course_id ?? $student->getAttribute('course_id');
        if (! $courseId) {
            return [
                'course' => null,
                'summary' => ['total_units' => 0, 'completed_units' => 0, 'progress_percent' => 0.0],
                'terms' => [],
                'subjects' => [],
            ];
        }

        $course = Course::with(['terms'])->find($courseId);
        if (! $course) {
            return [
                'course' => null,
                'summary' => ['total_units' => 0, 'completed_units' => 0, 'progress_percent' => 0.0],
                'terms' => [],
                'subjects' => [],
            ];
        }

        $itemsQuery = SyllabusItem::query()
            ->where('course_id', $course->id)
            ->with(['subject:id,name,code,requires_lab', 'term:id,name,type,sequence'])
            ->orderBy('unit_number')
            ->orderBy('id');

        if ($subjectId !== null) {
            $itemsQuery->where('subject_id', $subjectId);
        }

        if ($termId !== null) {
            $itemsQuery->where('course_term_id', $termId);
        }

        $items = $itemsQuery->get();
        $totalUnits = $items->count();
        $completedUnits = $items->where('is_completed', true)->count();

        $marksBySubject = Mark::query()
            ->where('student_id', $student->id)
            ->get()
            ->groupBy('subject_id');

        $subjects = $items->groupBy('subject_id')->map(function (Collection $subjectItems) use ($marksBySubject) {
            /** @var SyllabusItem $first */
            $first = $subjectItems->first();
            $subject = $first->subject;
            $subTotal = $subjectItems->count();
            $subCompleted = $subjectItems->where('is_completed', true)->count();
            $subjectMarks = $marksBySubject->get($first->subject_id, collect());

            return [
                'subject_id' => $first->subject_id,
                'subject_name' => $subject?->name ?? 'Subject',
                'subject_code' => $subject?->code,
                'requires_lab' => (bool) ($subject?->requires_lab ?? false),
                'total_units' => $subTotal,
                'completed_units' => $subCompleted,
                'progress_percent' => $subTotal > 0 ? round(($subCompleted / $subTotal) * 100, 1) : 0.0,
                'marks_summary' => $this->summarizeMarks($subjectMarks),
                'items' => $subjectItems->map(fn (SyllabusItem $item) => [
                    'id' => $item->id,
                    'course_term_id' => $item->course_term_id,
                    'term_name' => $item->term?->name,
                    'unit_number' => $item->unit_number,
                    'title' => $item->title,
                    'description' => $item->description,
                    'hours' => $item->hours,
                    'is_practical' => (bool) $item->is_practical,
                    'is_completed' => (bool) $item->is_completed,
                    'completed_at' => $item->completed_at?->toIso8601String(),
                ])->values()->all(),
            ];
        })->values()->all();

        return [
            'course' => [
                'id' => $course->id,
                'name' => $course->name,
                'code' => $course->code,
            ],
            'summary' => [
                'total_units' => $totalUnits,
                'completed_units' => $completedUnits,
                'progress_percent' => $totalUnits > 0 ? round(($completedUnits / $totalUnits) * 100, 1) : 0.0,
            ],
            'terms' => $course->terms->map(fn ($term) => [
                'id' => $term->id,
                'name' => $term->name,
                'type' => $term->type,
                'sequence' => $term->sequence,
            ])->values()->all(),
            'subjects' => $subjects,
        ];
    }

    /**
     * Build internal marks breakdown (theory vs practical) for a student.
     *
     * @return array<string, mixed>
     */
    public function getStudentMarks(Student $student, ?int $subjectId = null, ?int $termId = null): array
    {
        $query = Mark::query()
            ->where('student_id', $student->id)
            ->with(['subject:id,name,code', 'term:id,name,type,sequence'])
            ->orderByDesc('assessed_at')
            ->orderByDesc('id');

        if ($subjectId !== null) {
            $query->where('subject_id', $subjectId);
        }

        if ($termId !== null) {
            $query->where('course_term_id', $termId);
        }

        $marks = $query->get();

        return [
            'summary' => $this->summarizeMarks($marks),
            'records' => $marks->map(fn (Mark $mark) => [
                'id' => $mark->id,
                'subject_id' => $mark->subject_id,
                'subject_name' => $mark->subject?->name ?? 'Subject',
                'subject_code' => $mark->subject?->code,
                'course_term_id' => $mark->course_term_id,
                'term_name' => $mark->term?->name,
                'assessment_type' => $mark->assessment_type,
                'exam_name' => $mark->exam_name,
                'marks_obtained' => $mark->marks_obtained,
                'max_marks' => $mark->max_marks,
                'percentage' => $mark->max_marks > 0 ? round(($mark->marks_obtained / $mark->max_marks) * 100, 1) : 0.0,
                'remarks' => $mark->remarks,
                'assessed_at' => $mark->assessed_at?->format('Y-m-d'),
            ])->values()->all(),
        ];
    }

    /**
     * Active faculty directory with subjects and availability.
     *
     * @return array<string, mixed>
     */
    public function getFacultyDirectory(?string $search = null, ?string $department = null, ?int $subjectId = null): array
    {
        $query = User::role('staff')
            ->where('status', 'active')
            ->orderBy('name');

        if ($search !== null && $search !== '') {
            $term = '%'.$search.'%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('department', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        if ($department !== null && $department !== '') {
            $query->where('department', $department);
        }

        if ($subjectId !== null) {
            $userIds = DB::table('subject_user')
                ->where('subject_id', $subjectId)
                ->pluck('user_id');
            $query->whereIn('id', $userIds);
        }

        $faculty = $query->get();
        $subjectsByUser = DB::table('subject_user')
            ->join('subjects', 'subjects.id', '=', 'subject_user.subject_id')
            ->whereIn('subject_user.user_id', $faculty->pluck('id'))
            ->select('subject_user.user_id', 'subjects.id', 'subjects.name', 'subjects.code')
            ->get()
            ->groupBy('user_id');

        $departments = User::role('staff')
            ->where('status', 'active')
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->orderBy('department')
            ->pluck('department')
            ->values()
            ->all();

        return [
            'departments' => $departments,
            'faculty' => $faculty->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'department' => $user->department,
                'email' => $user->email,
                'phone' => $user->phone,
                'is_available' => (bool) $user->is_available,
                'subjects' => $subjectsByUser->get($user->id, collect())->map(fn ($sub) => [
                    'id' => (int) $sub->id,
                    'name' => $sub->name,
                    'code' => $sub->code,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, Mark>  $marks
     * @return array<string, mixed>
     */
    private function summarizeMarks(Collection $marks): array
    {
        $theory = $marks->where('assessment_type', 'theory');
        $practical = $marks->where('assessment_type', 'practical');

        return [
            'theory' => $this->aggregateBucket($theory),
            'practical' => $this->aggregateBucket($practical),
            'overall' => $this->aggregateBucket($marks),
        ];
    }

    /**
     * @param  Collection<int, Mark>  $bucket
     * @return array<string, mixed>
     */
    private function aggregateBucket(Collection $bucket): array
    {
        $obtained = (float) $bucket->sum('marks_obtained');
        $max = (float) $bucket->sum('max_marks');

        return [
            'count' => $bucket->count(),
            'obtained' => round($obtained, 2),
            'max' => round($max, 2),
            'percentage' => $max > 0 ? round(($obtained / $max) * 100, 1) : null,
        ];
    }
}
