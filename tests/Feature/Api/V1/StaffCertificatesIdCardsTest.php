<?php

namespace Tests\Feature\Api\V1;

use App\Models\CertificateTemplate;
use App\Models\IdCardTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffCertificatesIdCardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_with_manage_documents_can_list_certificate_and_id_card_templates(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $manageDocs = Permission::firstOrCreate(['name' => 'manage documents', 'guard_name' => 'web']);

        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $staff->givePermissionTo($manageDocs);
        $token = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        CertificateTemplate::create(['name' => 'Bonafide', 'body' => '<p>Bonafide</p>']);
        IdCardTemplate::create(['name' => 'Student ID 2026', 'layout' => 'vertical']);

        $this->withToken($token)->getJson('/api/v1/staff/certificate-templates')->assertOk()->assertJsonPath('data.0.name', 'Bonafide');
        $this->withToken($token)->getJson('/api/v1/staff/id-card-templates')->assertOk()->assertJsonPath('data.0.name', 'Student ID 2026');
        $this->withToken($token)->getJson('/api/v1/staff/certificate-generator')->assertOk();
    }

    public function test_staff_without_manage_documents_receives_403(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $token = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/staff/certificate-templates')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/staff/id-card-templates')->assertForbidden();
    }
}
