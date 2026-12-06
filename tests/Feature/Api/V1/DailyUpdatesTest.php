<?php

namespace Tests\Feature\Api\V1;

use App\Jobs\SendPush;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DailyUpdatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_faculty_can_post_daily_update_with_r2_attachment_and_push(): void
    {
        Queue::fake();
        Storage::fake('r2');

        Role::firstOrCreate(['name' => 'faculty', 'guard_name' => 'web']);
        $faculty = User::factory()->create(['status' => 'active']);
        $faculty->assignRole('faculty');

        $course = Course::create(['name' => 'HM', 'code' => 'HM']);
        $batch = Batch::create(['name' => 'HM-2026', 'course_id' => $course->id]);
        $student = Student::factory()->create(['batch_id' => $batch->id, 'status' => 'active']);

        $token = $faculty->createToken('staff', ['staff'])->plainTextToken;

        $this->withToken($token)
            ->post('/api/v1/staff/daily-updates', [
                'batch_id' => $batch->id,
                'title' => 'Kitchen Practical Notes',
                'body' => 'Bring chef coat tomorrow at 8 AM.',
                'attachments' => [UploadedFile::fake()->create('notes.pdf', 120, 'application/pdf')],
            ], ['Accept' => 'application/json'])
            ->assertStatus(201)
            ->assertJson(['success' => true, 'data' => ['title' => 'Kitchen Practical Notes']]);

        $this->assertDatabaseHas('daily_updates', [
            'batch_id' => $batch->id,
            'faculty_id' => $faculty->id,
            'title' => 'Kitchen Practical Notes',
        ]);

        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => Student::class,
            'notifiable_id' => $student->id,
            'type' => 'daily_update',
        ]);

        Queue::assertPushed(SendPush::class, 1);
    }
}
