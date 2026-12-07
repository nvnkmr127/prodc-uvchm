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
    private const COMPONENT_MAX = 20;

    private const POINTS_PER_OJT_LOG = 4.0;

    private const INTERVIEW_RUBRIC_MAX = 5;

    public function __construct(private AiPracticeService $practice) {}

    /**
     * @return array<string, mixed>
     */
    public function calculate(Student $student): array
    {
        $attendance = $this->attendanceScore($student);
        $fees = $this->feeClearanceScore($student);
        $training = $this->trainingScore($student);
        $resume = $this->resumeScore($student);
        $practice = $this->practiceScore($student);

        $total = (int) round($attendance['score'] + $fees['score'] + $training['score'] + $resume['score'] + $practice['score']);

        return [
            'score' => max(0, min(100, $total)),
            'breakdown' => [
                'attendance' => $attendance,
                'fee_clearance' => $fees,
                'training_and_courses' => $training,
                'resume' => $resume,
                'practice' => $practice,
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
            return ['score' => (float) self::COMPONENT_MAX, 'max' => self::COMPONENT_MAX, 'percentage' => 100.0];
        }

        $present = Attendance::query()
            ->where('student_id', $student->id)
            ->whereIn('status', ['present', 'late', 'half_day'])
            ->count();

        $pct = round(($present / $total) * 100, 1);
        $score = $pct >= $threshold ? (float) self::COMPONENT_MAX : round(($pct / max(1.0, $threshold)) * self::COMPONENT_MAX, 1);

        return ['score' => $score, 'max' => self::COMPONENT_MAX, 'percentage' => $pct];
    }

    /**
     * @return array{score: float, max: int, cleared: bool}
     */
    private function feeClearanceScore(Student $student): array
    {
        $fees = StudentFee::query()->where('student_id', $student->id)->get(['total_amount', 'paid_amount', 'status']);
        if ($fees->isEmpty()) {
            return ['score' => (float) self::COMPONENT_MAX, 'max' => self::COMPONENT_MAX, 'cleared' => true];
        }

        $hasUnpaid = $fees->whereIn('status', ['unpaid', 'partial'])->isNotEmpty();
        if (! $hasUnpaid) {
            return ['score' => (float) self::COMPONENT_MAX, 'max' => self::COMPONENT_MAX, 'cleared' => true];
        }

        $total = (float) $fees->sum('total_amount');
        $paid = (float) $fees->sum('paid_amount');
        $score = $total > 0 ? round(min(1.0, $paid / $total) * self::COMPONENT_MAX, 1) : 0.0;

        return ['score' => $score, 'max' => self::COMPONENT_MAX, 'cleared' => false];
    }

    /**
     * @return array{score: float, max: int, ojt_logs: int}
     */
    private function trainingScore(Student $student): array
    {
        $ojtCount = OjtLogbook::query()->where('student_id', $student->id)->count();
        $score = min((float) self::COMPONENT_MAX, $ojtCount * self::POINTS_PER_OJT_LOG);

        return ['score' => $score, 'max' => self::COMPONENT_MAX, 'ojt_logs' => $ojtCount];
    }

    /**
     * @return array{score: float, max: int, has_pdf: bool}
     */
    private function resumeScore(Student $student): array
    {
        $resume = StudentResume::where('student_id', $student->id)->first();
        if (! $resume) {
            return ['score' => 0.0, 'max' => self::COMPONENT_MAX, 'has_pdf' => false];
        }

        $score = 8.0;
        $profile = $resume->profile ?? [];
        if (! empty($profile['headline']) && ! empty($profile['skills'])) {
            $score += 4.0;
        }
        if (! empty($resume->ai_summary)) {
            $score += 4.0;
        }
        if (! empty($resume->r2_key)) {
            $score += 4.0;
        }

        return ['score' => $score, 'max' => self::COMPONENT_MAX, 'has_pdf' => ! empty($resume->r2_key)];
    }

    /**
     * Average of quiz % and interview rubric %, whichever the student has done; 0 until they practise.
     *
     * @return array{score: float, max: int, quiz_percentage: float|null, interview_percentage: float|null}
     */
    private function practiceScore(Student $student): array
    {
        $summary = $this->practice->summary($student);

        $quizPct = $summary['quizzes_taken'] > 0 ? (float) $summary['avg_quiz_score'] : null;
        $interviewPct = $summary['avg_interview_score'] !== null
            ? round($summary['avg_interview_score'] / self::INTERVIEW_RUBRIC_MAX * 100, 1)
            : null;

        $parts = array_filter([$quizPct, $interviewPct], fn ($p) => $p !== null);
        $pct = $parts ? array_sum($parts) / count($parts) : 0.0;

        return [
            'score' => round(min(100.0, $pct) / 100 * self::COMPONENT_MAX, 1),
            'max' => self::COMPONENT_MAX,
            'quiz_percentage' => $quizPct,
            'interview_percentage' => $interviewPct,
        ];
    }
}
