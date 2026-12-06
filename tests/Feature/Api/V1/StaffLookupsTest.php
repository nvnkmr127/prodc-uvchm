<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class StaffLookupsTest extends TestCase
{
    use RefreshDatabase;

    public function test_lookups_are_filtered_by_permission_and_cached(): void
    {
        Cache::flush();

        Permission::firstOrCreate(['name' => 'manage financials', 'guard_name' => 'web']);

        $faculty = User::factory()->create(['status' => 'active']);
        $facultyToken = $faculty->createToken('staff', ['staff'])->plainTextToken;

        $this->withToken($facultyToken)
            ->getJson('/api/v1/staff/lookups?types=courses,fee_categories,users,unknown_type')
            ->assertStatus(200)
            ->assertJsonStructure(['success', 'data' => ['courses']])
            ->assertJsonMissingPath('data.fee_categories')
            ->assertJsonMissingPath('data.users')
            ->assertJsonMissingPath('data.unknown_type');

        $this->assertTrue(Cache::has('staff_lookup:courses'));

        $accountant = User::factory()->create(['status' => 'active']);
        $accountant->givePermissionTo('manage financials');
        $accountantToken = $accountant->createToken('staff', ['staff'])->plainTextToken;

        $this->withToken($accountantToken)
            ->getJson('/api/v1/staff/lookups?types=courses,fee_categories')
            ->assertStatus(200)
            ->assertJsonStructure(['success', 'data' => ['courses', 'fee_categories']]);
    }
}
