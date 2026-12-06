<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ParentRequestOtpRequest;
use App\Http\Requests\Api\V1\ParentVerifyOtpRequest;
use App\Http\Resources\Api\V1\StudentMeResource;
use App\Http\Responses\ApiResponse;
use App\Models\Attendance\ParentContact;
use App\Models\Student;
use App\Services\OtpService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ParentAuthController extends Controller
{
    public function requestOtp(ParentRequestOtpRequest $request, OtpService $otpService): JsonResponse
    {
        $mobile = $request->string('mobile')->trim()->toString();
        $phoneHash = ParentContact::phoneHash($mobile);

        if ($phoneHash === null || $this->linkedStudents($mobile, $phoneHash)->isEmpty()) {
            return ApiResponse::fail('PARENT_NOT_FOUND', 'No student linked to this mobile number.', 422);
        }

        $otpService->issue("parent:{$phoneHash}", $mobile, 'parent_login');

        return ApiResponse::ok([
            'sent' => true,
            'expires_in' => OtpService::TTL_MINUTES * 60,
        ]);
    }

    public function verifyOtp(ParentVerifyOtpRequest $request, OtpService $otpService): JsonResponse
    {
        $mobile = $request->string('mobile')->trim()->toString();
        $otp = $request->string('otp')->trim()->toString();
        $deviceName = $request->string('device_name')->trim()->toString() ?: 'Parent Mobile';
        $phoneHash = ParentContact::phoneHash($mobile);

        if ($phoneHash === null || ! $otpService->verify("parent:{$phoneHash}", 'parent_login', $otp)) {
            return ApiResponse::fail('OTP_INVALID', 'Invalid or expired OTP.', 422);
        }

        $children = $this->linkedStudents($mobile, $phoneHash);
        if ($children->isEmpty()) {
            return ApiResponse::fail('PARENT_NOT_FOUND', 'No student linked to this mobile number.', 422);
        }

        $parentContact = ParentContact::query()
            ->where('is_active', true)
            ->where('primary_phone_hash', $phoneHash)
            ->first();

        if (! $parentContact) {
            /** @var Student $firstStudent */
            $firstStudent = $children->first();
            $parentContact = ParentContact::create([
                'student_id' => $firstStudent->id,
                'contact_type' => 'primary',
                'contact_name' => $firstStudent->father_name ?: 'Parent',
                'relationship' => 'father',
                'primary_phone' => $mobile,
                'is_active' => true,
            ]);
        }

        $expiresAt = now()->addDays(90);
        $token = $parentContact->createToken($deviceName, ['parent'], $expiresAt);

        return ApiResponse::ok([
            'token' => $token->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
            'children' => StudentMeResource::collection($children),
        ]);
    }

    public function children(Request $request): JsonResponse
    {
        /** @var ParentContact $parent */
        $parent = $request->user();
        $phoneHash = $parent->primary_phone_hash ?: ParentContact::phoneHash($parent->primary_phone);
        $mobile = (string) $parent->primary_phone;

        if ($phoneHash === null) {
            return ApiResponse::ok([]);
        }

        return ApiResponse::ok(StudentMeResource::collection($this->linkedStudents($mobile, $phoneHash)));
    }

    public function childMe(Request $request): JsonResponse
    {
        /** @var Student $student */
        $student = $request->attributes->get('parent_student');

        return ApiResponse::ok(new StudentMeResource($student));
    }

    /**
     * @return Collection<int, Student>
     */
    private function linkedStudents(string $mobile, string $phoneHash): Collection
    {
        $last10 = substr($mobile, -10);

        $contactStudentIds = ParentContact::query()
            ->where('is_active', true)
            ->where('primary_phone_hash', $phoneHash)
            ->pluck('student_id');

        return Student::query()
            ->whereIn('id', $contactStudentIds)
            ->orWhere(function ($query) use ($last10) {
                $query->where('father_mobile', $last10)
                    ->orWhere('father_mobile', 'LIKE', '%'.$last10);
            })
            ->orderBy('id')
            ->get();
    }
}
