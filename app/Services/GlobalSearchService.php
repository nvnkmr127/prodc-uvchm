<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Student;
use Illuminate\Database\Eloquent\Collection;

class GlobalSearchService
{
    /**
     * @return array{students: Collection<int, Student>, courses: Collection<int, Course>}
     */
    public function search(string $searchTerm): array
    {
        $searchTerm = trim($searchTerm);

        if (strlen($searchTerm) < 2) {
            return [
                'students' => Student::query()->whereRaw('1 = 0')->get(),
                'courses' => Course::query()->whereRaw('1 = 0')->get(),
            ];
        }

        $students = Student::query()
            ->where(function ($query) use ($searchTerm) {
                $query->where('name', 'LIKE', "%{$searchTerm}%")
                    ->orWhere('enrollment_number', 'LIKE', "%{$searchTerm}%")
                    ->orWhere('student_mobile', 'LIKE', "%{$searchTerm}%");
            })
            ->limit(5)
            ->get(['id', 'name', 'enrollment_number']);

        $courses = Course::query()
            ->where('name', 'LIKE', "%{$searchTerm}%")
            ->limit(3)
            ->get(['id', 'name']);

        return [
            'students' => $students,
            'courses' => $courses,
        ];
    }
}
