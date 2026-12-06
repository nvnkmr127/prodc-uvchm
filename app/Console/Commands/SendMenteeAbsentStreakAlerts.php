<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Student;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SendMenteeAbsentStreakAlerts extends Command
{
    protected $signature = 'mentors:absent-streak-alerts';

    protected $description = 'Notify mentors when an active mentee is absent 3 days in a row';

    public function handle(NotificationService $notifications): int
    {
        $today = now('Asia/Kolkata')->format('Y-m-d');
        $students = Student::query()
            ->where('status', 'active')
            ->whereNotNull('mentor_id')
            ->get(['id', 'name', 'mentor_id']);

        if ($students->isEmpty()) {
            return self::SUCCESS;
        }

        $mentors = User::whereIn('id', $students->pluck('mentor_id')->filter())->get()->keyBy('id');

        foreach ($students as $student) {
            $recentStatuses = Attendance::query()
                ->where('student_id', $student->id)
                ->orderByDesc('attendance_date')
                ->limit(3)
                ->pluck('status');

            if ($recentStatuses->count() < 3 || $recentStatuses->contains(fn ($s) => $s !== 'absent')) {
                continue;
            }

            if (! Cache::add("mentee_absent_3d:{$student->id}:{$today}", 1, now('Asia/Kolkata')->endOfDay())) {
                continue;
            }

            $mentor = $mentors->get($student->mentor_id);
            if (! $mentor) {
                continue;
            }

            $notifications->notify(
                $mentor,
                'mentee_absent_streak',
                'Mentee absent 3 days',
                "{$student->name} has been marked absent for 3 consecutive classes.",
                ['student_id' => $student->id],
                'faculty',
            );
        }

        return self::SUCCESS;
    }
}
