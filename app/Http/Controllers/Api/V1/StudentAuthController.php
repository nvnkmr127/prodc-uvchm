<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StudentRequestOtpRequest;
use App\Http\Requests\Api\V1\StudentVerifyOtpRequest;
use App\Http\Resources\Api\V1\StudentMeResource;
use App\Http\Responses\ApiResponse;
use App\Models\DeviceToken;
use App\Models\Student;
use App\Services\NotificationService;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class StudentAuthController extends Controller
{
    public function requestOtp(StudentRequestOtpRequest $request, OtpService $otpService): JsonResponse
    {
        $enrollmentNumber = $request->string('enrollment_number')->trim()->toString();
        $mobile = $request->string('mobile')->trim()->toString();

        $student = Student::query()
            ->where('enrollment_number', $enrollmentNumber)
            ->where(function ($query) use ($mobile) {
                $query->where('student_mobile', $mobile)
                    ->orWhere('student_mobile', 'LIKE', '%'.substr($mobile, -10));
            })
            ->first();

        if (! $student) {
            return ApiResponse::fail(
                'INVALID_CREDENTIALS',
                'No student found with that enrollment number and student mobile.',
                422
            );
        }

        $otpService->issue("student:{$student->id}", $mobile, 'student_login');

        return ApiResponse::ok([
            'sent' => true,
            'expires_in' => OtpService::TTL_MINUTES * 60,
        ]);
    }

    public function verifyOtp(StudentVerifyOtpRequest $request, OtpService $otpService): JsonResponse
    {
        $enrollmentNumber = $request->string('enrollment_number')->trim()->toString();
        $otp = $request->string('otp')->trim()->toString();
        $deviceId = $request->string('device_id')->trim()->toString();
        $deviceName = $request->string('device_name')->trim()->toString();

        $student = Student::query()
            ->where('enrollment_number', $enrollmentNumber)
            ->whereNotNull('student_mobile')
            ->first();

        if (! $student || ! $otpService->verify("student:{$student->id}", 'student_login', $otp)) {
            return ApiResponse::fail('OTP_INVALID', 'Invalid or expired OTP.', 422);
        }

        // Enforce 1-device lock on mobile student tokens
        $revokedPrevious = $student->tokens()
            ->whereJsonContains('abilities', 'device:mobile')
            ->delete();

        DeviceToken::query()
            ->where('tokenable_type', Student::class)
            ->where('tokenable_id', $student->id)
            ->where('app', 'student')
            ->where('device_id', '!=', $deviceId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        DeviceToken::updateOrCreate(
            [
                'tokenable_type' => Student::class,
                'tokenable_id' => $student->id,
                'device_id' => $deviceId,
                'app' => 'student',
            ],
            [
                'device_name' => $deviceName,
                'last_seen_at' => now(),
                'revoked_at' => null,
            ]
        );

        $abilities = $student->status === 'graduated'
            ? ['student', 'alumni', 'device:mobile']
            : ['student', 'device:mobile'];

        $expiresAt = now()->addDays(90);
        $token = $student->createToken($deviceName, $abilities, $expiresAt);

        if ($revokedPrevious > 0) {
            app(NotificationService::class)->notify(
                $student,
                'new_device_login',
                'Signed in on a new phone',
                "Your account was signed in on {$deviceName}.",
                ['device_id' => $deviceId],
                'account'
            );
        }

        return ApiResponse::ok([
            'token' => $token->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
            'student' => new StudentMeResource($student),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        if ($user !== null && $request->filled('device_id')) {
            DeviceToken::query()
                ->where('tokenable_type', $user->getMorphClass())
                ->where('tokenable_id', $user->getKey())
                ->where('app', 'student')
                ->where('device_id', $request->string('device_id')->trim()->toString())
                ->update(['revoked_at' => now()]);
        }

        return ApiResponse::ok(['logged_out' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::ok(new StudentMeResource($request->user()));
    }

    public function deleteAccount(Request $request): JsonResponse
    {
        $user = $request->user();

        DeviceToken::query()
            ->where('tokenable_type', $user->getMorphClass())
            ->where('tokenable_id', $user->getKey())
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        $user->tokens()->delete();

        return ApiResponse::ok(['deleted' => true, 'message' => 'Account access revoked. Data retained per institutional policy.']);
    }
}
