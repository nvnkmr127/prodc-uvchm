<?php

namespace Tests\Feature\Api\V1;

use App\Models\AssetCategory;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffFinanceAssetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_with_permissions_can_read_assets_expenses_and_financial_report(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $inv = Permission::firstOrCreate(['name' => 'manage inventory', 'guard_name' => 'web']);
        $fin = Permission::firstOrCreate(['name' => 'manage financials', 'guard_name' => 'web']);
        $rep = Permission::firstOrCreate(['name' => 'manage reports', 'guard_name' => 'web']);

        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $staff->givePermissionTo([$inv, $fin, $rep]);
        $token = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        AssetCategory::create(['name' => 'Kitchen Equipment']);
        $expCat = ExpenseCategory::create(['name' => 'Utilities']);
        Expense::create([
            'expense_category_id' => $expCat->id,
            'title' => 'Electricity',
            'amount' => 4500,
            'expense_date' => now('Asia/Kolkata')->toDateString(),
        ]);

        $this->withToken($token)->getJson('/api/v1/staff/asset-categories')->assertOk()->assertJsonPath('data.0.name', 'Kitchen Equipment');
        $this->withToken($token)->getJson('/api/v1/staff/expenses')->assertOk()->assertJsonPath('data.0.title', 'Electricity');
        $this->withToken($token)->getJson('/api/v1/staff/reports/financial')->assertOk()->assertJsonPath('data.expenses_total', 4500);
    }

    public function test_staff_without_permissions_receives_403(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $token = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/staff/assets')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/staff/expenses')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/staff/reports/financial')->assertForbidden();
    }
}
