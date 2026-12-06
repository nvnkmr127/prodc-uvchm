<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CallLog;
use App\Models\User;
use App\Services\Calls\CallRecordingService;
use App\Services\Calls\CallStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class CallWebController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->only(['range', 'from', 'to', 'status', 'staff_id', 'q']);
        if (empty($filters['range']) && empty($filters['from']) && empty($filters['to'])) {
            $filters['range'] = '7d';
        }

        $statsQuery = CallLog::query();
        CallStats::applyFilters($statsQuery, $filters);
        $kpis = CallStats::kpis($statsQuery);

        $callsQuery = CallLog::query()
            ->with(['user:id,name', 'links.student:id,name,enrollment_number', 'followUp', 'recording'])
            ->orderByDesc('started_at')
            ->orderByDesc('id');
        CallStats::applyFilters($callsQuery, $filters);

        $calls = $callsQuery->paginate(30)->withQueryString();
        $groupedCalls = $calls->getCollection()->groupBy(
            fn (CallLog $call) => $call->started_at->timezone('Asia/Kolkata')->format('Y-m-d')
        );

        $staffList = User::role('staff')->orderBy('name')->get(['id', 'name']);

        return view('admin.calls.index', compact('kpis', 'calls', 'groupedCalls', 'filters', 'staffList'));
    }

    public function recording(Request $request, CallLog $call, CallRecordingService $recordings): JsonResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();

        try {
            $url = $recordings->signedPlaybackUrl($viewer, $call);
        } catch (AccessDeniedHttpException $e) {
            return response()->json(['error' => $e->getMessage()], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        }

        return response()->json(['url' => $url]);
    }
}
