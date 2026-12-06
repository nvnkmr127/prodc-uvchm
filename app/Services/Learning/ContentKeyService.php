<?php

namespace App\Services\Learning;

use App\Models\DeviceToken;
use App\Models\LearningEnrollment;
use App\Models\LearningLesson;
use App\Support\SignedFile;
use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class ContentKeyService
{
    /**
     * Enforce 1-device check: if the owner has a bound DeviceToken for this token,
     * an X-Device-Id header (when supplied) must match it, and the token must be
     * the owner's latest active device token.
     */
    public function verifyActiveDevice(Model $owner, ?PersonalAccessToken $token, ?string $deviceId = null): void
    {
        if (! $token) {
            throw new AccessDeniedHttpException('Authentication token required.');
        }

        $boundDevice = DeviceToken::query()
            ->where('tokenable_type', $owner->getMorphClass())
            ->where('tokenable_id', $owner->getKey())
            ->where('token_id', $token->id)
            ->first();

        if ($boundDevice && $deviceId !== null && $deviceId !== '' && $boundDevice->device_id !== $deviceId) {
            throw new AccessDeniedHttpException('This session is bound to a different device.');
        }

        $latestTokenId = PersonalAccessToken::query()
            ->where('tokenable_type', $owner->getMorphClass())
            ->where('tokenable_id', $owner->getKey())
            ->latest('id')
            ->value('id');
        if ($latestTokenId !== null && (int) $latestTokenId !== (int) $token->id) {
            throw new AccessDeniedHttpException('A newer device is active on this account.');
        }
    }

    public function hasAccess(Model $owner, LearningLesson $lesson): bool
    {
        if ($lesson->is_free_preview) {
            return true;
        }

        $lesson->loadMissing('module');
        $courseId = $lesson->module?->course_id;
        if (! $courseId) {
            return false;
        }

        $enrolled = LearningEnrollment::query()
            ->where('owner_type', $owner->getMorphClass())
            ->where('owner_id', $owner->getKey())
            ->where('course_id', $courseId)
            ->where('starts_at', '<=', now())
            ->where('expires_at', '>=', now())
            ->exists();

        if (! $enrolled) {
            return false;
        }

        return app(LearningService::class)->isLessonUnlocked($owner, $lesson);
    }

    /**
     * @return array<string, mixed>
     */
    public function playbackPayload(Model $owner, LearningLesson $lesson): array
    {
        if (! $this->hasAccess($owner, $lesson)) {
            throw new AccessDeniedHttpException('You are not enrolled in this course.');
        }

        $prefix = rtrim((string) $lesson->r2_prefix, '/');
        $manifestKey = match ($lesson->type) {
            'textbook' => "{$prefix}/book.enc",
            'audio' => "{$prefix}/audio.m3u8",
            default => "{$prefix}/master.m3u8",
        };

        return [
            'lesson_id' => $lesson->id,
            'type' => $lesson->type,
            'duration_seconds' => $lesson->duration_seconds,
            'stream_url' => $prefix !== '' ? SignedFile::url($manifestKey, 60) : null,
            'key_url' => route('api.v1.lessons.key', ['lesson' => $lesson->id]),
            'expires_in' => 60,
        ];
    }

    /**
     * Returns raw 16-byte AES-128 key for HLS, or JSON {key_b64, iv_b64} for AES-256-GCM textbook.
     */
    public function keyMaterial(Model $owner, LearningLesson $lesson): string
    {
        if (! $this->hasAccess($owner, $lesson)) {
            throw new AccessDeniedHttpException('You are not enrolled in this course.');
        }

        $hex = (string) $lesson->encryption_key;
        if ($hex === '') {
            throw new AccessDeniedHttpException('Encryption key not configured for this lesson.');
        }

        $raw = @hex2bin($hex);
        if ($raw === false) {
            return $hex;
        }

        return $raw;
    }

    /**
     * Encrypt textbook PDF bytes with AES-256-GCM for R2 upload.
     *
     * @return array{ciphertext: string, key_hex: string, iv_b64: string}
     */
    public static function encryptTextbookBytes(string $plaintext): array
    {
        $key = random_bytes(32);
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($ciphertext === false) {
            throw new \RuntimeException('Textbook encryption failed.');
        }

        return [
            'ciphertext' => $ciphertext.$tag,
            'key_hex' => bin2hex($key),
            'iv_b64' => base64_encode($iv),
        ];
    }
}
