<?php

namespace App\Http\Controllers\Api\V1\Admissions;

use App\Http\Controllers\Admin\ReferralReportController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffReferralReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min(50, $request->integer('per_page', 25)));

        $query = Student::allYears()
            ->whereNotNull('referral_name')
            ->where('referral_name', '!=', '')
            ->latest('id');

        if ($request->filled('paid')) {
            if ($request->boolean('paid')) {
                $query->whereNotNull('referral_commission_paid_at');
            } else {
                $query->whereNull('referral_commission_paid_at');
            }
        }

        $paginator = $query->paginate($perPage);

        return ApiResponse::ok($paginator->items(), [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function markCommissionPaid(Request $request, Student $student): mixed
    {
        return app(ReferralReportController::class)->markCommissionPaid($request, $student);
    }

    public function bulkPay(Request $request): mixed
    {
        return app(ReferralReportController::class)->bulkMarkCommissionPaid($request);
    }
}
