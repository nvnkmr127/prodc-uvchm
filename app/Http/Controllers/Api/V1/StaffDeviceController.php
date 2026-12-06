<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\StaffDeviceResource;
use App\Http\Responses\ApiResponse;
use App\Models\DeviceToken;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class StaffDeviceController extends Controller
{
    public function myDevices(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $devices = DeviceToken::query()
            ->where('tokenable_type', User::class)
            ->where('tokenable_id', $user->id)
            ->where('app', 'staff')
            ->whereNull('revoked_at')
            ->orderByDesc('last_seen_at')
            ->get();

        return ApiResponse::ok(StaffDeviceResource::collection($devices));
    }

    public function revokeMyDevice(Request $request, DeviceToken $device): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($device->tokenable_type !== User::class || (int) $device->tokenable_id !== (int) $user->id || $device->app !== 'staff') {
            return ApiResponse::fail('FORBIDDEN', 'You cannot revoke this device.', 403);
        }

        $this->revokeDevice($device);

        return ApiResponse::ok(['revoked' => true]);
    }

    public function userDevices(User $user): JsonResponse
    {
        $devices = DeviceToken::query()
            ->where('tokenable_type', User::class)
            ->where('tokenable_id', $user->id)
            ->where('app', 'staff')
            ->orderByDesc('last_seen_at')
            ->get();

        return ApiResponse::ok(StaffDeviceResource::collection($devices));
    }

    public function revokeUserDevice(User $user, DeviceToken $device): JsonResponse
    {
        if ($device->tokenable_type !== User::class || (int) $device->tokenable_id !== (int) $user->id || $device->app !== 'staff') {
            return ApiResponse::fail('NOT_FOUND', 'Device not found for this user.', 404);
        }

        $this->revokeDevice($device);

        activity()
            ->causedBy(auth()->user())
            ->performedOn($user)
            ->withProperties(['device_id' => $device->device_id, 'device_name' => $device->device_name])
            ->log('Signed out staff device');

        app(NotificationService::class)->notify(
            $user,
            'device_signed_out',
            'Device signed out',
            "Your device ({$device->device_name}) was signed out by an administrator.",
            ['device_id' => $device->device_id],
            'alerts'
        );

        return ApiResponse::ok(['revoked' => true]);
    }

    private function revokeDevice(DeviceToken $device): void
    {
        if ($device->token_id) {
            PersonalAccessToken::where('id', $device->token_id)->delete();
        }

        $device->update([
            'revoked_at' => now(),
            'token_id' => null,
        ]);
    }
}
