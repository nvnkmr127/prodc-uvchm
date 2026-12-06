<?php

namespace Tests\Feature\Api\V1;

use App\Jobs\SendPush;
use App\Models\Student;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class StudentDocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_upload_signed_url_and_staff_review_with_push(): void
    {
        Queue::fake();

        $disk = Storage::fake('r2');
        $disk->buildTemporaryUrlsUsing(
            fn (string $path, DateTimeInterface $exp) => "https://r2.example.test/{$path}?exp={$exp->getTimestamp()}"
        );

        $student = Student::factory()->create();
        $studentToken = $student->createToken('Phone', ['student', 'device:mobile'])->plainTextToken;

        $otherStudent = Student::factory()->create();
        $otherToken = $otherStudent->createToken('Phone2', ['student', 'device:mobile'])->plainTextToken;

        // Invalid mime rejected
        $this->withToken($studentToken)
            ->post('/api/v1/documents', [
                'type' => '10th',
                'file' => UploadedFile::fake()->create('bad.exe', 100, 'application/x-msdownload'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // Valid upload
        $upload = $this->withToken($studentToken)
            ->post('/api/v1/documents', [
                'type' => '10th',
                'file' => UploadedFile::fake()->create('marks.pdf', 200, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(201)
            ->assertJson(['success' => true, 'data' => ['type' => '10th', 'status' => 'pending']]);

        $docId = $upload->json('data.id');

        // Signed URL works for owner, 403 for other student
        $this->withToken($studentToken)
            ->getJson("/api/v1/documents/{$docId}/url")
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['url', 'expires_in']]);

        $this->withToken($otherToken)
            ->getJson("/api/v1/documents/{$docId}/url")
            ->assertStatus(403);

        // Staff review (requires manage students)
        Permission::firstOrCreate(['name' => 'manage students', 'guard_name' => 'web']);
        $staff = User::factory()->create(['status' => 'active']);
        $staff->givePermissionTo('manage students');
        $staffToken = $staff->createToken('Staff', ['staff'])->plainTextToken;

        $this->withToken($staffToken)
            ->postJson("/api/v1/staff/documents/{$docId}/review", [
                'status' => 'approved',
            ])
            ->assertStatus(200)
            ->assertJson(['data' => ['status' => 'approved']]);

        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => Student::class,
            'notifiable_id' => $student->id,
            'type' => 'document_reviewed',
        ]);
        Queue::assertPushed(SendPush::class, 1);
    }
}
