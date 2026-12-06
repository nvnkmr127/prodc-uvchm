<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\UnifiedCalendarService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UnifiedCalendarController extends Controller
{
    public function index(UnifiedCalendarService $calendarService)
    {
        /** @var User $user */
        $user = Auth::user();

        return view('calendar.index', $calendarService->getCalendarEvents($user));
    }

    public function updateDate(Request $request, UnifiedCalendarService $calendarService)
    {
        $request->validate([
            'id' => 'required|integer',
            'start' => 'required|date',
        ]);

        /** @var User $user */
        $user = Auth::user();
        $result = $calendarService->updateFollowUpDate(
            $user,
            (int) $request->input('id'),
            (string) $request->input('start')
        );

        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
        ], $result['status']);
    }
}
