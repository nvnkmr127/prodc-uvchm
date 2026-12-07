<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ApiTokenControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $authorizedAdmin;

    private User $unauthorizedUser;

    protected function setUp(): void
    {
        parent::setUp();

        $permission = Permission::firstOrCreate(['name' => 'manage api tokens']);
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $adminRole->givePermissionTo($permission);

        $staffRole = Role::firstOrCreate(['name' => 'staff']);

        $this->authorizedAdmin = User::factory()->create();
        $this->authorizedAdmin->assignRole($adminRole);

        $this->unauthorizedUser = User::factory()->create();
        $this->unauthorizedUser->assignRole($staffRole);
    }

    public function test_unauthorized_user_cannot_access_api_token_routes(): void
    {
        $token = $this->authorizedAdmin->createToken('Test Key', ['staff']);

        $this->actingAs($this->unauthorizedUser)->get(route('admin.api-tokens.index'))->assertForbidden();
        $this->actingAs($this->unauthorizedUser)->get(route('admin.api-tokens.usage'))->assertForbidden();
        $this->actingAs($this->unauthorizedUser)->get(route('admin.api-tokens.export'))->assertForbidden();
        $this->actingAs($this->unauthorizedUser)->post(route('admin.api-tokens.regenerate', $token->accessToken->id))->assertForbidden();
        $this->actingAs($this->unauthorizedUser)->delete(route('admin.api-tokens.cleanup-expired'))->assertForbidden();
    }

    public function test_authorized_admin_can_create_view_export_regenerate_and_revoke_tokens(): void
    {
        $this->actingAs($this->authorizedAdmin)
            ->get(route('admin.api-tokens.index'))
            ->assertOk()
            ->assertSee('API Keys Management');

        $this->actingAs($this->authorizedAdmin)
            ->post(route('admin.api-tokens.store'), [
                'user_id' => $this->authorizedAdmin->id,
                'token_name' => 'Staff Mobile Key',
                'abilities' => ['staff'],
                'expires_at' => now()->addDays(7)->toDateString(),
            ])
            ->assertRedirect(route('admin.api-tokens.index'))
            ->assertSessionHas('token');

        $token = $this->authorizedAdmin->tokens()->where('name', 'Staff Mobile Key')->firstOrFail();
        $this->assertSame(['staff'], $token->abilities);

        $this->actingAs($this->authorizedAdmin)
            ->get(route('admin.api-tokens.usage'))
            ->assertOk()
            ->assertSee('Staff Mobile Key');

        $this->actingAs($this->authorizedAdmin)
            ->get(route('admin.api-tokens.export'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->actingAs($this->authorizedAdmin)
            ->post(route('admin.api-tokens.regenerate', $token->id))
            ->assertRedirect(route('admin.api-tokens.index'))
            ->assertSessionHas('token');

        $newToken = $this->authorizedAdmin->tokens()->where('name', 'Staff Mobile Key')->firstOrFail();
        $this->assertNotSame($token->id, $newToken->id);

        $this->actingAs($this->authorizedAdmin)
            ->delete(route('admin.api-tokens.destroy', $newToken->id))
            ->assertRedirect(route('admin.api-tokens.index'));

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $newToken->id]);
    }
}
