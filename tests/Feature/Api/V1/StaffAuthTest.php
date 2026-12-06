<?php

namespace Tests\Feature\Api\V1;

use App\Models\Student;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        OtpService::clearTestingCodes();
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200)]);
    }

    public function test_non_sensitive_staff_login_and_me_with_mentees(): void
    {
        Role::firstOrCreate(['name' => 'faculty', 'guard_name' => 'web']);
        $faculty = User::factory()->create([
            'email' => 'faculty@uvchm.test',
            'password' => Hash::make('secret123'),
            'status' => 'active',
        ]);
        $faculty->assignRole('faculty');

        $mentee = Student::factory()->create([
            'mentor_id' => $faculty->id,
            'status' => 'active',
        ]);

        $login = $this->postJson('/api/v1/staff/auth/login', [
            'email' => 'faculty@uvchm.test',
            'password' => 'secret123',
            'device_id' => 'staff-phone-1',
            'device_name' => 'Samsung A54',
            'platform' => 'android',
            'app_version' => '1.0.0',
        ])->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => ['otp_required' => false],
            ]);

        $token = $login->json('data.token');

        $this->withToken($token)
            ->getJson('/api/v1/staff/me')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $faculty->id,
                    'roles' => ['faculty'],
                ],
            ])
            ->assertJsonFragment(['id' => $mentee->id]);
    }

    public function test_sensitive_staff_requires_otp_before_issuing_token(): void
    {
        Permission::firstOrCreate(['name' => 'manage financials', 'guard_name' => 'web']);
        $finance = User::factory()->create([
            'email' => 'finance@uvchm.test',
            'password' => Hash::make('secret123'),
            'phone' => '9876543210',
            'status' => 'active',
        ]);
        $finance->givePermissionTo('manage financials');

        $this->postJson('/api/v1/staff/auth/login', [
            'email' => 'finance@uvchm.test',
            'password' => 'secret123',
            'device_id' => 'fin-phone-1',
            'device_name' => 'Pixel 7',
        ])->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => ['otp_required' => true],
            ]);

        $code = (string) OtpService::lastCodeFor("staff:{$finance->id}", 'staff_login');

        $verify = $this->postJson('/api/v1/staff/auth/verify-otp', [
            'email' => 'finance@uvchm.test',
            'otp' => $code,
            'device_id' => 'fin-phone-1',
            'device_name' => 'Pixel 7',
        ])->assertStatus(200)
            ->assertJsonStructure(['data' => ['token', 'expires_at', 'user']]);

        $token = $verify->json('data.token');
        $this->withToken($token)->getJson('/api/v1/staff/me')->assertStatus(200);
    }

    public function test_my_devices_admin_sign_out_and_logout(): void
    {
        Permission::firstOrCreate(['name' => 'manage users', 'guard_name' => 'web']);
        $admin = User::factory()->create([
            'email' => 'admin@uvchm.test',
            'password' => Hash::make('secret123'),
            'phone' => '9876543211',
            'status' => 'active',
        ]);
        $admin->givePermissionTo('manage users');

        $staff = User::factory()->create([
            'email' => 'staff@uvchm.test',
            'password' => Hash::make('secret123'),
            'status' => 'active',
        ]);

        // Staff logs in
        $staffToken = $this->postJson('/api/v1/staff/auth/login', [
            'email' => 'staff@uvchm.test',
            'password' => 'secret123',
            'device_id' => 'lost-phone',
            'device_name' => 'Lost Phone',
        ])->json('data.token');

        $devices = $this->withToken($staffToken)
            ->getJson('/api/v1/staff/devices')
            ->assertStatus(200)
            ->json('data');

        $this->assertCount(1, $devices);
        $deviceId = $devices[0]['id'];

        // Non-admin staff cannot sign out another user's device
        $this->withToken($staffToken)
            ->getJson("/api/v1/staff/users/{$admin->id}/devices")
            ->assertStatus(403);

        // Admin logs in with OTP
        $this->postJson('/api/v1/staff/auth/login', [
            'email' => 'admin@uvchm.test',
            'password' => 'secret123',
            'device_id' => 'admin-phone',
            'device_name' => 'Admin Phone',
        ])->assertStatus(200);

        $adminCode = (string) OtpService::lastCodeFor("staff:{$admin->id}", 'staff_login');
        $adminToken = $this->postJson('/api/v1/staff/auth/verify-otp', [
            'email' => 'admin@uvchm.test',
            'otp' => $adminCode,
            'device_id' => 'admin-phone',
            'device_name' => 'Admin Phone',
        ])->json('data.token');

        // Admin views and signs out staff's lost phone
        $this->withToken($adminToken)
            ->getJson("/api/v1/staff/users/{$staff->id}/devices")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->withToken($adminToken)
            ->deleteJson("/api/v1/staff/users/{$staff->id}/devices/{$deviceId}")
            ->assertStatus(200);

        $this->app['auth']->forgetGuards();
        $this->withToken($staffToken)->getJson('/api/v1/staff/me')->assertStatus(401);

        // Admin logs out
        $this->withToken($adminToken)->postJson('/api/v1/staff/auth/logout')->assertStatus(200);
        $this->app['auth']->forgetGuards();
        $this->withToken($adminToken)->getJson('/api/v1/staff/me')->assertStatus(401);
    }
}
