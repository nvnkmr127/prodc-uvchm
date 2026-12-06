<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;

class AppConfigController extends Controller
{
    public function show(): JsonResponse
    {
        return ApiResponse::ok([
            'student' => [
                'min_version' => (string) Setting::get('mobile_student_min_version', '1.0.0'),
                'latest_version' => (string) Setting::get('mobile_student_latest_version', '1.0.0'),
            ],
            'staff' => [
                'min_version' => (string) Setting::get('mobile_staff_min_version', '1.0.0'),
                'latest_version' => (string) Setting::get('mobile_staff_latest_version', '1.0.0'),
                'apk_url' => (string) Setting::get('staff_apk_url', ''),
            ],
            'maintenance_mode' => filter_var(Setting::get('mobile_maintenance_mode', false), FILTER_VALIDATE_BOOLEAN),
            'attendance_threshold' => (int) Setting::get('attendance_threshold', 75),
        ]);
    }
}
