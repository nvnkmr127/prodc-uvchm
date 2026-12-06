<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\PlacementApplication;
use App\Models\PlacementOpportunity;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use App\Support\SignedFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class PlacementService
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @return array{eligible: bool, reasons: array<int, string>}
     */
    public function checkEligibility(Student $student, PlacementOpportunity $opportunity): array
    {
        $rules = $opportunity->eligibility ?? [];
        $reasons = [];

        if (! empty($rules['course_ids']) && is_array($rules['course_ids'])) {
            $studentCourseId = $student->batch?->course_id ?? $student->getAttribute('course_id');
            if (! in_array((int) $studentCourseId, array_map('intval', $rules['course_ids']), true)) {
                $reasons[] = 'Course not eligible';
            }
        }

        if (! empty($rules['min_attendance'])) {
            $min = (float) $rules['min_attendance'];
            $pct = $this->studentAttendancePercentage($student);
            if ($pct < $min) {
                $reasons[] = "Attendance {$pct}% is below {$min}%";
            }
        }

        if (! empty($rules['zero_dues'])) {
            $hasDues = StudentFee::query()
                ->where('student_id', $student->id)
                ->whereIn('status', ['unpaid', 'partial'])
                ->exists();
            if ($hasDues) {
                $reasons[] = 'Pending fee dues';
            }
        }

        return [
            'eligible' => $reasons === [],
            'reasons' => $reasons,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listOpportunitiesForStudent(Student $student): array
    {
        $today = now('Asia/Kolkata')->toDateString();

        $opportunities = PlacementOpportunity::query()
            ->where('is_active', true)
            ->where(function ($q) use ($today) {
                $q->whereNull('deadline')->orWhere('deadline', '>=', $today);
            })
            ->orderBy('deadline')
            ->orderByDesc('id')
            ->get();

        $appliedIds = PlacementApplication::query()
            ->where('student_id', $student->id)
            ->pluck('status', 'opportunity_id');

        return $opportunities->map(function (PlacementOpportunity $opp) use ($student, $appliedIds) {
            $eligibility = $this->checkEligibility($student, $opp);

            return [
                'id' => $opp->id,
                'title' => $opp->title,
                'employer' => $opp->employer,
                'country' => $opp->country,
                'type' => $opp->type,
                'description' => $opp->description,
                'deadline' => $opp->deadline?->format('Y-m-d'),
                'eligible' => $eligibility['eligible'],
                'ineligible_reasons' => $eligibility['reasons'],
                'application_status' => $appliedIds[$opp->id] ?? null,
            ];
        })->values()->all();
    }

    public function apply(Student $student, PlacementOpportunity $opportunity): PlacementApplication
    {
        if (! $opportunity->is_active) {
            throw new InvalidArgumentException('This placement opportunity is closed.');
        }

        if ($opportunity->deadline && $opportunity->deadline->lt(now('Asia/Kolkata')->startOfDay())) {
            throw new InvalidArgumentException('The application deadline has passed.');
        }

        $check = $this->checkEligibility($student, $opportunity);
        if (! $check['eligible']) {
            throw new InvalidArgumentException('Not eligible: '.implode(', ', $check['reasons']));
        }

        return PlacementApplication::firstOrCreate(
            ['opportunity_id' => $opportunity->id, 'student_id' => $student->id],
            ['status' => 'applied'],
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createOpportunity(User $staff, array $data): PlacementOpportunity
    {
        $opportunity = PlacementOpportunity::create([
            ...$data,
            'created_by' => $staff->id,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        if ($opportunity->is_active) {
            $activeStudents = Student::query()->where('status', 'active')->get();
            $eligibleStudents = $activeStudents->filter(
                fn (Student $s) => $this->checkEligibility($s, $opportunity)['eligible']
            )->values();

            if ($eligibleStudents->isNotEmpty()) {
                $this->notifications->notify(
                    $eligibleStudents,
                    'placement_opportunity',
                    "New {$opportunity->type}: {$opportunity->title}",
                    "{$opportunity->employer} ({$opportunity->country})",
                    ['opportunity_id' => $opportunity->id],
                    'placements',
                );
            }
        }

        return $opportunity;
    }

    public function updateApplicationStatus(
        PlacementApplication $application,
        string $status,
        ?string $remarks = null,
        ?UploadedFile $offerFile = null,
    ): PlacementApplication {
        $offerKey = $application->offer_r2_key;
        if ($offerFile !== null) {
            $ext = $offerFile->getClientOriginalExtension() ?: 'pdf';
            $offerKey = "placement-offers/{$application->student_id}/".Str::uuid().".{$ext}";
            Storage::disk('r2')->put($offerKey, $offerFile->getContent());
        }

        $application->update([
            'status' => $status,
            'remarks' => $remarks,
            'offer_r2_key' => $offerKey,
        ]);

        if (in_array($status, ['offered', 'placed'], true)) {
            $application->loadMissing(['student', 'opportunity']);
            if ($application->student) {
                $application->student->update([
                    'placement_status' => $status === 'placed' ? 'Placed' : 'Offered',
                    'placed_at' => $status === 'placed' ? now() : $application->student->getAttribute('placed_at'),
                    'placement_designation' => $application->opportunity?->title,
                ]);
            }
        }

        return $application->fresh(['opportunity', 'student']) ?? $application;
    }

    public function offerSignedUrl(PlacementApplication $application): ?string
    {
        if (! $application->offer_r2_key) {
            return null;
        }

        return SignedFile::url($application->offer_r2_key, 60);
    }

    private function studentAttendancePercentage(Student $student): float
    {
        $total = Attendance::query()->where('student_id', $student->id)->count();
        if ($total === 0) {
            return 100.0;
        }

        $present = Attendance::query()
            ->where('student_id', $student->id)
            ->whereIn('status', ['present', 'late', 'half_day'])
            ->count();

        return round(($present / $total) * 100, 1);
    }
}
