<?php

namespace App\Http\Controllers;

use App\Models\AccountDeletionRequest;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicPlayPagesController extends Controller
{
    public function privacy(): View
    {
        return view('public.privacy');
    }

    public function deleteAccountForm(): View
    {
        return view('public.delete-account');
    }

    public function requestDeleteOtp(Request $request, OtpService $otpService): RedirectResponse
    {
        $validated = $request->validate([
            'mobile' => ['required', 'string', 'regex:/^[6-9][0-9]{9}$/'],
        ]);

        $mobile = (string) $validated['mobile'];
        $otpService->issue("delete:{$mobile}", $mobile, 'account_deletion');

        return back()
            ->with('otp_sent', true)
            ->with('mobile', $mobile);
    }

    public function submitDeleteAccount(Request $request, OtpService $otpService): RedirectResponse
    {
        $validated = $request->validate([
            'mobile' => ['required', 'string', 'regex:/^[6-9][0-9]{9}$/'],
            'otp' => ['required', 'string', 'digits:6'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $mobile = (string) $validated['mobile'];
        $otp = (string) $validated['otp'];

        if (! $otpService->verify("delete:{$mobile}", 'account_deletion', $otp)) {
            return back()
                ->withInput()
                ->with('otp_sent', true)
                ->with('mobile', $mobile)
                ->withErrors(['otp' => 'Invalid or expired OTP.']);
        }

        AccountDeletionRequest::create([
            'mobile_hash' => OtpService::identifierHash($mobile),
            'mobile_last4' => substr($mobile, -4),
            'requester_type' => 'student',
            'reason' => isset($validated['reason']) ? (string) $validated['reason'] : null,
            'status' => 'pending',
        ]);

        return back()->with('success', 'Your account deletion request has been submitted and will be processed within 7 working days.');
    }

    public function assetLinks(): JsonResponse
    {
        $studentFp = array_values(array_filter([(string) env('ANDROID_STUDENT_SHA256', '')]));
        $staffFp = array_values(array_filter([(string) env('ANDROID_STAFF_SHA256', '')]));

        $statements = [
            [
                'relation' => ['delegate_permission/common.handle_all_urls'],
                'target' => [
                    'namespace' => 'android_app',
                    'package_name' => 'com.uvchm.student',
                    'sha256_cert_fingerprints' => $studentFp,
                ],
            ],
            [
                'relation' => ['delegate_permission/common.handle_all_urls'],
                'target' => [
                    'namespace' => 'android_app',
                    'package_name' => 'com.uvchm.staff',
                    'sha256_cert_fingerprints' => $staffFp,
                ],
            ],
        ];

        return response()->json($statements);
    }
}
