<?php

namespace Tests\Feature\Api\V1;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffSystemAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_with_permissions_can_access_settings_roles_permissions_and_users(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $perms = collect(['manage settings', 'manage permissions', 'manage roles', 'manage users'])
            ->map(fn ($name) => Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));

        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('staff');
        $admin->givePermissionTo($perms);
        $token = $admin->createToken('StaffApp', ['staff'])->plainTextToken;

        Setting::set('attendance_threshold', '80');

        $this->withToken($token)->getJson('/api/v1/staff/settings')->assertOk();
        $this->withToken($token)->getJson('/api/v1/staff/roles')->assertOk();
        $this->withToken($token)->getJson('/api/v1/staff/permissions')->assertOk();
        $this->withToken($token)->getJson('/api/v1/staff/users')->assertOk();
    }

    public function test_staff_without_manage_settings_receives_403(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $token = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/staff/settings')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/staff/roles')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/staff/users')->assertForbidden();
    }
}
