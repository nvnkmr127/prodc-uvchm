<?php

namespace Tests\Feature\Admin;

use App\Models\Attendance\ParentContact;
use App\Models\DeviceToken;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class StudentAppTabTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_student_app_tab_and_reset_device(): void
    {
        Permission::firstOrCreate(['name' => 'view backend', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'manage students', 'guard_name' => 'web']);

        $admin = User::factory()->create(['status' => 'active']);
        $admin->givePermissionTo(['view backend', 'manage students']);

        $student = Student::factory()->create();
        $token = $student->createToken('Pixel 8', ['student', 'device:mobile']);

        $device = DeviceToken::create([
            'tokenable_type' => Student::class,
            'tokenable_id' => $student->id,
            'device_id' => 'stu-phone-1',
            'device_name' => 'Pixel 8',
            'app' => 'student',
            'notifications_enabled' => true,
            'last_seen_at' => now(),
        ]);

        ParentContact::create([
            'student_id' => $student->id,
            'contact_type' => 'primary',
            'contact_name' => 'Ramesh Rao',
            'relationship' => 'father',
            'primary_phone' => '9876543210',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.students.show', $student))
            ->assertStatus(200)
            ->assertSee('Pixel 8')
            ->assertSee('Ramesh Rao')
            ->assertSee('Reset device');

        $this->actingAs($admin)
            ->post(route('admin.students.reset-device', $student))
            ->assertRedirect();

        $device->refresh();
        $this->assertNotNull($device->revoked_at);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->accessToken->id]);
        $this->assertDatabaseHas('activity_log', [
            'description' => 'Reset student mobile device',
            'subject_type' => Student::class,
            'subject_id' => $student->id,
        ]);
    }
}
