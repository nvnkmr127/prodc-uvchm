<?php

namespace Tests\Feature\Admin;

use App\Models\CallLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CallsWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_calls_page_and_toggle_user_call_sync(): void
    {
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        $manageUsers = Permission::firstOrCreate(['name' => 'manage users', 'guard_name' => 'web']);

        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('super-admin');
        $admin->givePermissionTo($manageUsers);

        $staff = User::factory()->create(['status' => 'active', 'call_sync_enabled' => true]);

        CallLog::create([
            'user_id' => $staff->id,
            'phone_hash' => hash('sha256', '76543210'),
            'phone_last4' => '3210',
            'external_ref' => 'web-test@1',
            'direction' => 'outgoing',
            'started_at' => now(),
            'duration_seconds' => 45,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.calls.index'))
            ->assertOk()
            ->assertSee('Call Logs')
            ->assertSee('***3210');

        $this->actingAs($admin)
            ->post(route('admin.users.toggle-call-sync', $staff))
            ->assertRedirect();

        $this->assertFalse((bool) $staff->fresh()?->getAttribute('call_sync_enabled'));
    }
}
