<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class StaffAppDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_app_download_page_requires_authentication(): void
    {
        $this->get('/staff-app')->assertRedirect('/login');
    }

    public function test_authenticated_staff_sees_version_download_link_and_steps(): void
    {
        Setting::updateOrCreate(['key' => 'mobile_staff_latest_version'], ['value' => '1.4.0', 'group' => 'mobile_apps']);
        Setting::updateOrCreate(['key' => 'staff_apk_url'], ['value' => 'https://cdn.example.com/uvchm-staff-1.4.0.apk', 'group' => 'mobile_apps']);
        Cache::flush();

        $staff = User::factory()->create(['status' => 'active']);

        $this->actingAs($staff)
            ->get('/staff-app')
            ->assertStatus(200)
            ->assertSee('1.4.0')
            ->assertSee('https://cdn.example.com/uvchm-staff-1.4.0.apk')
            ->assertSee('Install Steps');
    }
}
