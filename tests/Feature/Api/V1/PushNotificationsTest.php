<?php

namespace Tests\Feature\Api\V1;

use App\Jobs\SendPush;
use App\Models\DeviceToken;
use App\Models\Student;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\Push\FcmSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class PushNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_notify_creates_inbox_row_and_queues_push_respecting_preferences(): void
    {
        Queue::fake();

        $student = Student::factory()->create();
        $service = app(NotificationService::class);

        // Travel to daytime Asia/Kolkata (12:00)
        $this->travelTo(now('Asia/Kolkata')->setTime(12, 0));

        $service->notify($student, 'class_update', 'Class Update', 'Room changed to 204', [], 'classes');

        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => Student::class,
            'notifiable_id' => $student->id,
            'type' => 'class_update',
        ]);

        Queue::assertPushed(SendPush::class, 1);

        // Mute mutable category 'classes'
        $token = $student->createToken('test', ['student', 'device:mobile'])->plainTextToken;
        $this->withToken($token)->putJson('/api/v1/notification-preferences', [
            'preferences' => [
                ['category' => 'classes', 'enabled' => false],
                ['category' => 'fees', 'enabled' => false], // unmutable
            ],
        ])->assertStatus(200);

        $service->notify($student, 'class_update', 'Class Update 2', 'Lab at 3pm', [], 'classes');
        Queue::assertPushed(SendPush::class, 1); // still 1

        // Unmutable category still dispatches
        $service->notify($student, 'fee_due', 'Fee reminder', 'Due on 10 Dec', [], 'fees');
        Queue::assertPushed(SendPush::class, 2);
    }

    public function test_quiet_hours_delays_non_exempt_pushes_but_not_urgent(): void
    {
        Queue::fake();
        $student = Student::factory()->create();
        $service = app(NotificationService::class);

        $this->travelTo(now('Asia/Kolkata')->setTime(22, 30));

        $service->notify($student, 'class_update', 'Homework', 'Read ch. 3', [], 'classes');
        Queue::assertPushed(SendPush::class, fn (SendPush $job) => $job->delay !== null);

        $service->notify($student, 'emergency_alert', 'College closed', 'Heavy rain tomorrow', [], 'urgent');
        Queue::assertPushed(SendPush::class, fn (SendPush $job) => $job->channel === 'urgent' && $job->delay === null);
    }

    public function test_send_push_job_logs_delivery_and_deletes_unregistered_tokens(): void
    {
        $student = Student::factory()->create();
        $token = DeviceToken::create([
            'tokenable_type' => Student::class,
            'tokenable_id' => $student->id,
            'device_id' => 'dev-1',
            'fcm_token' => 'dead-fcm-token',
            'app' => 'student',
        ]);

        $sender = $this->createMock(FcmSender::class);
        $sender->expects($this->once())
            ->method('send')
            ->willReturn(['success' => false, 'unregistered' => true, 'error' => 'UNREGISTERED']);

        $job = new SendPush(Student::class, $student->id, 'Title', 'Body', ['type' => 'test']);
        $job->handle($sender);

        $this->assertDatabaseMissing('device_tokens', ['id' => $token->id]);
        $this->assertDatabaseHas('notification_logs', [
            'channel' => 'push',
            'recipient_type' => 'student',
            'recipient_id' => (string) $student->id,
            'delivery_status' => 'failed',
        ]);
    }

    public function test_fcm_token_moves_to_new_account_and_inbox_endpoints_work(): void
    {
        $student = Student::factory()->create();
        $staff = User::factory()->create();

        $studentToken = $student->createToken('test', ['student', 'device:mobile'])->plainTextToken;
        $this->withToken($studentToken)->postJson('/api/v1/auth/device/fcm-token', [
            'token' => 'shared-fcm-token',
            'device_id' => 'phone-1',
            'notifications_enabled' => true,
        ])->assertStatus(200);

        $staffToken = $staff->createToken('test', ['staff'])->plainTextToken;
        $this->withToken($staffToken)->postJson('/api/v1/staff/devices/fcm-token', [
            'token' => 'shared-fcm-token',
            'device_id' => 'phone-1',
            'notifications_enabled' => true,
        ])->assertStatus(200);

        $this->assertSame(1, DeviceToken::where('fcm_token', 'shared-fcm-token')->count());
        $this->assertDatabaseHas('device_tokens', [
            'tokenable_type' => User::class,
            'tokenable_id' => $staff->id,
            'fcm_token' => 'shared-fcm-token',
        ]);

        // Inbox endpoints on staff
        $notification = DatabaseNotification::create([
            'id' => (string) Str::uuid(),
            'type' => 'new_device_login',
            'notifiable_type' => User::class,
            'notifiable_id' => $staff->id,
            'data' => ['title' => 'New login', 'body' => 'Signed in'],
        ]);

        $this->withToken($staffToken)->getJson('/api/v1/staff/notifications/unread-count')
            ->assertStatus(200)
            ->assertJson(['data' => ['unread_count' => 1]]);

        $this->withToken($staffToken)->getJson('/api/v1/staff/notifications?unread=1')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->withToken($staffToken)->postJson("/api/v1/staff/notifications/{$notification->id}/read")
            ->assertStatus(200);

        $this->withToken($staffToken)->getJson('/api/v1/staff/notifications/unread-count')
            ->assertStatus(200)
            ->assertJson(['data' => ['unread_count' => 0]]);
    }
}
