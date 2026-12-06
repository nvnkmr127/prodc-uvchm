<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\CollegeAdminDashboardController;
use App\Http\Controllers\Api\DashboardController as ApiDashboardController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffDashboardController extends Controller
{
    public function index(Request $request, DashboardService $dashboardService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::ok($dashboardService->getDashboardData($user));
    }

    public function collegeAdmin(CollegeAdminDashboardController $collegeAdmin): JsonResponse
    {
        return ApiResponse::ok($collegeAdmin->getDashboardData());
    }

    public function paymentModes(CollegeAdminDashboardController $collegeAdmin): JsonResponse
    {
        $data = $collegeAdmin->getDashboardData();

        return ApiResponse::ok($data['payment_modes'] ?? []);
    }

    public function stats(Request $request, ApiDashboardController $apiDashboard): JsonResponse
    {
        $response = $apiDashboard->stats($request);

        return ApiResponse::ok($response->getData(true), [], $response->getStatusCode());
    }

    public function storeMetrics(Request $request, ApiDashboardController $apiDashboard): JsonResponse
    {
        $apiDashboard->storeMetrics($request);

        return ApiResponse::ok(['recorded' => true]);
    }

    public function attendanceData(Request $request, CollegeAdminDashboardController $collegeAdmin): JsonResponse
    {
        $response = $collegeAdmin->getAttendanceData($request);

        return ApiResponse::ok($response->getData(true), [], $response->getStatusCode());
    }

    public function myActivities(Request $request, CollegeAdminDashboardController $collegeAdmin): JsonResponse
    {
        $response = $collegeAdmin->getMyActivitiesApi($request);

        return ApiResponse::ok($response->getData(true), [], $response->getStatusCode());
    }

    public function myPaymentData(Request $request, CollegeAdminDashboardController $collegeAdmin): JsonResponse
    {
        $response = $collegeAdmin->getMyPaymentData($request);

        return ApiResponse::ok($response->getData(true), [], $response->getStatusCode());
    }

    public function academicMetrics(CollegeAdminDashboardController $collegeAdmin): JsonResponse
    {
        $response = $collegeAdmin->academicMetrics();

        return ApiResponse::ok($response->getData(true), [], $response->getStatusCode());
    }

    public function enrollmentTrends(CollegeAdminDashboardController $collegeAdmin): JsonResponse
    {
        $response = $collegeAdmin->enrollmentTrends();

        return ApiResponse::ok($response->getData(true), [], $response->getStatusCode());
    }
}
