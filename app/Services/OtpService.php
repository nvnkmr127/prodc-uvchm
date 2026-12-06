<?php

namespace App\Services;

use App\Contracts\OtpSmsFallback;
use App\Models\OtpCode;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Hash;

class OtpService
{
    public const TTL_MINUTES = 5;

    public const MAX_ATTEMPTS = 5;

    public const RATE_LIMIT_MAX = 3;

    public const RATE_LIMIT_DECAY_MINUTES = 10;

    /** @var array<string, string> */
    private static array $testingCodes = [];

    public function __construct(
        private readonly WhatsAppService $whatsApp,
        private readonly OtpSmsFallback $smsFallback,
    ) {}

    public static function clearTestingCodes(): void
    {
        self::$testingCodes = [];
    }

    public static function lastCodeFor(string $identifier, string $purpose): ?string
    {
        if (! app()->environment('testing')) {
            return null;
        }

        $key = self::identifierHash($identifier).'|'.$purpose;

        return self::$testingCodes[$key] ?? null;
    }

    public static function identifierHash(string $identifier): string
    {
        $normalized = strtolower(trim($identifier));

        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }

    public function issue(string $identifier, string $phoneNumber, string $purpose): OtpCode
    {
        $identifierHash = self::identifierHash($identifier);

        $recentCount = OtpCode::query()
            ->where('identifier_hash', $identifierHash)
            ->where('purpose', $purpose)
            ->where('created_at', '>=', now()->subMinutes(self::RATE_LIMIT_DECAY_MINUTES))
            ->count();

        if ($recentCount >= self::RATE_LIMIT_MAX) {
            throw new ThrottleRequestsException('Too many OTP requests. Please try again later.');
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $otp = OtpCode::create([
            'identifier_hash' => $identifierHash,
            'code_hash' => Hash::make($code),
            'purpose' => $purpose,
            'attempts' => 0,
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        if (app()->environment('testing')) {
            self::$testingCodes[$identifierHash.'|'.$purpose] = $code;
        }

        if (! $this->whatsApp->sendOtp($phoneNumber, $code)) {
            $this->smsFallback->sendOtp($phoneNumber, $code);
        }

        return $otp;
    }

    public function verify(string $identifier, string $purpose, string $code): bool
    {
        $identifierHash = self::identifierHash($identifier);

        $otp = OtpCode::query()
            ->where('identifier_hash', $identifierHash)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if (! $otp || $otp->expires_at->isPast() || $otp->attempts >= self::MAX_ATTEMPTS) {
            return false;
        }

        $otp->increment('attempts');

        if (! Hash::check($code, $otp->code_hash)) {
            return false;
        }

        $otp->consumed_at = now();
        $otp->save();

        return true;
    }
}
