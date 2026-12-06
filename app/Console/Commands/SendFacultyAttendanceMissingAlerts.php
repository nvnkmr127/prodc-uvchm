<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Batch;
use App\Models\Subject;
use App\Models\TimeSlot;
use App\Models\Timetable;
use App\Models\User;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SendFacultyAttendanceMissingAlerts extends Command
{
    protected $signature = 'attendance:faculty-missing-alerts';

    protected $description = 'Notify faculty when attendance is not marked 15 minutes after class ends';

    public function handle(NotificationService $notifications): int
    {
        $now = now('Asia/Kolkata');
        $today = $now->format('Y-m-d');

        $timetables = Timetable::query()
            ->whereDate('schedule_date', $today)
            ->whereNotNull('user_id')
            ->whereNotNull('time_slot_id')
            ->get();

        if ($timetables->isEmpty()) {
            return self::SUCCESS;
        }

        $slots = TimeSlot::whereIn('id', $timetables->pluck('time_slot_id')->filter())->get()->keyBy('id');
        $batches = Batch::whereIn('id', $timetables->pluck('batch_id')->filter())->pluck('name', 'id');
        $subjects = Subject::whereIn('id', $timetables->pluck('subject_id')->filter())->pluck('name', 'id');
        $faculties = User::whereIn('id', $timetables->pluck('user_id')->filter())->get()->keyBy('id');

        foreach ($timetables as $tt) {
            $slot = $slots->get($tt->time_slot_id);
            if (! $slot || ! $slot->end_time) {
                continue;
            }

            $endTime = Carbon::parse("{$today} {$slot->end_time}", 'Asia/Kolkata');
            $minutesSinceEnd = $endTime->diffInMinutes($now, false);
            if ($minutesSinceEnd < 15 || $minutesSinceEnd > 60) {
                continue;
            }

            $marked = Attendance::query()
                ->where('batch_id', $tt->batch_id)
                ->whereDate('attendance_date', $today)
                ->when($tt->subject_id, fn ($q) => $q->where('subject_id', $tt->subject_id))
                ->exists();

            if ($marked) {
                continue;
            }

            if (! Cache::add("faculty_missing_att:{$tt->id}:{$today}", 1, $now->copy()->endOfDay())) {
                continue;
            }

            $faculty = $faculties->get($tt->user_id);
            if (! $faculty) {
                continue;
            }

            $batchName = $batches[$tt->batch_id] ?? 'your batch';
            $subjectName = $subjects[$tt->subject_id] ?? 'class';

            $notifications->notify(
                $faculty,
                'attendance_not_marked',
                'Attendance not marked',
                "Attendance for {$batchName} ({$subjectName}) is still pending.",
                ['timetable_id' => $tt->id, 'batch_id' => $tt->batch_id],
                'faculty',
            );
        }

        return self::SUCCESS;
    }
}
