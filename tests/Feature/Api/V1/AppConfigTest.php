<?php

namespace Tests\Feature\Api\V1;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AppConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_config_returns_defaults_when_settings_unset(): void
    {
        $this->getJson('/api/v1/app-config')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'student' => [
                        'min_version' => '1.0.0',
                        'latest_version' => '1.0.0',
                    ],
                    'staff' => [
                        'min_version' => '1.0.0',
                        'latest_version' => '1.0.0',
                        'apk_url' => '',
                    ],
                    'maintenance_mode' => false,
                    'attendance_threshold' => 75,
                ],
                'error' => null,
            ]);
    }

    public function test_app_config_reads_updated_settings(): void
    {
        Setting::updateOrCreate(['key' => 'mobile_student_min_version'], ['value' => '1.2.0', 'group' => 'mobile_apps']);
        Setting::updateOrCreate(['key' => 'mobile_student_latest_version'], ['value' => '1.3.0', 'group' => 'mobile_apps']);
        Setting::updateOrCreate(['key' => 'mobile_staff_min_version'], ['value' => '2.0.0', 'group' => 'mobile_apps']);
        Setting::updateOrCreate(['key' => 'mobile_staff_latest_version'], ['value' => '2.1.0', 'group' => 'mobile_apps']);
        Setting::updateOrCreate(['key' => 'mobile_maintenance_mode'], ['value' => '1', 'group' => 'mobile_apps']);
        Setting::updateOrCreate(['key' => 'attendance_threshold'], ['value' => '80', 'group' => 'mobile_apps']);
        Setting::updateOrCreate(['key' => 'staff_apk_url'], ['value' => 'https://cdn.example.com/staff.apk', 'group' => 'mobile_apps']);

        Cache::flush();

        $this->getJson('/api/v1/app-config')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'student' => [
                        'min_version' => '1.2.0',
                        'latest_version' => '1.3.0',
                    ],
                    'staff' => [
                        'min_version' => '2.0.0',
                        'latest_version' => '2.1.0',
                        'apk_url' => 'https://cdn.example.com/staff.apk',
                    ],
                    'maintenance_mode' => true,
                    'attendance_threshold' => 80,
                ],
                'error' => null,
            ]);
    }
}
