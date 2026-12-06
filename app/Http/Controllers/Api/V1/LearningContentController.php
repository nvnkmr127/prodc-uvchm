<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\LearningLesson;
use App\Services\Learning\ContentKeyService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class LearningContentController extends Controller
{
    public function __construct(
        private readonly ContentKeyService $keys,
    ) {}

    public function playback(Request $request, LearningLesson $lesson): JsonResponse
    {
        /** @var Model|null $owner */
        $owner = $request->user();
        if (! $owner) {
            return ApiResponse::fail('UNAUTHORIZED', 'Unauthenticated.', 401);
        }

        /** @var PersonalAccessToken|null $token */
        $token = method_exists($owner, 'currentAccessToken') ? $owner->currentAccessToken() : null;
        $deviceId = $request->header('X-Device-Id');

        try {
            $this->keys->verifyActiveDevice($owner, $token, $deviceId);
            $payload = $this->keys->playbackPayload($owner, $lesson);
        } catch (AccessDeniedHttpException $e) {
            return ApiResponse::fail('FORBIDDEN', $e->getMessage(), 403);
        }

        return ApiResponse::ok($payload);
    }

    public function key(Request $request, LearningLesson $lesson): Response|JsonResponse
    {
        /** @var Model|null $owner */
        $owner = $request->user();
        if (! $owner) {
            return ApiResponse::fail('UNAUTHORIZED', 'Unauthenticated.', 401);
        }

        /** @var PersonalAccessToken|null $token */
        $token = method_exists($owner, 'currentAccessToken') ? $owner->currentAccessToken() : null;
        $deviceId = $request->header('X-Device-Id');

        try {
            $this->keys->verifyActiveDevice($owner, $token, $deviceId);
            $rawKey = $this->keys->keyMaterial($owner, $lesson);
        } catch (AccessDeniedHttpException $e) {
            return ApiResponse::fail('FORBIDDEN', $e->getMessage(), 403);
        }

        if ($lesson->type === 'textbook') {
            return ApiResponse::ok([
                'key_b64' => base64_encode($rawKey),
                'iv_b64' => $lesson->encryption_iv,
            ]);
        }

        return response($rawKey, 200, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        ]);
    }
}
