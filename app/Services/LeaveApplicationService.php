<?php

namespace App\Services;

use App\Models\LeaveApplication;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

class LeaveApplicationService
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @return array{balances: Collection<int, LeaveBalance>, leave_types: Collection<int, LeaveType>, applications: Collection<int, LeaveApplication>}
     */
    public function facultySummary(User $user): array
    {
        return [
            'balances' => LeaveBalance::where('user_id', $user->id)
                ->where('year', (int) date('Y'))
                ->get(),
            'leave_types' => LeaveType::orderBy('name')->get(['id', 'name']),
            'applications' => LeaveApplication::where('user_id', $user->id)
                ->latest('id')
                ->get(),
        ];
    }

    /**
     * @param  array{leave_type_id: int, start_date: string, end_date: string, reason: string}  $data
     * @return array{success: bool, message: string, application?: LeaveApplication}
     */
    public function submit(User $user, array $data): array
    {
        $startDate = Carbon::parse($data['start_date']);
        $endDate = Carbon::parse($data['end_date']);
        $totalDays = (int) $startDate->diffInDays($endDate) + 1;

        $balance = LeaveBalance::where('user_id', $user->id)
            ->where('leave_type_id', $data['leave_type_id'])
            ->where('year', $startDate->year)
            ->first();

        if ($balance && $balance->remaining_days < $totalDays) {
            return [
                'success' => false,
                'message' => 'Insufficient leave balance. Available: '.$balance->remaining_days.' days',
            ];
        }

        $application = LeaveApplication::create([
            'user_id' => $user->id,
            'leave_type_id' => $data['leave_type_id'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'reason' => $data['reason'],
        ]);

        $approvers = User::permission('manage hr')->get();
        if ($approvers->isNotEmpty()) {
            $this->notifications->notify(
                $approvers,
                'leave_request',
                'New Leave Application',
                "{$user->name} requested leave ({$startDate->format('d M')} – {$endDate->format('d M')}).",
                ['application_id' => $application->id],
                'approvals',
            );
        }

        return [
            'success' => true,
            'message' => 'Leave application submitted.',
            'application' => $application,
        ];
    }

    /**
     * @return array{success: bool, message: string, application?: LeaveApplication}
     */
    public function updateStatus(User $approver, LeaveApplication $application, string $status): array
    {
        if ($status === 'Approved') {
            $startDate = Carbon::parse($application->start_date);
            $endDate = Carbon::parse($application->end_date);
            $days = (int) $startDate->diffInDays($endDate) + 1;

            $balance = LeaveBalance::where('user_id', $application->user_id)
                ->where('leave_type_id', $application->leave_type_id)
                ->where('year', $startDate->year)
                ->first();

            if (! $balance || $balance->remaining_days < $days) {
                return [
                    'success' => false,
                    'message' => 'Not enough leave balance to approve this application.',
                ];
            }

            $balance->remaining_days -= $days;
            $balance->save();
        }

        $application->status = $status;
        $application->approved_by = $approver->id;
        $application->save();

        $applicant = User::find($application->user_id);
        if ($applicant) {
            $this->notifications->notify(
                $applicant,
                'leave_status',
                "Leave Application {$status}",
                "Your leave application ({$application->start_date} – {$application->end_date}) was {$status}.",
                ['application_id' => $application->id, 'status' => $status],
                'approvals',
            );
        }

        return [
            'success' => true,
            'message' => "Leave application {$status}.",
            'application' => $application,
        ];
    }
}
