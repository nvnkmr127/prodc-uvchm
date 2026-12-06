<?php

namespace App\Services;

use App\Models\Enquiry;
use App\Models\Holiday;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

class UnifiedCalendarService
{
    /**
     * @return array{events: list<array<string, mixed>>, enquiries: Collection<int, Enquiry>}
     */
    public function getCalendarEvents(User $user): array
    {
        $events = [];
        $isAdmin = $user->hasAnyRole(['admin', 'super-admin', 'Admin', 'Super-admin']);

        $holidays = Holiday::all();
        foreach ($holidays as $holiday) {
            $events[] = [
                'id' => 'holiday-'.$holiday->id,
                'title' => 'Holiday: '.$holiday->name,
                'start' => $holiday->date,
                'allDay' => true,
                'backgroundColor' => '#e74a3b',
                'borderColor' => '#e74a3b',
                'editable' => false,
            ];
        }

        $enquiryQuery = Enquiry::query()
            ->whereNotNull('next_follow_up_date')
            ->where('status', '!=', 'Not Interested')
            ->whereDate('next_follow_up_date', '>=', now()->subDays(30))
            ->whereDate('next_follow_up_date', '<=', now()->addDays(90))
            ->orderBy('next_follow_up_date', 'asc');

        if (! $isAdmin) {
            $enquiryQuery->where('assigned_to_user_id', $user->id);
        }

        $enquiries = $enquiryQuery->get();

        $statusColors = [
            'New' => '#4e73df',
            'Contacted' => '#36b9cc',
            'Interested' => '#f6c23e',
            'Follow-up' => '#fd7e14',
            'Admitted' => '#1cc88a',
            'Not Interested' => '#858796',
        ];

        foreach ($enquiries as $enquiry) {
            $start = $enquiry->next_follow_up_date instanceof Carbon
                ? $enquiry->next_follow_up_date->format('Y-m-d')
                : $enquiry->next_follow_up_date;

            $color = $statusColors[$enquiry->status];

            $events[] = [
                'id' => $enquiry->id,
                'title' => $enquiry->student_name,
                'start' => $start,
                'allDay' => true,
                'backgroundColor' => $color,
                'borderColor' => $color,
                'extendedProps' => [
                    'phone' => $enquiry->phone_number,
                    'status' => $enquiry->status,
                    'type' => 'enquiry',
                ],
            ];
        }

        return [
            'events' => $events,
            'enquiries' => $enquiries,
        ];
    }

    /**
     * @return array{success: bool, status: int, message: string}
     */
    public function updateFollowUpDate(User $user, int $enquiryId, string $startDate): array
    {
        $enquiry = Enquiry::find($enquiryId);

        if (! $enquiry) {
            return ['success' => false, 'status' => 404, 'message' => 'Enquiry not found'];
        }

        $isAdmin = $user->hasAnyRole(['admin', 'super-admin', 'Admin', 'Super-admin']);

        if (! $isAdmin && (int) $enquiry->assigned_to_user_id !== (int) $user->id) {
            return ['success' => false, 'status' => 403, 'message' => 'Unauthorized'];
        }

        $enquiry->next_follow_up_date = Carbon::parse($startDate);
        $enquiry->save();

        return [
            'success' => true,
            'status' => 200,
            'message' => 'Follow-up rescheduled to '.$startDate,
        ];
    }
}
