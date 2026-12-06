<?php

namespace Tests\Feature;

use App\Contracts\OtpSmsFallback;
use App\Services\OtpService;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OtpServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        OtpService::clearTestingCodes();
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200)]);
    }

    public function test_issue_and_verify_otp_and_reject_reuse(): void
    {
        config([
            'services.whatsapp.api_url' => 'https://graph.facebook.com/v18.0/123',
            'services.whatsapp.api_token' => 'test-token',
        ]);

        $service = app(OtpService::class);
        $otp = $service->issue('student:9876543210', '9876543210', 'student_login');
        $code = OtpService::lastCodeFor('student:9876543210', 'student_login');

        $this->assertNotNull($code);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertTrue(Hash::check($code, $otp->code_hash));

        $this->assertTrue($service->verify('student:9876543210', 'student_login', $code));
        $this->assertFalse($service->verify('student:9876543210', 'student_login', $code));
    }

    public function test_expired_otp_is_rejected(): void
    {
        $service = app(OtpService::class);
        $service->issue('student:9876543210', '9876543210', 'student_login');
        $code = OtpService::lastCodeFor('student:9876543210', 'student_login');

        $this->travel(OtpService::TTL_MINUTES + 1)->minutes();

        $this->assertFalse($service->verify('student:9876543210', 'student_login', (string) $code));
    }

    public function test_max_attempts_lock_out_otp(): void
    {
        $service = app(OtpService::class);
        $service->issue('student:9876543210', '9876543210', 'student_login');
        $code = (string) OtpService::lastCodeFor('student:9876543210', 'student_login');
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < OtpService::MAX_ATTEMPTS; $i++) {
            $this->assertFalse($service->verify('student:9876543210', 'student_login', $wrong));
        }

        $this->assertFalse($service->verify('student:9876543210', 'student_login', $code));
    }

    public function test_rate_limit_blocks_fourth_issue_within_ten_minutes(): void
    {
        $service = app(OtpService::class);

        for ($i = 0; $i < OtpService::RATE_LIMIT_MAX; $i++) {
            $service->issue('parent:9876543210', '9876543210', 'parent_login');
        }

        $this->expectException(ThrottleRequestsException::class);
        $service->issue('parent:9876543210', '9876543210', 'parent_login');
    }

    public function test_sms_fallback_is_called_when_whatsapp_fails(): void
    {
        $whatsApp = $this->createMock(WhatsAppService::class);
        $whatsApp->expects($this->once())->method('sendOtp')->willReturn(false);

        $smsFallback = $this->createMock(OtpSmsFallback::class);
        $smsFallback->expects($this->once())->method('sendOtp')->willReturn(true);

        $service = new OtpService($whatsApp, $smsFallback);
        $service->issue('student:9876543210', '9876543210', 'student_login');
    }
}
