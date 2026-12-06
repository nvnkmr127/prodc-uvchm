<?php

namespace Tests\Feature\Admin;

use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class UserStaffPhonesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_and_sign_out_staff_phone(): void
    {
        Queue::fake();

        Permission::firstOrCreate(['name' => 'view backend', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'manage users', 'guard_name' => 'web']);

        $admin = User::factory()->create(['status' => 'active']);
        $admin->givePermissionTo(['view backend', 'manage users']);

        $staff = User::factory()->create(['status' => 'active']);
        $token = $staff->createToken('Redmi Note 13', ['staff']);

        $device = DeviceToken::create([
            'tokenable_type' => User::class,
            'tokenable_id' => $staff->id,
            'device_id' => 'staff-phone-9',
            'device_name' => 'Redmi Note 13',
            'app_version' => '1.0.2',
            'token_id' => $token->accessToken->id,
            'app' => 'staff',
            'notifications_enabled' => true,
            'last_seen_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.show', $staff))
            ->assertStatus(200)
            ->assertSee('Staff App Phones')
            ->assertSee('Redmi Note 13')
            ->assertSee('1.0.2');

        $this->actingAs($admin)
            ->delete(route('admin.users.devices.revoke', [$staff, $device]))
            ->assertRedirect();

        $device->refresh();
        $this->assertNotNull($device->revoked_at);
        $this->assertNull($device->token_id);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->accessToken->id]);
        $this->assertDatabaseHas('activity_log', [
            'description' => 'Signed out staff device',
            'subject_type' => User::class,
            'subject_id' => $staff->id,
        ]);
    }
}
