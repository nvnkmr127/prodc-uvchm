<?php

namespace App\Http\Controllers\Api\V1\Admissions;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Visitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffVisitorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min(50, $request->integer('per_page', 25)));
        $paginator = Visitor::latest('id')->paginate($perPage);

        return ApiResponse::ok($paginator->items(), [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'visitor_name' => ['required', 'string', 'max:255'],
            'phone_number' => ['required', 'string', 'max:20'],
            'purpose_of_visit' => ['required', 'string', 'max:255'],
            'check_in_time' => ['required', 'date'],
            'check_out_time' => ['nullable', 'date', 'after_or_equal:check_in_time'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $visitor = Visitor::create($validated);

        return ApiResponse::ok($visitor, [], 201);
    }

    public function show(Visitor $visitor): JsonResponse
    {
        return ApiResponse::ok($visitor);
    }

    public function update(Request $request, Visitor $visitor): JsonResponse
    {
        $validated = $request->validate([
            'visitor_name' => ['required', 'string', 'max:255'],
            'phone_number' => ['required', 'string', 'max:20'],
            'purpose_of_visit' => ['required', 'string', 'max:255'],
            'check_in_time' => ['required', 'date'],
            'check_out_time' => ['nullable', 'date', 'after_or_equal:check_in_time'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $visitor->update($validated);

        return ApiResponse::ok($visitor->fresh());
    }

    public function destroy(Visitor $visitor): JsonResponse
    {
        $visitor->delete();

        return ApiResponse::ok(['deleted' => true]);
    }
}
