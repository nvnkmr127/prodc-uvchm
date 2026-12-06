<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\DeviceToken;
use App\Models\Learner;
use App\Services\OtpService;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LearnerAuthController extends Controller
{
    public function requestOtp(Request $request, OtpService $otpService): JsonResponse
    {
        $validated = $request->validate([
            'mobile' => ['required', 'string', 'min:10', 'max:20'],
        ]);

        $mobile = trim((string) $validated['mobile']);
        $learner = Learner::query()
            ->where('mobile', $mobile)
            ->where('is_active', true)
            ->first();

        if ($learner) {
            try {
                $otpService->issue("learner:{$learner->id}", $learner->mobile, 'learner_login');
            } catch (ThrottleRequestsException $e) {
                return ApiResponse::fail('RATE_LIMITED', $e->getMessage(), 429);
            }
        }

        return ApiResponse::ok([
            'message' => 'If your mobile number is registered, an OTP has been sent.',
            'ttl_minutes' => OtpService::TTL_MINUTES,
        ]);
    }

    public function verifyOtp(Request $request, OtpService $otpService): JsonResponse
    {
        $validated = $request->validate([
            'mobile' => ['required', 'string', 'min:10', 'max:20'],
            'otp' => ['required', 'string', 'size:6'],
            'device_id' => ['required', 'string', 'max:120'],
            'device_name' => ['required', 'string', 'max:120'],
        ]);

        $mobile = trim((string) $validated['mobile']);
        $learner = Learner::query()
            ->where('mobile', $mobile)
            ->where('is_active', true)
            ->first();

        if (! $learner || ! $otpService->verify("learner:{$learner->id}", 'learner_login', (string) $validated['otp'])) {
            return ApiResponse::fail('OTP_INVALID', 'Invalid or expired OTP.', 422);
        }

        // 1-device lock
        $learner->tokens()->whereJsonContains('abilities', 'device:mobile')->delete();

        $deviceId = trim((string) $validated['device_id']);
        $deviceName = trim((string) $validated['device_name']);

        $expiresAt = now()->addDays(90);
        $token = $learner->createToken($deviceName, ['learner', 'device:mobile'], $expiresAt);

        DeviceToken::updateOrCreate(
            [
                'tokenable_type' => Learner::class,
                'tokenable_id' => $learner->id,
                'device_id' => $deviceId,
                'app' => 'student',
            ],
            [
                'token_id' => $token->accessToken->id,
                'device_name' => $deviceName,
                'last_seen_at' => now(),
                'revoked_at' => null,
            ]
        );

        return ApiResponse::ok([
            'token' => $token->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
            'learner' => $learner->only(['id', 'name', 'mobile', 'email']),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var Learner|null $learner */
        $learner = $request->user();
        if (! $learner) {
            return ApiResponse::fail('NOT_FOUND', 'Learner not found.', 404);
        }

        return ApiResponse::ok($learner->only(['id', 'name', 'mobile', 'email']));
    }
}
