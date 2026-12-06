<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardEndpointsAuthTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINTS = [
        '/api/dashboard/my-payment-data',
        '/api/dashboard/my-activities',
        '/api/dashboard/attendance-data',
    ];

    public function test_guests_cannot_access_dashboard_api_endpoints(): void
    {
        foreach (self::ENDPOINTS as $endpoint) {
            $this->getJson($endpoint)->assertStatus(401);
            $this->get($endpoint)->assertRedirect();
        }
    }

    public function test_unused_college_admin_metric_routes_are_removed(): void
    {
        $this->getJson('/api/college-admin/academic-metrics')->assertStatus(404);
        $this->getJson('/api/college-admin/enrollment-trends')->assertStatus(404);
    }

    public function test_authenticated_user_without_college_admin_role_is_forbidden(): void
    {
        $user = User::factory()->create();

        foreach (self::ENDPOINTS as $endpoint) {
            $this->actingAs($user)->getJson($endpoint)->assertStatus(403);
        }
    }

    public function test_college_admin_can_access_dashboard_api_endpoints(): void
    {
        Role::firstOrCreate(['name' => 'college-admin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('college-admin');

        foreach (self::ENDPOINTS as $endpoint) {
            $this->actingAs($user)->getJson($endpoint)->assertStatus(200);
        }
    }
}
