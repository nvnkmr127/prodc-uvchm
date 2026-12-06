<?php

namespace Tests\Feature\Api\V1;

use App\Models\LearningCourse;
use App\Models\LearningEnrollment;
use App\Models\LearningLesson;
use App\Models\LearningModule;
use App\Models\Student;
use App\Services\Learning\ContentKeyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContentKeyServerTest extends TestCase
{
    use RefreshDatabase;

    public function test_enrolled_student_on_active_device_gets_playback_and_key_while_stale_device_is_blocked(): void
    {
        Storage::fake('r2');

        $course = LearningCourse::create([
            'title' => 'Front Office Mastery',
            'price' => 999,
            'validity_days' => 365,
            'is_published' => true,
        ]);
        $module = LearningModule::create(['course_id' => $course->id, 'title' => 'Module 1', 'position' => 1]);
        $rawHex = bin2hex(random_bytes(16));
        $lesson = LearningLesson::create([
            'module_id' => $module->id,
            'title' => 'Check-in Etiquette',
            'type' => 'video',
            'position' => 1,
            'r2_prefix' => "videos/{$course->id}/1",
            'duration_seconds' => 300,
            'is_free_preview' => false,
            'encryption_key' => $rawHex,
            'packaging_status' => 'ready',
        ]);

        $student = Student::factory()->create();
        $unenrolledStudent = Student::factory()->create();

        LearningEnrollment::create([
            'owner_type' => $student->getMorphClass(),
            'owner_id' => $student->id,
            'course_id' => $course->id,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addDays(30),
        ]);

        $oldToken = $student->createToken('OldPhone', ['student'])->plainTextToken;
        $activeToken = $student->createToken('NewPhone', ['student'])->plainTextToken;
        $unenrolledToken = $unenrolledStudent->createToken('OtherPhone', ['student'])->plainTextToken;

        // Unenrolled student gets 403
        $this->withToken($unenrolledToken)
            ->getJson("/api/v1/lessons/{$lesson->id}/key")
            ->assertForbidden();

        // Stale device token gets 403 (1-device check)
        $this->withToken($oldToken)
            ->getJson("/api/v1/lessons/{$lesson->id}/key")
            ->assertForbidden();

        // Active enrolled device gets playback & raw 16-byte AES-128 key
        $this->withToken($activeToken)
            ->getJson("/api/v1/lessons/{$lesson->id}/playback")
            ->assertOk()
            ->assertJsonPath('data.lesson_id', $lesson->id)
            ->assertJsonStructure(['data' => ['stream_url', 'key_url', 'expires_in']]);

        $keyResponse = $this->withToken($activeToken)
            ->get("/api/v1/lessons/{$lesson->id}/key")
            ->assertOk();

        $this->assertSame(16, strlen((string) $keyResponse->getContent()));
    }

    public function test_textbook_aes256_gcm_encryption_roundtrip(): void
    {
        $plaintext = '%PDF-1.4 sample textbook content';
        $encrypted = ContentKeyService::encryptTextbookBytes($plaintext);

        $raw = $encrypted['ciphertext'];
        $tag = substr($raw, -16);
        $ciphertext = substr($raw, 0, -16);
        $decrypted = openssl_decrypt(
            $ciphertext,
            'aes-256-gcm',
            hex2bin($encrypted['key_hex']) ?: '',
            OPENSSL_RAW_DATA,
            base64_decode($encrypted['iv_b64']),
            $tag,
        );

        $this->assertSame($plaintext, $decrypted);
    }
}
