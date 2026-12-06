<?php

namespace App\Services\Academics;

use App\Models\AcademicYear;
use App\Models\Batch;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\Event;
use App\Models\Holiday;
use App\Models\Subject;
use App\Models\TimeSlot;
use App\Models\Timetable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class StaffAcademicsAdminService
{
    /**
     * @return LengthAwarePaginator<Course>
     */
    public function listCourses(int $perPage = 25): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<Course> */
        return Course::query()->withCount(['batches', 'subjects'])->orderBy('name')->paginate(max(1, min(50, $perPage)));
    }

    /**
     * @return LengthAwarePaginator<Batch>
     */
    public function listBatches(?int $courseId = null, int $perPage = 25): LengthAwarePaginator
    {
        $query = Batch::query()->with('course:id,name')->latest('id');
        if ($courseId !== null) {
            $query->where('course_id', $courseId);
        }

        /** @var LengthAwarePaginator<Batch> */
        return $query->paginate(max(1, min(50, $perPage)));
    }

    /**
     * @return LengthAwarePaginator<Subject>
     */
    public function listSubjects(int $perPage = 25): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<Subject> */
        return Subject::query()->orderBy('name')->paginate(max(1, min(50, $perPage)));
    }

    /**
     * @return LengthAwarePaginator<AcademicYear>
     */
    public function listAcademicYears(int $perPage = 25): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<AcademicYear> */
        return AcademicYear::query()->orderByDesc('start_date')->paginate(max(1, min(50, $perPage)));
    }

    /**
     * @return LengthAwarePaginator<Classroom>
     */
    public function listClassrooms(int $perPage = 25): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<Classroom> */
        return Classroom::query()->orderBy('name')->paginate(max(1, min(50, $perPage)));
    }

    /**
     * @return LengthAwarePaginator<Event>
     */
    public function listEvents(int $perPage = 25): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<Event> */
        return Event::query()->latest('id')->paginate(max(1, min(50, $perPage)));
    }

    /**
     * @return LengthAwarePaginator<Holiday>
     */
    public function listHolidays(int $perPage = 25): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<Holiday> */
        return Holiday::query()->orderByDesc('date')->paginate(max(1, min(50, $perPage)));
    }

    /**
     * @return LengthAwarePaginator<TimeSlot>
     */
    public function listTimeSlots(int $perPage = 25): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<TimeSlot> */
        return TimeSlot::query()->orderBy('start_time')->paginate(max(1, min(50, $perPage)));
    }

    /**
     * @return LengthAwarePaginator<Timetable>
     */
    public function listTimetable(?int $batchId = null, ?string $date = null, int $perPage = 25): LengthAwarePaginator
    {
        $query = Timetable::query()->orderByDesc('schedule_date')->orderBy('time_slot_id');
        if ($batchId !== null) {
            $query->where('batch_id', $batchId);
        }
        if ($date !== null && $date !== '') {
            $query->whereDate('schedule_date', $date);
        }

        /** @var LengthAwarePaginator<Timetable> */
        return $query->paginate(max(1, min(50, $perPage)));
    }
}
