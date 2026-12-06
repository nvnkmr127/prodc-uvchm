<?php

namespace Tests\Feature;

use Database\Seeders\MobilePlatformRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MobilePlatformRolesSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_adds_roles_and_permissions_idempotently_without_removing_existing(): void
    {
        $existingPermission = Permission::firstOrCreate(['name' => 'manage settings', 'guard_name' => 'web']);
        $superAdmin = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        $superAdmin->givePermissionTo($existingPermission);

        $this->seed(MobilePlatformRolesSeeder::class);
        $this->seed(MobilePlatformRolesSeeder::class);

        foreach (MobilePlatformRolesSeeder::ROLES as $roleName) {
            $this->assertDatabaseHas('roles', ['name' => $roleName, 'guard_name' => 'web']);
        }

        foreach (MobilePlatformRolesSeeder::PERMISSIONS as $permissionName) {
            $this->assertDatabaseHas('permissions', ['name' => $permissionName, 'guard_name' => 'web']);
        }

        $superAdmin->refresh();
        $this->assertTrue($superAdmin->hasPermissionTo('manage settings'));
        $this->assertTrue($superAdmin->hasPermissionTo('view call logs'));
        $this->assertTrue($superAdmin->hasPermissionTo('listen call recordings'));
        $this->assertTrue($superAdmin->hasPermissionTo('send announcements'));
    }
}
