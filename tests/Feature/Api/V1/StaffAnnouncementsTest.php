<?php

namespace Tests\Feature\Api\V1;

use App\Jobs\SendPush;
use App\Models\Announcement;
use App\Models\Attendance\NotificationLog;
use App\Models\Batch;
use App\Models\Course;
use App\Models\DeviceToken;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class StaffAnnouncementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_without_permission_cannot_send_or_list_announcements(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['staff']);

        $this->getJson('/api/v1/staff/announcements')->assertForbidden();
        $this->postJson('/api/v1/staff/announcements', [
            'title' => 'Notice',
            'body' => 'Body',
            'audience' => ['all' => true],
        ])->assertForbidden();
        $this->getJson('/api/v1/staff/push/stats')->assertForbidden();
    }

    public function test_staff_can_send_immediate_batch_announcement_and_list_it(): void
    {
        Queue::fake();

        Permission::findOrCreate('send announcements', 'web');
        $user = User::factory()->create();
        $user->givePermissionTo('send announcements');
        Sanctum::actingAs($user, ['staff']);

        $course = Course::factory()->create();
        $batch = Batch::factory()->create(['course_id' => $course->id]);
        $student = Student::factory()->create([
            'course_id' => $course->id,
            'batch_id' => $batch->id,
            'status' => 'active',
        ]);

        $response = $this->postJson('/api/v1/staff/announcements', [
            'title' => 'Lab Tomorrow',
            'body' => 'Report at 9 AM.',
            'audience' => ['batches' => [$batch->id]],
            'channel' => 'announcements',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.title', 'Lab Tomorrow')
            ->assertJsonPath('data.recipients_count', 1);

        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => Student::class,
            'notifiable_id' => $student->id,
        ]);

        Queue::assertPushed(SendPush::class, 1);

        $this->getJson('/api/v1/staff/announcements')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Lab Tomorrow');
    }

    public function test_scheduled_announcement_waits_for_due_command(): void
    {
        Queue::fake();

        Permission::findOrCreate('send announcements', 'web');
        $user = User::factory()->create();
        $user->givePermissionTo('send announcements');
        Sanctum::actingAs($user, ['staff']);

        $student = Student::factory()->create(['status' => 'active']);

        $future = now('Asia/Kolkata')->addHour()->format('Y-m-d H:i:s');

        $this->postJson('/api/v1/staff/announcements', [
            'title' => 'Tomorrow Notice',
            'body' => 'See you tomorrow.',
            'audience' => ['all' => true],
            'send_at' => $future,
        ])->assertCreated()
            ->assertJsonPath('data.sent_at', null);

        Queue::assertNothingPushed();

        Announcement::query()->update(['send_at' => now()->subMinute()]);

        $this->artisan('announcements:send-due')->assertExitCode(0);

        Queue::assertPushed(SendPush::class);
        $this->assertNotNull(Announcement::first()?->sent_at);
        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => Student::class,
            'notifiable_id' => $student->id,
        ]);
    }

    public function test_push_stats_requires_manage_settings_and_returns_counts(): void
    {
        Permission::findOrCreate('manage settings', 'web');
        $user = User::factory()->create();
        $user->givePermissionTo('manage settings');
        Sanctum::actingAs($user, ['staff']);

        DeviceToken::create([
            'tokenable_type' => User::class,
            'tokenable_id' => $user->id,
            'device_id' => 'dev-off',
            'fcm_token' => 'tok-off',
            'app' => 'staff',
            'notifications_enabled' => false,
        ]);

        NotificationLog::create([
            'notification_type' => 'custom',
            'category' => 'system',
            'priority' => 'normal',
            'channel' => 'push',
            'recipient_type' => 'faculty',
            'recipient_id' => (string) $user->id,
            'subject' => 'Test',
            'message' => 'Body',
            'delivery_status' => 'sent',
            'sent_at' => now(),
        ]);

        $this->getJson('/api/v1/staff/push/stats')
            ->assertOk()
            ->assertJsonPath('data.sent', 1)
            ->assertJsonPath('data.notifications_off_devices', 1);
    }

    public function test_web_admin_announcements_page_and_store(): void
    {
        Queue::fake();

        Permission::findOrCreate('send announcements', 'web');
        $user = User::factory()->create();
        $user->givePermissionTo('send announcements');

        $this->actingAs($user)
            ->get('/admin/announcements')
            ->assertOk()
            ->assertSee('Compose Announcement');

        $this->actingAs($user)
            ->post('/admin/announcements', [
                'title' => 'Web Notice',
                'body' => 'From web admin',
                'all' => '1',
                'channel' => 'announcements',
            ])
            ->assertRedirect(route('admin.announcements.index'));

        $this->assertDatabaseHas('announcements', ['title' => 'Web Notice']);
    }
}
