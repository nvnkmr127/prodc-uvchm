<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StaffLoginRequest;
use App\Http\Requests\Api\V1\StaffVerifyOtpRequest;
use App\Http\Resources\Api\V1\StaffMeResource;
use App\Http\Responses\ApiResponse;
use App\Models\DeviceToken;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class StaffAuthController extends Controller
{
    private const SENSITIVE_PERMISSIONS = [
        'manage financials',
        'manage hr',
        'manage payroll',
        'manage users',
        'manage roles',
        'manage permissions',
        'manage settings',
    ];

    private const SENSITIVE_ROLES = [
        'super-admin',
        'admin',
        'college-admin',
        'finance',
        'accountant',
        'hr',
        'principal',
        'management',
    ];

    public function login(StaffLoginRequest $request, OtpService $otpService): JsonResponse
    {
        $user = User::where('email', $request->string('email')->trim()->toString())->first();

        if (! $user || ! Hash::check($request->string('password')->toString(), (string) $user->password)) {
            return ApiResponse::fail('INVALID_CREDENTIALS', 'Invalid email or password.', 401);
        }

        if ($user->status !== null && ! $user->isActive()) {
            return ApiResponse::fail('ACCOUNT_INACTIVE', 'Your account is not active.', 403);
        }

        if ($this->requiresOtp($user)) {
            if (! $user->phone) {
                return ApiResponse::fail('PHONE_REQUIRED', 'A registered phone number is required for OTP verification.', 422);
            }

            $otpService->issue("staff:{$user->id}", $user->phone, 'staff_login');

            return ApiResponse::ok([
                'otp_required' => true,
                'expires_in' => OtpService::TTL_MINUTES * 60,
            ]);
        }

        return $this->issueStaffToken($user, $request);
    }

    public function verifyOtp(StaffVerifyOtpRequest $request, OtpService $otpService): JsonResponse
    {
        $user = User::where('email', $request->string('email')->trim()->toString())->first();

        if (! $user || ! $otpService->verify("staff:{$user->id}", 'staff_login', $request->string('otp')->trim()->toString())) {
            return ApiResponse::fail('OTP_INVALID', 'Invalid or expired OTP.', 422);
        }

        return $this->issueStaffToken($user, $request);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($user !== null && $token instanceof PersonalAccessToken) {
            DeviceToken::query()
                ->where('tokenable_type', User::class)
                ->where('tokenable_id', $user->id)
                ->where('app', 'staff')
                ->where('token_id', $token->id)
                ->update(['revoked_at' => now(), 'token_id' => null]);

            $token->delete();
        }

        return ApiResponse::ok(['logged_out' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::ok(new StaffMeResource($request->user()));
    }

    private function requiresOtp(User $user): bool
    {
        if ($user->hasAnyRole(self::SENSITIVE_ROLES)) {
            return true;
        }

        foreach (self::SENSITIVE_PERMISSIONS as $permission) {
            if ($user->hasPermissionTo($permission)) {
                return true;
            }
        }

        return false;
    }

    private function issueStaffToken(User $user, Request $request): JsonResponse
    {
        $deviceId = $request->string('device_id')->trim()->toString();
        $deviceName = $request->string('device_name')->trim()->toString();
        $expiresAt = now()->addDays(30);

        $token = $user->createToken($deviceName, ['staff'], $expiresAt);

        $deviceToken = DeviceToken::updateOrCreate(
            [
                'tokenable_type' => User::class,
                'tokenable_id' => $user->id,
                'device_id' => $deviceId,
                'app' => 'staff',
            ],
            [
                'device_name' => $deviceName,
                'platform' => $request->input('platform'),
                'app_version' => $request->input('app_version'),
                'token_id' => $token->accessToken->id,
                'last_seen_at' => now(),
                'revoked_at' => null,
            ]
        );

        if ($deviceToken->wasRecentlyCreated) {
            app(NotificationService::class)->notify(
                $user,
                'new_device_login',
                'Signed in on a new phone',
                "Your staff account was signed in on {$deviceName}.",
                ['device_id' => $deviceId],
                'alerts'
            );
        }

        return ApiResponse::ok([
            'otp_required' => false,
            'token' => $token->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => new StaffMeResource($user),
        ]);
    }
}
