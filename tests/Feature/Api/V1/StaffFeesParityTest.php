<?php

namespace Tests\Feature\Api\V1;

use App\Models\FeeCategory;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\ComponentPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffFeesParityTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_monthly_totals_and_student_dashboard_match_web_service_totals(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $manageFinancials = Permission::firstOrCreate(['name' => 'manage financials', 'guard_name' => 'web']);

        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $staff->givePermissionTo($manageFinancials);
        $token = $staff->createToken('StaffApp', ['staff', 'device:mobile'])->plainTextToken;

        $tuition = FeeCategory::create(['name' => 'Tuition Fee', 'code' => 'TUI']);
        $hostel = FeeCategory::create(['name' => 'Hostel Fee', 'code' => 'HOS']);

        $s1 = Student::factory()->create(['status' => 'active']);
        $s2 = Student::factory()->create(['status' => 'active']);

        StudentFee::create([
            'student_id' => $s1->id,
            'fee_category_id' => $tuition->id,
            'total_amount' => 50000,
            'paid_amount' => 30000,
            'concession_amount' => 5000,
            'status' => 'partial',
        ]);
        StudentFee::create([
            'student_id' => $s2->id,
            'fee_category_id' => $hostel->id,
            'total_amount' => 25000,
            'paid_amount' => 25000,
            'concession_amount' => 0,
            'status' => 'paid',
        ]);

        // Full month of seeded payments in 2026-11
        foreach ([5, 12, 19, 28] as $idx => $day) {
            Payment::create([
                'student_id' => $idx % 2 === 0 ? $s1->id : $s2->id,
                'fee_category_id' => $idx % 2 === 0 ? $tuition->id : $hostel->id,
                'amount' => 5000 + ($idx * 1000),
                'payment_date' => sprintf('2026-11-%02d', $day),
                'payment_mode' => 'UPI',
                'receipt_number' => 'REC-2026-'.($idx + 1),
            ]);
        }

        // Web baseline totals
        $expectedCollected = round((float) Payment::whereBetween('payment_date', ['2026-11-01', '2026-11-30'])->sum('amount'), 2);
        $expectedFeeTotal = round((float) StudentFee::sum('total_amount'), 2);
        $expectedPaidTotal = round((float) StudentFee::sum('paid_amount'), 2);
        $expectedConcession = round((float) StudentFee::sum('concession_amount'), 2);
        $expectedOutstanding = round($expectedFeeTotal - $expectedPaidTotal - $expectedConcession, 2);

        $this->withToken($token)
            ->getJson('/api/v1/staff/fees/monthly-totals?month=2026-11')
            ->assertOk()
            ->assertJsonPath('data.payments_count', 4)
            ->assertJsonPath('data.collected_total', $expectedCollected)
            ->assertJsonPath('data.fee_total', $expectedFeeTotal)
            ->assertJsonPath('data.fee_paid_total', $expectedPaidTotal)
            ->assertJsonPath('data.concession_total', $expectedConcession)
            ->assertJsonPath('data.outstanding_total', $expectedOutstanding);

        // Student financial summary parity with ComponentPaymentService
        $webDashboard = app(ComponentPaymentService::class)->getStudentFinancialSummary($s1);
        $apiDashboard = $this->withToken($token)
            ->getJson("/api/v1/staff/payments/component-dashboard/{$s1->id}")
            ->assertOk()
            ->json('data');

        $this->assertSame($webDashboard, $apiDashboard);
    }

    public function test_staff_without_manage_financials_receives_403(): void
    {
        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('staff');
        $token = $staff->createToken('StaffApp', ['staff'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/staff/component-payments')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/staff/fee-structures')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/staff/student-fees')->assertForbidden();
    }
}
