<?php

namespace App\Services\Push;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class FcmSender
{
    private const OAUTH_TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const FCM_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /**
     * @param  array<string, scalar|null>  $data
     * @return array{success: bool, unregistered: bool, error: string|null}
     */
    public function send(
        string $fcmToken,
        string $title,
        string $body,
        array $data = [],
        string $channelId = 'account',
        string $priority = 'normal',
        int $badge = 0,
        ?string $collapseTag = null,
    ): array {
        $projectId = (string) config('push.firebase.project_id', '');
        $clientEmail = (string) config('push.firebase.client_email', '');
        $privateKey = str_replace('\n', "\n", (string) config('push.firebase.private_key', ''));

        if ($projectId === '' || $clientEmail === '' || $privateKey === '') {
            return ['success' => false, 'unregistered' => false, 'error' => 'Firebase not configured'];
        }

        try {
            $accessToken = $this->getAccessToken($clientEmail, $privateKey);
            if ($accessToken === null) {
                return ['success' => false, 'unregistered' => false, 'error' => 'Failed to obtain FCM OAuth token'];
            }

            $stringData = [];
            foreach ($data as $k => $v) {
                if ($v !== null) {
                    $stringData[(string) $k] = (string) $v;
                }
            }

            $androidNotification = [
                'channel_id' => $channelId,
                'notification_count' => max(0, $badge),
            ];
            if ($collapseTag !== null && $collapseTag !== '') {
                $androidNotification['tag'] = $collapseTag;
            }

            $response = Http::withToken($accessToken)
                ->timeout(10)
                ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                    'message' => [
                        'token' => $fcmToken,
                        'notification' => [
                            'title' => $title,
                            'body' => $body,
                        ],
                        'data' => $stringData,
                        'android' => [
                            'priority' => $priority === 'high' ? 'HIGH' : 'NORMAL',
                            'notification' => $androidNotification,
                        ],
                    ],
                ]);

            if ($response->successful()) {
                return ['success' => true, 'unregistered' => false, 'error' => null];
            }

            $responseBody = $response->json();
            $errorCode = (string) data_get($responseBody, 'error.details.0.errorCode', '');
            $status = (string) data_get($responseBody, 'error.status', '');
            $unregistered = $response->status() === 404
                || $errorCode === 'UNREGISTERED'
                || $status === 'NOT_FOUND';

            return [
                'success' => false,
                'unregistered' => $unregistered,
                'error' => (string) data_get($responseBody, 'error.message', 'FCM error '.$response->status()),
            ];
        } catch (Throwable $e) {
            Log::warning('FcmSender failed', ['error' => $e->getMessage()]);

            return ['success' => false, 'unregistered' => false, 'error' => $e->getMessage()];
        }
    }

    private function getAccessToken(string $clientEmail, string $privateKey): ?string
    {
        $cacheKey = 'fcm_oauth_token_'.md5($clientEmail);

        return Cache::remember($cacheKey, now()->addMinutes(55), function () use ($clientEmail, $privateKey) {
            $jwt = $this->createSignedJwt($clientEmail, $privateKey);
            if ($jwt === null) {
                return null;
            }

            $response = Http::asForm()->timeout(10)->post(self::OAUTH_TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            if (! $response->successful()) {
                return null;
            }

            return $response->json('access_token');
        });
    }

    private function createSignedJwt(string $clientEmail, string $privateKey): ?string
    {
        $now = time();
        $header = $this->base64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $this->base64UrlEncode((string) json_encode([
            'iss' => $clientEmail,
            'scope' => self::FCM_SCOPE,
            'aud' => self::OAUTH_TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $signingInput = "{$header}.{$claims}";
        $signature = '';

        if (! @openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            return null;
        }

        return $signingInput.'.'.$this->base64UrlEncode($signature);
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
