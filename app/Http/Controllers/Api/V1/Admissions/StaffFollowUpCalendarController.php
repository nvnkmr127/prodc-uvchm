<?php

namespace App\Http\Controllers\Api\V1\Admissions;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Enquiry;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffFollowUpCalendarController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $startDate = $request->filled('start')
            ? Carbon::parse((string) $request->input('start'))->startOfDay()
            : now('Asia/Kolkata')->subMonths(1)->startOfDay();
        $endDate = $request->filled('end')
            ? Carbon::parse((string) $request->input('end'))->endOfDay()
            : now('Asia/Kolkata')->addMonths(2)->endOfDay();

        $query = Enquiry::query()
            ->whereNotNull('next_follow_up_date')
            ->where('status', '!=', 'Admitted')
            ->whereBetween('next_follow_up_date', [$startDate, $endDate])
            ->select(['id', 'student_name', 'phone_number', 'status', 'next_follow_up_date', 'assigned_to_user_id']);

        /** @var User $user */
        $user = $request->user();
        if ($user->hasRole('Counselor')) {
            $query->where('assigned_to_user_id', $user->id);
        }

        $events = $query->orderBy('next_follow_up_date')->get()->map(function (Enquiry $enquiry) {
            $date = Carbon::parse((string) $enquiry->next_follow_up_date, 'Asia/Kolkata');

            return [
                'id' => $enquiry->id,
                'title' => $enquiry->student_name.' ('.$enquiry->phone_number.')',
                'date' => $date->format('Y-m-d'),
                'status' => $enquiry->status,
                'is_overdue' => $date->copy()->endOfDay()->isPast() && ! $date->isToday(),
                'is_today' => $date->isToday(),
            ];
        })->values()->all();

        return ApiResponse::ok($events);
    }
}
