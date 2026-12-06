<?php

namespace Tests\Feature;

use App\Services\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublicPlayPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        OtpService::clearTestingCodes();
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200)]);
    }

    public function test_privacy_and_assetlinks_are_public(): void
    {
        $this->get('/privacy')
            ->assertStatus(200)
            ->assertSee('Privacy Policy');

        $this->getJson('/.well-known/assetlinks.json')
            ->assertStatus(200)
            ->assertJsonFragment(['package_name' => 'com.uvchm.student'])
            ->assertJsonFragment(['package_name' => 'com.uvchm.staff']);
    }

    public function test_delete_account_otp_flow_creates_deletion_request(): void
    {
        $this->get('/delete-account')->assertStatus(200);

        $this->post('/delete-account/request-otp', ['mobile' => '9876543210'])
            ->assertRedirect()
            ->assertSessionHas('otp_sent', true);

        $code = (string) OtpService::lastCodeFor('delete:9876543210', 'account_deletion');

        $this->post('/delete-account', [
            'mobile' => '9876543210',
            'otp' => $code,
            'reason' => 'Graduated',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('account_deletion_requests', [
            'mobile_last4' => '3210',
            'reason' => 'Graduated',
            'status' => 'pending',
        ]);
    }
}
