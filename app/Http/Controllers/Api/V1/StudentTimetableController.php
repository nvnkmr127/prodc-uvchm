<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TimeSlot;
use App\Models\Timetable;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentTimetableController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $student = $request->attributes->get('parent_student') ?? $request->user();
        if (! $student instanceof Student) {
            return ApiResponse::fail('NOT_FOUND', 'Student not found.', 404);
        }

        $weekParam = $request->string('week')->trim()->toString();
        $anchor = $weekParam !== ''
            ? Carbon::parse($weekParam, 'Asia/Kolkata')
            : now('Asia/Kolkata');

        $start = $anchor->copy()->startOfWeek()->format('Y-m-d');
        $end = $anchor->copy()->endOfWeek()->format('Y-m-d');

        if (! $student->batch_id) {
            return ApiResponse::ok([
                'week_start' => $start,
                'week_end' => $end,
                'entries' => [],
            ]);
        }

        $rows = Timetable::query()
            ->where('batch_id', $student->batch_id)
            ->whereBetween('schedule_date', [$start, $end])
            ->orderBy('schedule_date')
            ->orderBy('time_slot_id')
            ->get();

        $subjects = Subject::whereIn('id', $rows->pluck('subject_id')->filter())->pluck('name', 'id');
        $classrooms = Classroom::whereIn('id', $rows->pluck('classroom_id')->filter())->pluck('name', 'id');
        $faculty = User::whereIn('id', $rows->pluck('user_id')->filter())->pluck('name', 'id');
        $slots = TimeSlot::whereIn('id', $rows->pluck('time_slot_id')->filter())->get()->keyBy('id');

        $entries = $rows->map(function (Timetable $row) use ($subjects, $classrooms, $faculty, $slots) {
            $slot = $slots->get($row->time_slot_id);

            return [
                'id' => $row->id,
                'date' => $row->schedule_date->format('Y-m-d'),
                'start_time' => $slot?->start_time,
                'end_time' => $slot?->end_time,
                'subject' => $subjects[$row->subject_id] ?? 'Class',
                'classroom' => $classrooms[$row->classroom_id] ?? null,
                'faculty' => $faculty[$row->user_id] ?? null,
                'is_lab_session' => (bool) $row->is_lab_session,
                'notes' => $row->notes,
            ];
        })->values();

        return ApiResponse::ok([
            'week_start' => $start,
            'week_end' => $end,
            'entries' => $entries,
        ]);
    }
}
