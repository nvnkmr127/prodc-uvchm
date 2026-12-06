<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Admin\FacultyController;
use App\Http\Controllers\Admin\LeaveTypeController;
use App\Http\Controllers\Admin\SalaryComponentController;
use App\Http\Controllers\Admin\SalaryTemplateController;
use App\Http\Controllers\Admin\StaffActivityController;
use App\Http\Controllers\Admin\UserSalaryController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\LeaveType;
use App\Models\Payslip;
use App\Models\SalaryComponent;
use App\Models\SalaryTemplate;
use App\Models\User;
use App\Models\UserSalaryStructure;
use App\Services\SalaryCalculationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffHrPayrollController extends Controller
{
    public function facultyIndex(): JsonResponse
    {
        $faculty = User::role('staff')->orderBy('name')->paginate(25);

        return ApiResponse::ok($faculty->items(), [
            'current_page' => $faculty->currentPage(),
            'last_page' => $faculty->lastPage(),
            'total' => $faculty->total(),
        ]);
    }

    public function facultyStore(Request $request): mixed
    {
        return app(FacultyController::class)->store($request);
    }

    public function facultyUpdate(Request $request, User $faculty): mixed
    {
        return app(FacultyController::class)->update($request, $faculty);
    }

    public function facultyDestroy(User $faculty): mixed
    {
        return app(FacultyController::class)->destroy($faculty);
    }

    public function biometricMapping(Request $request): mixed
    {
        return app(FacultyController::class)->biometricMapping($request);
    }

    public function autoGenerateBiometricMapping(): mixed
    {
        return app(FacultyController::class)->autoGenerateBiometricMapping();
    }

    public function bulkUpdateBiometricMapping(Request $request): mixed
    {
        return app(FacultyController::class)->bulkUpdateBiometricMapping($request);
    }

    public function exportBiometricMapping(): mixed
    {
        return app(FacultyController::class)->exportBiometricMapping();
    }

    public function importBiometricMapping(Request $request): mixed
    {
        return app(FacultyController::class)->importBiometricMapping($request);
    }

    public function downloadBiometricSample(): mixed
    {
        return app(FacultyController::class)->downloadBiometricMappingSample();
    }

    public function userSalaryShow(User $user): JsonResponse
    {
        return ApiResponse::ok(UserSalaryStructure::where('user_id', $user->id)->get());
    }

    public function userSalaryStore(Request $request, User $user): mixed
    {
        return app(UserSalaryController::class)->store($request, $user);
    }

    public function userSalaryAssignTemplate(Request $request, User $user): mixed
    {
        return app(UserSalaryController::class)->assignTemplate($request, $user);
    }

    public function userSalaryDestroy(UserSalaryStructure $structure): mixed
    {
        return app(UserSalaryController::class)->destroy($structure);
    }

    public function leaveTypes(): JsonResponse
    {
        return ApiResponse::ok(LeaveType::orderBy('name')->get());
    }

    public function storeLeaveType(Request $request): mixed
    {
        return app(LeaveTypeController::class)->store($request);
    }

    public function showLeaveType(LeaveType $leaveType): JsonResponse
    {
        return ApiResponse::ok($leaveType);
    }

    public function updateLeaveType(Request $request, LeaveType $leaveType): mixed
    {
        return app(LeaveTypeController::class)->update($request, $leaveType);
    }

    public function destroyLeaveType(LeaveType $leaveType): mixed
    {
        return app(LeaveTypeController::class)->destroy($leaveType);
    }

    public function payslips(): JsonResponse
    {
        $p = Payslip::with('user:id,name')->latest('id')->paginate(25);

        return ApiResponse::ok($p->items(), [
            'current_page' => $p->currentPage(),
            'last_page' => $p->lastPage(),
            'total' => $p->total(),
        ]);
    }

    public function storePayslip(Request $request, SalaryCalculationService $salaryService): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'working_days' => ['nullable', 'integer', 'min:1', 'max:31'],
            'days_present' => ['nullable', 'numeric', 'min:0', 'max:31'],
            'leave_days' => ['nullable', 'numeric', 'min:0', 'max:31'],
        ]);

        $user = User::findOrFail((int) $validated['user_id']);
        $workingDays = (int) ($validated['working_days'] ?? 30);
        $daysPresent = (float) ($validated['days_present'] ?? $workingDays);
        $leaveDays = (float) ($validated['leave_days'] ?? 0);

        $calc = $salaryService->calculateSalary($user, $workingDays, $daysPresent, $leaveDays);

        $payslip = Payslip::updateOrCreate(
            ['user_id' => $user->id, 'month' => (int) $validated['month'], 'year' => (int) $validated['year']],
            [
                'gross_salary' => $calc['gross_salary'],
                'total_deductions' => $calc['total_deductions'],
                'net_salary' => $calc['net_salary'],
                'components_breakdown' => $calc['components'] ?? [],
                'working_days' => $workingDays,
                'days_present' => $daysPresent,
                'leave_days' => $leaveDays,
                'status' => 'generated',
            ],
        );

        return ApiResponse::ok($payslip, [], 201);
    }

    public function showPayslip(Payslip $payslip): JsonResponse
    {
        return ApiResponse::ok($payslip->load('user:id,name'));
    }

    public function salaryComponents(): JsonResponse
    {
        return ApiResponse::ok(SalaryComponent::orderBy('name')->get());
    }

    public function storeSalaryComponent(Request $request): mixed
    {
        return app(SalaryComponentController::class)->store($request);
    }

    public function showSalaryComponent(SalaryComponent $salaryComponent): JsonResponse
    {
        return ApiResponse::ok($salaryComponent);
    }

    public function updateSalaryComponent(Request $request, SalaryComponent $salaryComponent): mixed
    {
        return app(SalaryComponentController::class)->update($request, $salaryComponent);
    }

    public function destroySalaryComponent(SalaryComponent $salaryComponent): mixed
    {
        return app(SalaryComponentController::class)->destroy($salaryComponent);
    }

    public function salaryTemplates(): JsonResponse
    {
        return ApiResponse::ok(SalaryTemplate::orderBy('name')->get());
    }

    public function storeSalaryTemplate(Request $request): mixed
    {
        return app(SalaryTemplateController::class)->store($request);
    }

    public function showSalaryTemplate(SalaryTemplate $salaryTemplate): JsonResponse
    {
        return ApiResponse::ok($salaryTemplate);
    }

    public function updateSalaryTemplate(Request $request, SalaryTemplate $salaryTemplate): mixed
    {
        return app(SalaryTemplateController::class)->update($request, $salaryTemplate);
    }

    public function destroySalaryTemplate(SalaryTemplate $salaryTemplate): mixed
    {
        return app(SalaryTemplateController::class)->destroy($salaryTemplate);
    }

    public function staffActivityIndex(Request $request): mixed
    {
        return app(StaffActivityController::class)->index($request);
    }

    public function staffActivityExport(Request $request): mixed
    {
        return app(StaffActivityController::class)->export($request);
    }

    public function staffActivityShow(Request $request, int $user): mixed
    {
        return app(StaffActivityController::class)->show($user, $request);
    }
}
