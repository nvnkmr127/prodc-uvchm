<?php

namespace App\Services\Push;

use App\Models\Attendance\ParentContact;
use App\Models\Student;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Log;
use Throwable;

class StudentParentAlertService
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    public function absentToday(int $studentId): void
    {
        $student = Student::find($studentId);
        if (! $student) {
            return;
        }

        $this->notifyBoth(
            $student,
            'absent',
            'Marked absent today',
            'You were marked absent today.',
            'Absence alert',
            "{$student->name} was marked absent today.",
            'attendance',
        );
    }

    public function lowAttendance(Student $student): void
    {
        $this->notifyBoth(
            $student,
            'low_attendance',
            'Attendance below threshold',
            'Your attendance is below the required threshold.',
            'Low attendance alert',
            "{$student->name}'s attendance is below the required threshold.",
            'attendance',
        );
    }

    public function feeDue(Student $student, ?string $dueDate = null): void
    {
        $suffix = $dueDate ? " due on {$dueDate}." : ' is due.';

        $this->notifyBoth(
            $student,
            'fee_due',
            'Fee reminder',
            "Your fee payment{$suffix}",
            'Fee reminder',
            "{$student->name}'s fee payment{$suffix}",
            'fees',
        );
    }

    public function paymentRecorded(Student $student, ?string $receiptNumber = null): void
    {
        $this->notifyBoth(
            $student,
            'payment_receipt',
            'Payment recorded',
            'Your payment was recorded and your receipt is ready.',
            'Payment recorded',
            "Payment recorded for {$student->name}. Receipt is ready.",
            'fees',
            $receiptNumber ? ['receipt_number' => $receiptNumber] : [],
        );
    }

    /**
     * @param  array<string, scalar|null>  $data
     */
    private function notifyBoth(
        Student $student,
        string $type,
        string $studentTitle,
        string $studentBody,
        string $parentTitle,
        string $parentBody,
        string $channel,
        array $data = [],
    ): void {
        try {
            $this->notifications->notify(
                $student,
                $type,
                $studentTitle,
                $studentBody,
                array_merge($data, ['student_id' => $student->id]),
                $channel,
            );

            $parents = ParentContact::query()
                ->where('student_id', $student->id)
                ->where('is_active', true)
                ->get();

            if ($parents->isNotEmpty()) {
                $this->notifications->notify(
                    $parents,
                    $type,
                    $parentTitle,
                    $parentBody,
                    array_merge($data, ['student_id' => $student->id]),
                    $channel,
                );
            }
        } catch (Throwable $e) {
            Log::warning('StudentParentAlertService failed', [
                'type' => $type,
                'student_id' => $student->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
