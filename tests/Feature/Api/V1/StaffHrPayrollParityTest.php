<?php

namespace Tests\Feature\Api\V1;

use App\Models\SalaryComponent;
use App\Models\User;
use App\Models\UserSalaryStructure;
use App\Services\SalaryCalculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffHrPayrollParityTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_payslip_matches_web_salary_calculation_service_totals(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $manageHr = Permission::firstOrCreate(['name' => 'manage hr', 'guard_name' => 'web']);

        $hr = User::factory()->create(['status' => 'active']);
        $hr->assignRole('staff');
        $hr->givePermissionTo($manageHr);
        $token = $hr->createToken('StaffApp', ['staff'])->plainTextToken;

        $employee = User::factory()->create([
            'status' => 'active',
            'biometric_employee_code' => 'EMP001',
        ]);

        $basic = SalaryComponent::create(['name' => 'Basic Pay', 'type' => 'earning', 'is_taxable' => false]);
        $pf = SalaryComponent::create(['name' => 'PF', 'type' => 'deduction', 'is_taxable' => false]);

        UserSalaryStructure::create(['user_id' => $employee->id, 'salary_component_id' => $basic->id, 'amount' => 30000]);
        UserSalaryStructure::create(['user_id' => $employee->id, 'salary_component_id' => $pf->id, 'amount' => 1800]);

        $webCalc = app(SalaryCalculationService::class)->calculateSalary($employee, 30, 27, 0);

        $this->withToken($token)
            ->postJson('/api/v1/staff/payslips', [
                'user_id' => $employee->id,
                'month' => 12,
                'year' => 2026,
                'working_days' => 30,
                'days_present' => 27,
                'leave_days' => 0,
            ])
            ->assertCreated()
            ->assertJsonPath('data.gross_salary', $webCalc['gross_salary'])
            ->assertJsonPath('data.total_deductions', $webCalc['total_deductions'])
            ->assertJsonPath('data.net_salary', $webCalc['net_salary']);
    }

    public function test_staff_without_manage_hr_receives_403(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $token = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/staff/payslips')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/staff/salary-components')->assertForbidden();
    }
}
