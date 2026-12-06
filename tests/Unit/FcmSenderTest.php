<?php

namespace Tests\Unit;

use App\Services\Push\FcmSender;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FcmSenderTest extends TestCase
{
    public function test_returns_unconfigured_error_when_firebase_env_is_missing(): void
    {
        config([
            'push.firebase.project_id' => '',
            'push.firebase.client_email' => '',
            'push.firebase.private_key' => '',
        ]);

        $result = app(FcmSender::class)->send('token-1', 'Title', 'Body');

        $this->assertFalse($result['success']);
        $this->assertFalse($result['unregistered']);
        $this->assertSame('Firebase not configured', $result['error']);
    }

    public function test_sends_fcm_v1_message_and_detects_unregistered_tokens(): void
    {
        $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($res);
        openssl_pkey_export($res, $privateKey);

        config([
            'push.firebase.project_id' => 'uvchm-test',
            'push.firebase.client_email' => 'fcm@uvchm-test.iam.gserviceaccount.com',
            'push.firebase.private_key' => $privateKey,
        ]);

        Cache::flush();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test-token'], 200),
            'https://fcm.googleapis.com/v1/projects/uvchm-test/messages:send' => Http::sequence()
                ->push(['name' => 'projects/uvchm-test/messages/1'], 200)
                ->push(['error' => ['status' => 'NOT_FOUND', 'message' => 'Requested entity was not found.', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404),
        ]);

        $sender = app(FcmSender::class);

        $ok = $sender->send('good-token', 'Alert', 'Hello', ['type' => 'test'], 'alerts', 'high', 3);
        $this->assertTrue($ok['success']);
        $this->assertFalse($ok['unregistered']);

        $dead = $sender->send('dead-token', 'Alert', 'Hello');
        $this->assertFalse($dead['success']);
        $this->assertTrue($dead['unregistered']);
    }
}
