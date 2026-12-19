# Module 07 — HR, Payroll & Leave (Micro-Level Functional Specification)

> Grounded directly in the live Laravel 11 codebase under `/Users/naveenadicharla/Documents/test/prodc-uvchm`. Every route, controller method, service method, model field, permission, and database column below is verified from source.

---

## 1. Module Overview

Module 07 manages the staff compensation lifecycle and leave management for both staff/faculty and students (API-side scaffolding):

- **Salary Components & Templates**: Defining reusable earnings/deductions (fixed or percentage of a base component) and grouping them into salary templates.
- **User Salary Structures**: Assigning a base salary template to a staff member and adding per-user component overrides.
- **Payslip Generation**: Monthly payslip calculation integrating biometric faculty attendance (`faculty_attendances`), holidays (`holidays`), and approved leave (`leave_applications`), producing itemized snapshots (`payslip_items`).
- **Leave Types & Balances**: Configuring annual leave quotas (`leave_types`) and tracking per-user, per-year remaining days (`leave_balances`).
- **Leave Applications & Approvals**: Self-service leave submission for faculty/staff (web & staff API), student leave API scaffolding, centralized approval queue, and status updates with balance deduction and notifications.

### Primary Code Locations

| Layer | Files |
|---|---|
| Web Routes | `routes/web.php` (lines 506–525, 1357–1358) |
| Staff API Routes | `routes/api_v1_staff.php` (lines 83, 100, 108, 657–695, 737) |
| Student API Routes | `routes/api_v1.php` (line 15 imports `StudentLeaveController`, **no routes registered**) |
| Admin Web Controllers | `app/Http/Controllers/Admin/{SalaryComponentController,SalaryTemplateController,UserSalaryController,PayslipController,LeaveTypeController,LeaveApplicationController}.php` |
| Root Web Controller | `app/Http/Controllers/LeaveApplicationController.php` (**bound in `routes/web.php:108`**) |
| API Controllers | `app/Http/Controllers/Api/V1/Hr/StaffHrPayrollController.php`, `app/Http/Controllers/Api/V1/{StaffLeaveController,StaffApprovalsController,StudentLeaveController}.php` |
| Services | `app/Services/SalaryCalculationService.php`, `app/Services/LeaveApplicationService.php` |
| Models | `SalaryComponent`, `SalaryTemplate`, `SalaryTemplateComponent`, `UserSalaryStructure`, `Payslip`, `PayslipItem`, `LeaveType`, `LeaveBalance`, `LeaveApplication`, `User` (relations), `Attendance\FacultyAttendance` |
| Migrations | `2025_06_24_094930`–`2025_06_24_100928`, `2026_06_01_180000`–`2026_06_01_182000`, `2026_06_09_173739`–`2026_06_09_173945`, `2026_12_06_100000` |

---

## 2. Features & Sub-Features

### 2.1 Payroll Configuration
- **Salary Components CRUD**: Create, list, edit, delete earnings/deductions with `calculation_type` (`fixed` or `percentage`) and optional `base_component_id`.
- **Salary Templates CRUD**: Create, list, edit, delete named templates with a dynamic list of `(salary_component_id, value)` pairs.
- **Staff Salary Assignment**: View a user's salary structure, assign/unassign a `salary_template_id`, add per-component overrides (`user_salary_structures`), delete overrides.

### 2.2 Payslip Processing
- **Bulk Monthly Generation (Web)**: Generates/updates payslips for all users with the `staff` role who have a template or override, automatically computing biometric attendance stats, holidays, weekends, and approved weekday leaves.
- **Single-User Generation (Staff API)**: Generates/updates a payslip for a specified `user_id`, `month` (integer 1–12), `year`, and optional manual attendance overrides (`working_days`, `days_present`, `leave_days`).
- **Payslip Listing & Detail View**: View generated payslips with itemized Earnings and Deductions breakdown (web reads `payslip_items`).

### 2.3 Leave Management
- **Leave Types CRUD**: Manage leave categories and `days_per_year` quota.
- **Initial Leave Balance Provisioning**: Auto-creates current-year `leave_balances` rows when a new faculty user is created via `Admin\FacultyController::store()` (`createInitialLeaveBalances()`).
- **Staff Self-Service Leave**: View current-year balances, available leave types, and own applications; submit new leave requests.
- **Admin Leave Queue & Status Updates**: View all leave applications; Approve or Reject requests with balance check, balance deduction, and notification dispatch.
- **Unified Staff Approvals Queue (API)**: `GET /api/v1/staff/approvals` aggregates pending leave applications (gated on `manage hr`), student profile requests, and student documents (gated on `manage students`).
- **Student Leave (Unwired API Controller)**: `StudentLeaveController` defines `index` and `store` against `leave_applications.student_id` with `is_half_day` support, but no route is registered.

---

## 3. Functional Logic (Exact Routes, Controllers & Services)

### 3.1 Web Routes (`routes/web.php`)

| Method | URI | Name | Middleware | Action |
|---|---|---|---|---|
| Resource | `/admin/leave-types` | `admin.leave-types.*` | `permission:manage hr` | `Admin\LeaveTypeController` (full 7 REST actions) |
| GET | `/admin/leave-applications` | `admin.leave-applications.index` | `permission:manage hr` | `App\Http\Controllers\LeaveApplicationController@adminIndex` |
| POST | `/admin/leave-applications/{application}/update-status` | `admin.leave-applications.updateStatus` | `permission:manage hr` | `App\Http\Controllers\LeaveApplicationController@updateStatus` (`[0-9]+`) |
| Resource | `/admin/salary-components` | `admin.salary-components.*` | `permission:manage hr` | `Admin\SalaryComponentController` |
| Resource | `/admin/salary-templates` | `admin.salary-templates.*` | `permission:manage hr` | `Admin\SalaryTemplateController` |
| GET | `/admin/faculty/{user}/salary` | `admin.faculty.salary.show` | `permission:manage hr` | `Admin\UserSalaryController@show` (`[0-9]+`) |
| POST | `/admin/faculty/{user}/salary/assign-template` | `admin.faculty.salary.assign-template` | `permission:manage hr` | `Admin\UserSalaryController@assignTemplate` (`[0-9]+`) |
| POST | `/admin/faculty/{user}/salary` | `admin.faculty.salary.store` | `permission:manage hr` | `Admin\UserSalaryController@store` (`[0-9]+`) |
| DELETE | `/admin/faculty/salary-override/{structure}` | `admin.faculty.salary.destroy-override` | `permission:manage hr` | `Admin\UserSalaryController@destroy` (`[0-9]+`) |
| Resource | `/admin/payslips` | `admin.payslips.{index,create,store,show}` | `permission:manage hr` | `Admin\PayslipController` (`only: index, create, store, show`) |
| GET | `/faculty/my-leave` | `faculty.my-leave.index` | `auth`, `role:faculty\|staff` | `App\Http\Controllers\LeaveApplicationController@facultyIndex` |
| POST | `/faculty/my-leave` | `faculty.my-leave.store` | `auth`, `role:faculty\|staff` | `App\Http\Controllers\LeaveApplicationController@store` |

> **Critical wiring note:** `routes/web.php:108` imports `App\Http\Controllers\LeaveApplicationController`, NOT `App\Http\Controllers\Admin\LeaveApplicationController`. Therefore the newer admin controller (with `NotificationService` alerts and urgency detection) is unreachable via web routes.

### 3.2 Staff API Routes (`routes/api_v1_staff.php`, prefixed `/api/v1/staff`)

All routes run under `auth:sanctum` + `abilities:staff` (inherited from route file group) plus the middleware listed below:

| Method | URI | Middleware | Action | Response Format |
|---|---|---|---|---|
| GET | `/faculty/my-leave` | `role:faculty\|staff` | `StaffLeaveController@facultyIndex` → `LeaveApplicationService::facultySummary()` | `ApiResponse::ok` |
| POST | `/faculty/my-leave` | `role:faculty\|staff` | `StaffLeaveController@store` → `LeaveApplicationService::submit()` | `ApiResponse::ok` (201) / `fail` (422) |
| GET | `/approvals` | (auth only; internal `can('manage hr')` check) | `StaffApprovalsController@index` | `ApiResponse::ok` |
| GET | `/leave-applications` | `permission:manage hr` | `StaffLeaveController@adminIndex` | `ApiResponse::ok` (latest 100) |
| POST | `/leave-applications/{application}/update-status` | `permission:manage hr` | `StaffLeaveController@updateStatus` → `LeaveApplicationService::updateStatus()` | `ApiResponse::ok` / `fail` (422) |
| GET | `/faculty/{user}/salary` | `permission:manage hr` | `StaffHrPayrollController@userSalaryShow` | `ApiResponse::ok` |
| POST | `/faculty/{user}/salary` | `permission:manage hr` | `StaffHrPayrollController@userSalaryStore` → delegates to `UserSalaryController@store` | **Redirect (web)** |
| POST | `/faculty/{user}/salary/assign-template` | `permission:manage hr` | `StaffHrPayrollController@userSalaryAssignTemplate` → delegates to `UserSalaryController@assignTemplate` | **Redirect (web)** |
| DELETE | `/faculty/salary-override/{structure}` | `permission:manage hr` | `StaffHrPayrollController@userSalaryDestroy` → delegates to `UserSalaryController@destroy` | **Redirect (web)** |
| GET | `/leave-types` | `permission:manage hr` | `StaffHrPayrollController@leaveTypes` | `ApiResponse::ok` |
| GET | `/leave-types/{leave_type}` | `permission:manage hr` | `StaffHrPayrollController@showLeaveType` | `ApiResponse::ok` |
| POST/PUT/PATCH/DELETE | `/leave-types[/{leave_type}]` | `permission:manage hr` | `StaffHrPayrollController@{store,update,destroy}LeaveType` → delegates to `LeaveTypeController` | **Redirect (web)** |
| GET | `/payslips` | `permission:manage hr` | `StaffHrPayrollController@payslips` | `ApiResponse::ok` (paginated 25) |
| POST | `/payslips` | `permission:manage hr` | `StaffHrPayrollController@storePayslip` → `SalaryCalculationService::calculateSalary()` | `ApiResponse::ok` (201) |
| GET | `/payslips/{payslip}` | `permission:manage hr` | `StaffHrPayrollController@showPayslip` | `ApiResponse::ok` |
| GET | `/salary-components[/{salary_component}]` | `permission:manage hr` | `StaffHrPayrollController@{salaryComponents,showSalaryComponent}` | `ApiResponse::ok` |
| POST/PUT/PATCH/DELETE | `/salary-components[/{salary_component}]` | `permission:manage hr` | `StaffHrPayrollController@{store,update,destroy}SalaryComponent` → delegates to `SalaryComponentController` | **Redirect (web)** |
| GET | `/salary-templates[/{salary_template}]` | `permission:manage hr` | `StaffHrPayrollController@{salaryTemplates,showSalaryTemplate}` | `ApiResponse::ok` |
| POST/PUT/PATCH/DELETE | `/salary-templates[/{salary_template}]` | `permission:manage hr` | `StaffHrPayrollController@{store,update,destroy}SalaryTemplate` → delegates to `SalaryTemplateController` | **Redirect (web)** |

### 3.3 Services

- **`SalaryCalculationService::calculateSalary(User $user, $workingDays, $daysPresent, $leaveDays): array`**
  - Pure calculation service (no DB writes).
  - Resolves `$user->salaryTemplate` components and merges `$user->salaryStructure` overrides.
  - Returns `['gross_salary', 'total_deductions', 'net_salary', 'payment_multiplier', 'components']`.
- **`LeaveApplicationService`**:
  - `facultySummary(User $user)`: returns current year `balances`, all `leave_types` (`id`, `name`), and user's `applications` (latest by `id`).
  - `submit(User $user, array $data)`: checks balance if a `LeaveBalance` row exists for the `start_date` year; creates `LeaveApplication`; notifies all `User::permission('manage hr')` via `NotificationService::notify()` with type `leave_request`, category `approvals`.
  - `updateStatus(User $approver, LeaveApplication $application, string $status)`: on `'Approved'`, requires a `LeaveBalance` row with `remaining_days >= $days`, decrements `remaining_days`, updates `status` & `approved_by`, and notifies the applicant via `NotificationService::notify()` with type `leave_status`, category `approvals`.

---

## 4. Business Logic

### 4.1 Earnings & Deductions Formula (`SalaryCalculationService::calculateSalary`)
1. **Component Resolution Precedence**:
   - Load all components from `$user->salaryTemplate->components` (`salary_component_id => value`).
   - Overlay `$user->salaryStructure` overrides (`salary_component_id => amount`). If both define the same component, the **user override wins**.
2. **Pass 1 — Fixed Components**:
   - For each component where `calculation_type === 'fixed'`: `evaluatedValues[id] = value`.
3. **Pass 2 — Percentage Components**:
   - For each component where `calculation_type === 'percentage'`:
     ```
     baseValue = evaluatedValues[component.base_component_id] ?? 0
     evaluatedValues[id] = (value / 100) * baseValue
     ```
   - Evaluated in a single pass; **percentage-of-percentage chains evaluate to `0`** if the base is not fixed.
4. **Proration**:
   - Every evaluated component (both `Earning` and `Deduction`) is multiplied by `payment_multiplier`:
     ```
     finalAmount = round(evaluatedValues[id] * payment_multiplier, 2)
     ```
5. **Totals**:
   - `gross_salary = sum(finalAmount where type === 'Earning')`
   - `total_deductions = sum(finalAmount where type === 'Deduction')`
   - `net_salary = gross_salary - total_deductions`

### 4.2 LOP / Biometric Attendance Integration (`Admin\PayslipController::calculateBiometricSalaryStats`)
1. **Month Parsing**: `Carbon::parse("1 {$month} {$year}")->month` (falls back to `Carbon::now()->month` on parse error).
2. **Working Days**:
   ```
   working_days = days_in_month - weekends (Sat + Sun) - weekday_holidays
   ```
   - Holidays queried from `App\Models\Holiday` within `[startOfMonth, endOfMonth]`, excluding weekend dates.
   - If `working_days <= 0`, falls back to `22`.
3. **Days Present**:
   - If `empty($user->biometric_employee_code)`: `days_present = 0.00`, and **`payment_multiplier` is forced to `1.0000`** (non-biometric staff are never prorated).
   - Otherwise sums `FacultyAttendance::present_value` across `[startOfMonth, endOfMonth]`:
     - `absent`, `excused`, `holiday` → `0.0`
     - `half_day` → `0.5`
     - Missing `check_out_time` (single punch): `1.0` if date is today, else `0.5`
     - Normal check-in + check-out → `1.0`
4. **Paid Approved Leave Days**:
   - Queries `LeaveApplication` where `user_id = $user->id` and `status = 'approved'` overlapping the target month.
   - Iterates each day in the overlap; skips weekends and dates present in `Holiday`.
   - Assigns weight `0.5` if `is_half_day` is truthy, else `1.0`. Uses `max()` to deduplicate overlapping leave applications on the same date.
5. **Payment Multiplier**:
   - Non-biometric (`empty($user->biometric_employee_code)`): `1.0000`.
   - Biometric: `min(1.0000, (days_present + leave_days) / working_days)` (rounded to 4 decimals in controller helper; unrounded in `SalaryCalculationService`).

### 4.3 Payslip Generation & Status Lifecycle
- **Web bulk run (`Admin\PayslipController::store`)**:
  - Selects `User::role('staff')`. Skips users with neither `salaryTemplate` nor `salaryStructure` overrides.
  - Wraps the entire batch in `DB::transaction`.
  - Uses `Payslip::updateOrCreate(['user_id', 'month', 'year'], [...])` (idempotent re-generation).
  - Deletes existing `payslip_items` and inserts fresh snapshot rows (`salary_component_id`, `name`, `type`, `amount`).
  - Default DB status is `'Generated'` (enum: `['Generated', 'Paid']`).
- **API single-user run (`StaffHrPayrollController::storePayslip`)**:
  - Calls `SalaryCalculationService::calculateSalary()` with provided/default `working_days` (default `30`), `days_present` (default `working_days`), `leave_days` (default `0`).
  - Calls `Payslip::updateOrCreate(['user_id', 'month' => (int), 'year' => (int)], [...])` including `'components_breakdown'` (column does not exist!) and `'status' => 'generated'` (lowercase). Does **not** write `payslip_items`.
- **Status transition**: There is **no** controller action, route, or API endpoint to mark a payslip as `'Paid'`.

### 4.4 Leave Accrual & Balance Deduction
- **Accrual / Provisioning**: Only happens once at faculty creation in `Admin\FacultyController::createInitialLeaveBalances(User $user)`, which inserts one `LeaveBalance` row per `LeaveType` for `Carbon::now()->year` with `remaining_days = $type->days_per_year`.
- **Submission check**: Both `LeaveApplicationService::submit()` and `Admin\LeaveApplicationController::store()` compute `totalDays = startDate->diffInDays(endDate) + 1`. If a `LeaveBalance` row exists for `(user_id, leave_type_id, startDate->year)` and `remaining_days < totalDays`, submission is rejected. If **no** balance row exists, submission is **allowed** to proceed.
- **Approval deduction**:
  - `LeaveApplicationService::updateStatus()`: on `'Approved'`, requires a `LeaveBalance` row with `remaining_days >= $days` (fails if missing OR insufficient), then subtracts integer `$days` and saves.
  - `Admin\LeaveApplicationController::updateStatus()` & `LeaveApplicationController::updateStatus()`: same logic.
  - Rejection does not touch `leave_balances`.

### 4.5 Approval Workflow (Staff & Student Leave)
- **Staff Leave (Single-Step)**:
  - Default status on creation: `'Pending'`.
  - Any user with `permission:manage hr` can set status to `'Approved'` or `'Rejected'` directly in one step.
  - No multi-step (e.g., HOD → Principal → HR) workflow exists in code.
  - No `admin_notes` input is validated or saved in any `updateStatus()` method, even though the column exists.
  - On API (`LeaveApplicationService`), notifications are sent to `User::permission('manage hr')` on submit and back to the applicant on decision.
  - On orphaned `Admin\LeaveApplicationController`, notifications are sent to roles `['super-admin', 'college-admin']` with urgency (`urgent` if notice < 1 day, `high` if notice < 3 days or duration > 7 days, else `normal`), plus a second high-priority urgent notification if notice < 3 days.
- **Student Leave (Incomplete)**:
  - `StudentLeaveController::store()` creates a row with `student_id`, `leave_type_id`, `start_date`, `end_date`, `reason`, `is_half_day` (default `false`), leaving `user_id` null and `status` defaulting to `'Pending'`.
  - No student leave approval/rejection handler or notification exists.

---

## 5. Options & Configurations

| Entity | Field | Allowed Values / Default | Notes |
|---|---|---|---|
| `salary_components` | `type` | `Earning`, `Deduction` | Enum |
| `salary_components` | `calculation_type` | `fixed` (default), `percentage` | Enum |
| `salary_components` | `base_component_id` | Nullable FK → `salary_components.id` | `nullOnDelete`; used when `calculation_type = 'percentage'` |
| `salary_template_components` | `value` | `decimal(10,2)`, default `0` | Flat currency amount or percentage rate |
| `payslips` | `status` | `Generated` (default), `Paid` | Enum |
| `payslips` | `payment_multiplier` | `decimal(5,4)`, default `1.0000` | Capped at `1.0000` |
| `leave_types` | `days_per_year` | `integer`, default `0` | Validated `min:0|max:365` |
| `leave_applications` | `status` | `Pending` (default), `Approved`, `Rejected` | Enum |
| `leave_applications` | `is_half_day` | `boolean`, default `false` | Used in payslip LOP calculation & `StudentLeaveController` |

---

## 6. User Workflows

### 6.1 HR Admin: Configure Payroll & Generate Monthly Payslips
1. Create Salary Components (`Basic Pay`, `HRA`, `PF`, etc.) at `/admin/salary-components`.
2. Create Salary Templates at `/admin/salary-templates`, attaching components with fixed amounts or percentages.
3. Open a staff member's salary page at `/admin/faculty/{user}/salary`, assign a template, and optionally add per-user overrides.
4. Ensure biometric employee codes (`users.biometric_employee_code`) are mapped so `faculty_attendances` records are linked.
5. Navigate to `/admin/payslips/create`, select `month` (name string, e.g. `"June"`) and `year`, submit.
6. View generated payslips at `/admin/payslips` and inspect itemized breakdown at `/admin/payslips/{payslip}`.

### 6.2 Staff/Faculty: Apply for Leave (API Flow)
1. Call `GET /api/v1/staff/faculty/my-leave` to load current-year `balances`, `leave_types`, and past `applications`.
2. Call `POST /api/v1/staff/faculty/my-leave` with `leave_type_id`, `start_date`, `end_date`, `reason`.
3. `LeaveApplicationService::submit()` checks balance (if row exists), saves application as `'Pending'`, notifies HR approvers.
4. Approver calls `GET /api/v1/staff/approvals` or `GET /api/v1/staff/leave-applications`.
5. Approver calls `POST /api/v1/staff/leave-applications/{application}/update-status` with `{ "status": "Approved" | "Rejected" }`.
6. On `'Approved'`, balance is decremented; applicant receives push/in-app notification.

---

## 7. Input & Output

### Key Request Payloads

- **Store Salary Component** (`POST /admin/salary-components`):
  `{ name, type: Earning|Deduction, is_taxable?, is_mandatory?, calculation_type: fixed|percentage, base_component_id? }`
- **Store Salary Template** (`POST /admin/salary-templates`):
  `{ name, description?, components?: [{ salary_component_id, value }] }`
- **Assign Template** (`POST /admin/faculty/{user}/salary/assign-template`):
  `{ salary_template_id: nullable|exists:salary_templates,id }`
- **Add Salary Override** (`POST /admin/faculty/{user}/salary`):
  `{ salary_component_id, amount (0..9999999.99) }`
- **Generate Payslips — Web** (`POST /admin/payslips`):
  `{ month: string, year: integer }`
- **Generate Payslip — Staff API** (`POST /api/v1/staff/payslips`):
  `{ user_id, month (1..12), year (2020..2100), working_days? (1..31), days_present? (0..31), leave_days? (0..31) }`
- **Submit Leave — Staff API** (`POST /api/v1/staff/faculty/my-leave`):
  `{ leave_type_id, start_date, end_date, reason (max 1000) }`
- **Update Leave Status** (`POST .../leave-applications/{application}/update-status`):
  `{ status: Approved|Rejected }`
- **Submit Leave — Student API** (`StudentLeaveController@store`, unwired):
  `{ leave_type_id, start_date (>= today), end_date (>= start_date), reason (max 1000), is_half_day? }`

### Key API Output Envelopes
- `GET /api/v1/staff/faculty/my-leave` → `{ success: true, data: { balances, leave_types, applications }, error: null, meta: [] }`
- `POST /api/v1/staff/faculty/my-leave` → `201` with created `LeaveApplication`, or `422` `{ code: 'INSUFFICIENT_LEAVE_BALANCE', message }`
- `GET /api/v1/staff/approvals` → `{ leave_applications, profile_requests, documents }`
- `GET /api/v1/staff/payslips` → paginated list (25/page) with `user:id,name`, `meta: { current_page, last_page, total }`
- `GET /api/v1/staff/payslips/{payslip}` → single `Payslip` with `user:id,name` (**does not load `items`**)

---

## 8. Validations & Error Handling

- **Duplicate salary override prevention**: `UserSalaryController::store()` manually checks `->exists()` and returns validation error on `salary_component_id`. (No DB unique index on `user_salary_structures`.)
- **Self-reference prevention in salary components**: `edit()` excludes self (`id != $salaryComponent->id`) from dropdown, but `update()` does not validate `not_in:{id}` or circular percentage references.
- **Duplicate `validate()` calls in `Admin\LeaveTypeController`**:
  - `store()` validates `days_per_year` twice (second adds `max:365`).
  - `update()` first ignores current ID on `unique`, then runs a **second** `validate()` without `ignore($leaveType->id)`, causing updates that keep the same `name` to fail validation.
- **Leave date validation**:
  - Staff API/Web: `end_date` must be `after_or_equal:start_date`; past `start_date` is allowed (no `after_or_equal:today`).
  - Student API: `start_date` requires `after_or_equal:today`.
- **Error codes (Staff API)**:
  - `INSUFFICIENT_LEAVE_BALANCE` (HTTP 422) returned on both submit and approve failures in `StaffLeaveController`.
- **Transaction safety**:
  - `SalaryTemplateController::{store,update}` and `PayslipController::store` use `DB::transaction`.
  - `LeaveApplicationService::updateStatus()` and `LeaveApplicationController::updateStatus()` do **not** use `DB::transaction` or row locking.

---

## 9. Roles & Permissions (Exact Spatie Permissions/Roles)

| Capability | Web Middleware | Staff API Middleware |
|---|---|---|
| Leave Types CRUD | `permission:manage hr` | `permission:manage hr` |
| Salary Components CRUD | `permission:manage hr` | `permission:manage hr` |
| Salary Templates CRUD | `permission:manage hr` | `permission:manage hr` |
| User Salary Structure & Template Assignment | `permission:manage hr` | `permission:manage hr` |
| Payslips Index / Create / Generate / Show | `permission:manage hr` | `permission:manage hr` |
| Admin Leave Applications Index & Approve/Reject | `permission:manage hr` | `permission:manage hr` |
| Staff Self-Service `my-leave` (GET & POST) | `auth`, `role:faculty\|staff` | `auth:sanctum`, `abilities:staff`, `role:faculty\|staff` |
| Unified Approvals Queue (`GET /approvals`) | — | `auth:sanctum`, `abilities:staff` (internal `$user->can('manage hr')` filter for leaves) |
| Staff Activity Audit (related HR endpoint) | — | `role:super-admin` |
| Approver Notification Target (`LeaveApplicationService`) | — | `User::permission('manage hr')` |
| Approver Notification Target (`Admin\LeaveApplicationController`) | `roles: ['super-admin', 'college-admin']` (unreachable) | — |

---

## 10. Dependencies & Integrations

- **Biometric Attendance (`App\Models\Attendance\FacultyAttendance`)**: Supplies `present_value` per date for payroll proration. Driven by `users.biometric_employee_code`.
- **Holidays (`App\Models\Holiday`)**: Excluded from working days and paid leave day counts during payroll generation.
- **Notifications (`App\Services\NotificationService`)**: Dispatches leave submission/status notifications (in-app / FCM channel `'approvals'` in `LeaveApplicationService`).
- **Webhooks (`App\Traits\WebhookEnabled`)**: Enabled on `SalaryComponent`, `UserSalaryStructure`, `Payslip`, `LeaveType`, `LeaveBalance`, `LeaveApplication`, `User`. (Not on `SalaryTemplate`, `SalaryTemplateComponent`, `PayslipItem`.)
- **Faculty Creation (`Admin\FacultyController`)**: Calls `createInitialLeaveBalances()` on new faculty user creation.

---

## 11. Database & Data Flow

### Core Tables & Key Columns

| Table | Key Columns | Constraints / Indexes |
|---|---|---|
| `salary_components` | `id`, `name`, `type` (`Earning`/`Deduction`), `calculation_type` (`fixed`/`percentage`), `base_component_id` | `name` UNIQUE; FK `base_component_id → salary_components.id` (`nullOnDelete`) |
| `salary_templates` | `id`, `name`, `description` | `name` UNIQUE |
| `salary_template_components` | `id`, `salary_template_id`, `salary_component_id`, `value` (`decimal(10,2)`) | FKs with `cascadeOnDelete`; **no unique `(template, component)` index** |
| `users` (HR fields) | `salary_template_id`, `biometric_employee_code` | FK `salary_template_id → salary_templates.id` (`nullOnDelete`) |
| `user_salary_structures` | `id`, `user_id`, `salary_component_id`, `amount` (`decimal(10,2)`) | FKs with `cascadeOnDelete`; **no unique `(user, component)` index** |
| `payslips` | `id`, `user_id`, `month` (string), `year` (`year`), `gross_salary`, `total_deductions`, `net_salary`, `working_days` (int), `days_present` (`decimal(5,2)`), `leave_days` (`decimal(5,2)`), `payment_multiplier` (`decimal(5,4)`), `status` (`Generated`/`Paid`) | FK `user_id → users.id` (`cascadeOnDelete`); **no unique `(user, month, year)` index** |
| `payslip_items` | `id`, `payslip_id`, `salary_component_id`, `name`, `type` (`Earning`/`Deduction`), `amount` (`decimal(10,2)`) | FKs (`payslip` cascade, `component` nullOnDelete) |
| `leave_types` | `id`, `name`, `days_per_year` (int, default 0) | `name` UNIQUE |
| `leave_balances` | `id`, `user_id`, `leave_type_id`, `remaining_days` (int), `year` (`year`) | UNIQUE `(user_id, leave_type_id, year)`; FKs cascade |
| `leave_applications` | `id`, `user_id` (nullable), `student_id` (nullable), `leave_type_id`, `start_date`, `end_date`, `reason`, `status` (`Pending`/`Approved`/`Rejected`), `is_half_day` (bool), `approved_by` (nullable FK), `admin_notes` (nullable) | FKs cascade (`approved_by` nullOnDelete) |

### Data Flow Summary
```
SalaryComponent ──► SalaryTemplateComponent ──► SalaryTemplate ──► User.salary_template_id
       │                                                                    │
       └──────────────► UserSalaryStructure (overrides) ────────────────────┤
                                                                            ▼
FacultyAttendance + Holiday + LeaveApplication ──► PayslipController ──► SalaryCalculationService
                                                                            │
                                                                            ▼
                                                                  Payslip + PayslipItem

LeaveType ──► (FacultyController::store) ──► LeaveBalance
                                                  │
Staff/Student ──► LeaveApplication (Pending) ──► updateStatus (Approved) ──► LeaveBalance -= days
```

---

## 12. Edge Cases

1. **Staff with no biometric code**: `calculateBiometricSalaryStats()` returns `days_present = 0`, but both helper and `SalaryCalculationService` force `payment_multiplier = 1.0000` (full pay regardless of absences or leaves).
2. **Staff with no template and no overrides**: Web `PayslipController::store()` skips them silently. API `StaffHrPayrollController::storePayslip()` still creates a `₹0.00` payslip.
3. **Working days = 0 (e.g., all weekends/holidays)**: Falls back to `22`.
4. **Overlapping approved leaves**: `calculateBiometricSalaryStats()` deduplicates by date using `max($existing, $weight)` so a single day is never counted as > 1.0 paid leave day.
5. **Leave spanning month boundary**: Clamped to `[$startDate, $endDate]` of the payroll month.
6. **Multi-year leave spanning Dec 31 → Jan 1**: Balance check and deduction only inspect `LeaveBalance` for `$startDate->year`.
7. **Missing `LeaveBalance` row**:
   - On submit: check is skipped (`if ($balance && ...)`), so request is allowed.
   - On approve: fails with `'Not enough leave balance to approve this application.'` (`LeaveApplicationService` / `LeaveApplicationController`).
8. **Double-approval of an already Approved leave**: Neither `LeaveApplicationService::updateStatus()` nor the controllers check `$application->status === 'Pending'`, so approving twice **deducts leave balance twice**.
9. **Approval of a rejected leave**: Allowed; deducts balance without resetting anything.
10. **Percentage component depending on another percentage component**: Single-pass evaluation produces `0`.
11. **Fixed deductions prorated on LOP**: `SalaryCalculationService` prorates *all* components including fixed deductions (e.g. Professional Tax).
12. **Timezone consistency**: `LeaveApplicationService` uses `date('Y')` and `Carbon::parse()` without explicit `Asia/Kolkata`, relying on app timezone config.

---

## 13. Existing Functionality Verification

### Feature Checklist

| Feature | Web | Staff API | Student API | Status |
|---|---|---|---|---|
| Salary Components CRUD | Yes | Partial (writes return redirects) | N/A | Working (schema mismatch on `is_taxable`/`is_mandatory`) |
| Salary Templates CRUD | Yes | Partial (writes return redirects) | N/A | Working |
| Assign Salary Template to User | Broken (mass-assignment) | Broken (delegates + mass-assignment) | N/A | **Broken** |
| User Salary Overrides CRUD | Yes | Partial (writes return redirects) | N/A | Working |
| Bulk Monthly Payslip Generation | Yes | No | N/A | Working |
| Single-User Payslip Generation | No | Broken (`components_breakdown` column missing, lowercase `status`) | N/A | **Broken** |
| Mark Payslip as Paid | No | No | N/A | Missing |
| Leave Types CRUD | Yes (`update` bug) | Partial (writes return redirects) | N/A | **Buggy** |
| Initial Leave Balance on Faculty Create | Yes | Via delegated `FacultyController` | N/A | Working |
| Annual Leave Balance Rollover / Accrual | No | No | N/A | Missing |
| Staff Self-Service Leave View | Yes | Yes | N/A | Working |
| Staff Self-Service Leave Submit | **Crashes** (`$validated` undefined) | Yes | N/A | **Web Broken** |
| Admin Leave Queue & Approve/Reject | Yes (`approver`/`user` relation missing) | Yes | N/A | **Web Broken** |
| Unified Approvals Queue | N/A | Yes | N/A | Working |
| Student Leave Submit & History | N/A | N/A | Controller exists, **no routes** | Unwired |

### Confirmed Discrepancies & Gaps (Prioritized)

1. **[P0 — Crash] Broken web `LeaveApplicationController` binding (`routes/web.php:108`)**: Imports `App\Http\Controllers\LeaveApplicationController` instead of `Admin\LeaveApplicationController`. Its `store()` calls `array_merge(LeaveApplication::create(['user_id' => Auth::id()], $validated))` with undefined `$validated` and wrong argument count. `Admin\LeaveApplicationController` is completely orphaned.
2. **[P0 — Runtime Error] Missing Eloquent relationships on `LeaveApplication`**: Only `leaveType()` is defined; both web controllers call `->with(['user', 'leaveType', 'approver'])`, triggering `RelationNotFoundException`.
3. **[P0 — Silent Failure] `salary_template_id` missing from `User::$fillable`**: `UserSalaryController::assignTemplate()` calls `$user->update(['salary_template_id' => ...])`, which is silently dropped by mass-assignment protection.
4. **[P0 — SQL Failure] `StaffHrPayrollController::storePayslip()` mismatches `payslips` schema**: Writes non-existent column `components_breakdown`, writes `'status' => 'generated'` instead of enum `'Generated'`, stores integer `month` (`1`–`12`) instead of month name string (`"June"`), and never populates `payslip_items`.
5. **[P1 — Validation Bug] `Admin\LeaveTypeController::update()`**: Validates twice; the second `validate()` drops `Rule::unique()->ignore($leaveType->id)`, blocking updates that keep the same name.
6. **[P1 — Data Integrity] Double-deduction & missing transaction in leave approval**: `updateStatus()` does not guard against re-approving an `'Approved'` application, does not use `DB::transaction` / `lockForUpdate`, and ignores `is_half_day` (while `leave_balances.remaining_days` is an `integer`).
7. **[P1 — Schema Mismatch] `SalaryComponent` ghost fields**: `is_taxable` and `is_mandatory` are in `$fillable` and validated by `SalaryComponentController`, but do not exist in any `salary_components` migration.
8. **[P1 — API Contract Violation] Web redirects returned from Staff API**: `StaffHrPayrollController` delegates write endpoints (`userSalary*`, `leaveTypes`, `salaryComponents`, `salaryTemplates`) directly to web controllers returning redirects/views instead of `ApiResponse` JSON.
9. **[P1 — Unwired Feature] `StudentLeaveController`**: Imported at `routes/api_v1.php:15` with zero routes registered, and no approval workflow exists for student leaves.
10. **[P2 — Collation Dependency] Case mismatch in payslip leave query**: `Admin\PayslipController::calculateBiometricSalaryStats()` queries `status = 'approved'` (lowercase) against enum `'Approved'`. Works on MySQL default collation; breaks on case-sensitive DBs.
11. **[P2 — Missing Feature] No payslip "Mark as Paid" endpoint**, no `admin_notes` handling in `updateStatus()`, no annual leave balance rollover command/UI, and `StaffHrPayrollController::showPayslip()` does not eager-load `items`.
12. **[P2 — Calculation Caveat] `SalaryCalculationService`**: Evaluates percentage components in a single pass (no chained percentages) and prorates all components equally (including fixed deductions).
