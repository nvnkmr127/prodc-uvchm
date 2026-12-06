<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\OjtLogbook;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\StudentResume;

class ReadinessScoreService
{
    /**
     * @return array<string, mixed>
     */
    public function calculate(Student $student): array
    {
        $attendance = $this->attendanceScore($student);
        $fees = $this->feeClearanceScore($student);
        $training = $this->trainingScore($student);
        $resume = $this->resumeScore($student);

        $total = (int) round($attendance['score'] + $fees['score'] + $training['score'] + $resume['score']);

        return [
            'score' => max(0, min(100, $total)),
            'breakdown' => [
                'attendance' => $attendance,
                'fee_clearance' => $fees,
                'training_and_courses' => $training,
                'resume' => $resume,
            ],
        ];
    }

    /**
     * @return array{score: float, max: int, percentage: float}
     */
    private function attendanceScore(Student $student): array
    {
        $threshold = (float) Setting::get('attendance_threshold', 75);
        $total = Attendance::query()->where('student_id', $student->id)->count();
        if ($total === 0) {
            return ['score' => 25.0, 'max' => 25, 'percentage' => 100.0];
        }

        $present = Attendance::query()
            ->where('student_id', $student->id)
            ->whereIn('status', ['present', 'late', 'half_day'])
            ->count();

        $pct = round(($present / $total) * 100, 1);
        $score = $pct >= $threshold ? 25.0 : round(($pct / max(1.0, $threshold)) * 25.0, 1);

        return ['score' => $score, 'max' => 25, 'percentage' => $pct];
    }

    /**
     * @return array{score: float, max: int, cleared: bool}
     */
    private function feeClearanceScore(Student $student): array
    {
        $fees = StudentFee::query()->where('student_id', $student->id)->get(['total_amount', 'paid_amount', 'status']);
        if ($fees->isEmpty()) {
            return ['score' => 25.0, 'max' => 25, 'cleared' => true];
        }

        $hasUnpaid = $fees->whereIn('status', ['unpaid', 'partial'])->isNotEmpty();
        if (! $hasUnpaid) {
            return ['score' => 25.0, 'max' => 25, 'cleared' => true];
        }

        $total = (float) $fees->sum('total_amount');
        $paid = (float) $fees->sum('paid_amount');
        $score = $total > 0 ? round(min(1.0, $paid / $total) * 25.0, 1) : 0.0;

        return ['score' => $score, 'max' => 25, 'cleared' => false];
    }

    /**
     * @return array{score: float, max: int, ojt_logs: int}
     */
    private function trainingScore(Student $student): array
    {
        $ojtCount = OjtLogbook::query()->where('student_id', $student->id)->count();
        $score = min(25.0, $ojtCount * 5.0);

        return ['score' => $score, 'max' => 25, 'ojt_logs' => $ojtCount];
    }

    /**
     * @return array{score: float, max: int, has_pdf: bool}
     */
    private function resumeScore(Student $student): array
    {
        $resume = StudentResume::where('student_id', $student->id)->first();
        if (! $resume) {
            return ['score' => 0.0, 'max' => 25, 'has_pdf' => false];
        }

        $score = 10.0;
        $profile = $resume->profile ?? [];
        if (! empty($profile['headline']) && ! empty($profile['skills'])) {
            $score += 5.0;
        }
        if (! empty($resume->ai_summary)) {
            $score += 5.0;
        }
        if (! empty($resume->r2_key)) {
            $score += 5.0;
        }

        return ['score' => $score, 'max' => 25, 'has_pdf' => ! empty($resume->r2_key)];
    }
}
