# Module 06 — Fees, Payments & Reminders

> **Functional Specification (Micro-Level, As-Built)**  
> **Codebase:** UVCHM ERP (Laravel 11 / PHP 8.2+)  
> **Status:** Grounded directly in source code (web, mobile API v1, staff API v1, services, models, jobs, exports, commands, migrations)  
> **Timezone convention:** `Asia/Kolkata` (used in `StaffFeesService::monthlyTotals`, `StaffComponentPaymentController::monthlyTotals`; several legacy web controllers/services use default `now()` / `date()`)

---

## 1. Module Overview

Module 06 manages the complete student fee lifecycle on UVCHM's **pure component-based fee system** (migrated away from monolithic invoices via `2025_07_23_115851_migrate_to_pure_component_system.php`, with legacy `invoice_id` nullable columns retained for backward compatibility):

1. **Fee Master Configuration** — Defining fee categories (`FeeCategory`) and batch-scoped fee structures (`FeeStructure` + `fee_structure_fee_category` pivot) with installment/payment terms (`1–12`).
2. **Student Fee Allocation** — Assigning fee components (`StudentFee`) individually or in bulk for an entire batch, splitting each category amount across `payment_terms` installments.
3. **Concessions** — Manual component-level fee concessions and automatic gender-based ("Women's Discount") concessions (`StudentConcession` + `student_fees.concession_amount`).
4. **Payment Recording & Receipts** — Multi-component and quick single-component payments (`Payment` + `ComponentPaymentItem`), bulk payment entry, HTML/PDF receipt generation (authenticated and public by `receipt_number`), and outbound webhook/push triggers.
5. **Payment Editing, Audit Trail & Reversion** — Editing payments within a 90-day window with mandatory reason, recalculating affected `student_fees` balances, full before/after audit logging (`PaymentEditLog`), and state reversion.
6. **Analysis, Defaulters & Exports** — Category-level collection dashboards, critical defaulter identification, recovery tracking, Excel exports (`FeeCategoryAnalysisExport`, `PaymentActivityExport`), and CSV reminder exports.
7. **Payment Reminders & Automation** — Manual and category/student-targeted reminders (`PaymentReminder`), templates (`PaymentReminderTemplate`), delivery logs (`PaymentReminderLog`), settings (`PaymentReminderSettingsController`), queued job (`SendPaymentReminder`), and scheduled/maintenance Artisan commands (`payments:enhanced-reminders`, `reminders:cleanup`, `finance:health-check`).
8. **Student/Parent & Staff Mobile APIs** — Read-only fee summaries, installments, payments, and PDF receipts for students/parents (`/api/v1/fees/*`, `/api/v1/payments/*`, `/api/v1/parent/*`), plus staff API endpoints (`/api/v1/staff/*`).

---

## 2. Features & Sub-Features

| Feature Area | Sub-Features |
|---|---|
| **Fee Categories** | List, create (auto-generated `category_code` via `UnifiedIdentifierService`), edit, delete fee categories. |
| **Fee Structures** | List (filtered by academic year via batch), create per unique `batch_id` with `payment_terms` (1–12) and component pivot amounts, show (with chart data), edit/sync components, delete. |
| **Student Fees** | List with filters (`student_id`, `status`, `academic_year`), manual create/edit/delete, batch generation (`generateForBatch`) splitting category amounts into installments. |
| **Component Payments** | List with filters (student search, method, date range defaulting to today, fee category), student component dashboard, component payment form, record payment, quick single-component payment, bulk create/store/action, edit/update/destroy, payment reversal, component AJAX lookup. |
| **Receipts** | Admin receipt view (by student+payment or payment ID), DomPDF A5 download, browser PDF preview, **public unauthenticated** HTML & PDF receipt by `receipt_number`, student/parent API PDF receipt download. |
| **Webhooks & Alerts** | Manual payment webhook resend (fires for student mobile and again swapped to `father_mobile` if present); push alert via `StudentParentAlertService::paymentRecorded()`. |
| **Concessions** | Manual component concession with Spatie activity log; automatic female student gender-based concession driven by `womens_discount_percentage` setting. |
| **Payment Edit & Audit** | Edit payment & component allocations (with sum check), view paginated edit history (`PaymentEditLog`), revert payment to a logged historical snapshot. |
| **Fee Category Analysis** | Overview dashboard (with AJAX partial reload), category drill-down (`show`), pending students JSON endpoint, critical defaulters view (also aliased as `payment-defaulters.index`), recovery tracking, 5-mode Excel export (`overview`, `detailed`, `category_single`, `pending`, `pending_simple`). |
| **Payment Reminders** | Reminder dashboard, CRUD, immediate send, queue via `SendPaymentReminder`, cancel, reschedule, bulk actions (`send`, `cancel`, `delete`, `reschedule`), test reminder, category-wide & single-student queuing, CSV export, health check, process pending, reminder settings UI/update. |
| **Automation & CLI** | Scheduled `payments:enhanced-reminders --fee-type=urgent` (twice daily 10:00 & 16:00), `reminders:cleanup --days=30`, `finance:health-check`. |
| **Mobile APIs** | Student/Parent fee summary, installments, payment history, PDF receipt. Staff fee categories, structures, student fees, component payments, monthly totals, analysis, reminders, payment edit/history/revert. |

---

## 3. Functional Logic (Routes → Controllers → Services)

### 3.1 Public Web Routes (`routes/web.php`)
| Method & URI | Name | Controller Method | Service / Notes |
|---|---|---|---|
| `GET receipts/{receipt_number}` | (public) | `Admin\ComponentPaymentController@showPublicReceipt` | No auth; requires `payment_type === 'component'`; bypasses academic year scope |
| `GET receipts/{receipt_number}/pdf` | (public) | `Admin\ComponentPaymentController@downloadPublicReceipt` | DomPDF A5 download (HTML fallback if DomPDF unavailable) |

### 3.2 Admin Web Routes (`routes/web.php`)

#### Fee Category Analysis (prefix: `fee-category-analysis`, name: `fee-category-analysis.`)
> Note: Outside `permission:manage financials` block (only inside outer admin auth group). Duplicate `GET /{feeCategory}` route is registered twice (lines 282 & 285).
| Method & URI | Controller Method | Logic |
|---|---|---|
| `GET /` | `FeeCategoryAnalysisController@index` | `buildFilters`, `getCategoryAnalysis`, `getSummaryStats`; returns JSON partials on AJAX |
| `GET /critical-defaulters` | `FeeCategoryAnalysisController@criticalDefaulters` | `getCriticalDefaulters` (overdue > `min_amount`, default `1000`, limit 50, manual `LengthAwarePaginator`) |
| `GET /recovery-tracking` | `FeeCategoryAnalysisController@recoveryTracking` | `getRecoveryMetrics`, `getRecoveryTrends` (6 mo), `getCategoryRecoveryStats` |
| `GET /export/{type}` | `FeeCategoryAnalysisController@export` | Downloads Excel via `App\Exports\FeeCategoryAnalysisExport` |
| `GET /{feeCategory}` | `FeeCategoryAnalysisController@show` | Paginated `StudentFee` list (20/page) with filters & stats; AJAX JSON partials |
| `GET /{feeCategory}/pending-students` | `FeeCategoryAnalysisController@pendingStudents` | JSON paginated list (50/page) of unpaid/partial fees excluding dropouts |

#### Financial Management (`middleware(['permission:manage financials'])`)
| Resource / URI | Controller Method | Service / Notes |
|---|---|---|
| `resource component-payments` | `ComponentPaymentController@{index,create,store,show,edit,update,destroy}` | Direct Eloquent + `UnifiedIdentifierService` + `StudentParentAlertService` |
| `GET payments/component-dashboard/{student}` | `ComponentPaymentController@studentComponentDashboard` | Paginated payments (15), recent (5), activities (10), stats, pending fees |
| `GET component-payments/{student}/form` | `ComponentPaymentController@componentPaymentForm` | Unpaid/partial fees ordered by `due_date` |
| `POST component-payments/{student}/record` | `ComponentPaymentController@recordComponentPayment` | Creates payment + `ComponentPaymentItem`s by `fee_category_id`, increments `paid_amount`, logs `PaymentEditLog` (`created`) |
| `POST component-payments/store-quick` | `ComponentPaymentController@storeQuickPayment` | JSON endpoint; single `student_fee_id` payment; validates remaining balance |
| `POST payments/{payment}/webhook` | `PaymentController@resendWebhook` | Fires `fireWebhookEvent('created')` for student, then swapped to `father_mobile` if present; fallback `EloquentWebhookEvent` |
| `GET payments/{student}/{payment}/receipt` | `ComponentPaymentController@showReceipt` | Validates ownership (`(int) $payment->student_id === (int) $student->id`) |
| `GET payments/{student}/{payment}/receipt/pdf` | `ComponentPaymentController@downloadReceipt` | A5 DomPDF download |
| `GET payments/{student}/{payment}/receipt/preview` | `ComponentPaymentController@showPdfReceipt` | Browser HTML view (`admin.payments.receipt-pdf`) |
| `GET payments/{payment}/receipt` | `ComponentPaymentController@showReceiptById` | Backward-compatible receipt view |
| `GET component-payments/component-data` | `ComponentPaymentController@getComponentData` | JSON lookup for single `student_fee_id` |
| `GET component-payments/export` | `ComponentPaymentController@export` | **Route registered, method does not exist on controller** |
| `GET component-payments/bulk/create` | `ComponentPaymentController@bulkCreate` | Renders bulk payment form |
| `POST component-payments/bulk/store` | `ComponentPaymentController@bulkStore` | Multi-student transactional payment creation |
| `POST component-payments/bulk-action` | `ComponentPaymentController@bulkAction` | **Route registered, method does not exist on controller** |
| `POST students/{student}/apply-concession` | `ComponentPaymentController@applyConcession` | Auto-generates missing fees if student has none (returns warning), otherwise applies concession & logs Spatie activity |
| `POST students/{student}/apply-auto-gender-concession` | `ComponentPaymentController@applyGenderBasedConcession` | JSON; female students only; reads `womens_discount_percentage` setting |
| `resource fee-categories` | `FeeCategoryController` | CRUD; auto-generates `category_code` via `UnifiedIdentifierService::generateCategoryCode` |
| `resource fee-structures` | `FeeStructureController` | CRUD; unique `batch_id`; syncs `feeCategories` pivot |
| `resource student-fees` | `StudentFeeController` | CRUD |
| `POST student-fees/generate-for-batch` | `StudentFeeController@generateForBatch` | Calls `ComponentPaymentService::createFeeComponentsForBatch()` |

#### Payment Reminder Management (`middleware(['permission:view backend'])`)
Prefix: `payment-reminders`, name: `payment-reminders.`.
| Method & URI | Controller Method | Notes |
|---|---|---|
| `GET /`, `GET /dashboard` | `PaymentReminderController@{index,dashboard}` | Uses `ComponentPaymentReminderService::getReminderStats()` + `ComponentPaymentService::getComponentReminderOverview()` |
| `GET /create`, `POST /`, `GET /{reminder}`, `GET /{reminder}/edit`, `PUT /{reminder}`, `DELETE /{reminder}` | `PaymentReminderController@{create,store,show,edit,update,destroy}` | Standard CRUD; `store` supports `send_now` |
| `POST /test` | `PaymentReminderController@sendTestReminder` | Calls `ComponentPaymentReminderService::sendTestReminder()` |
| `POST /{paymentReminder}/queue` | `PaymentReminderController@queueReminder` | Dispatches `SendPaymentReminder` job; sets status `'processing'` (see §12/§13 enum mismatch) |
| `POST /{paymentReminder}/send` | `PaymentReminderController@send` | Immediate sync send via `ComponentPaymentReminderService::sendReminder()` |
| `POST /{paymentReminder}/cancel` | `PaymentReminderController@cancel` | Sets `status = 'cancelled'` |
| `POST /{paymentReminder}/reschedule` | `PaymentReminderController@reschedule` | Blocks if `status === 'sent'`; sets `status = 'pending'` |
| `POST /send-category-reminders/{feeCategory}` | `PaymentReminderController@sendCategoryReminders` | Queues `pending` reminders for non-dropout students lacking an existing pending reminder for that category |
| `POST /send-student-reminder/{student}` | `PaymentReminderController@sendStudentReminder` | Rejects dropouts (HTTP 400); creates `pending` reminder |
| `POST /bulk/action` | `PaymentReminderController@bulkAction` | Supports `send`, `cancel`, `delete`, `reschedule` |
| `POST /bulk/send`, `/bulk/cancel`, `/bulk/reschedule` | `PaymentReminderController@{bulkSend,bulkCancel,bulkReschedule}` | **Routes registered, methods missing on controller** |
| `GET /export/reminders` | `PaymentReminderController@export` | Streams CSV |
| `GET /reports/summary`, `/reports/analytics` | `PaymentReminderController@{summaryReport,analytics}` | **Routes registered, methods missing on controller** |
| `GET /settings`, `PUT /settings` | `PaymentReminderSettingsController@{index,update}` | Manages `settings` table keys in groups `payment_reminders`, `communication`, `defaulter_management` |
| `POST /process-pending` | `PaymentReminderController@processPending` | Calls `ComponentPaymentReminderService::processPendingReminders()` (batch size 50) |
| `GET /health-check` | `PaymentReminderController@healthCheck` | Calls `ComponentPaymentReminderService::performHealthCheck()` |
| `GET payment-defaulters` | `FeeCategoryAnalysisController@criticalDefaulters` | Centralized defaulter view |

#### Payment Edit Routes (duplicated with `admin/` prefix and without)
- `GET (admin/)payments/{payment}/edit` & `PUT (admin/)payments/{payment}/update` → `PaymentEditController@{edit,update}` (`permission:edit payments`)
- `GET (admin/)payments/{payment}/history` → `PaymentEditController@history` (`permission:view payment history`)
- `POST (admin/)payments/{payment}/revert` → `PaymentEditController@revert` (`permission:revert payments`)

#### Related Web Routes
- `GET api/students/{student}/payment-history` → inline closure returning JSON history (`routes/web.php:1486`)
- `GET /api/dashboard/payment-modes` → `DashboardController@getPaymentModes`
- `GET /dashboard/my-payment-data` → `CollegeAdminDashboardController@getMyPaymentData`
- `GET /data/payments` → `StudentPortalController@getPaymentData`
- `Admin\PaymentController` (`store`, `show`, `resendWebhook`) — only `resendWebhook` is wired in `routes/web.php`; `store`/`show` are not currently routed (see §13).
- `Student\PaymentController@index` — component-based student payment view (`student.fee_payment`).

### 3.3 Mobile & Staff API Routes (`routes/api_v1.php`, `routes/api_v1_staff.php`)
- **Student/Parent (`routes/api_v1.php`)** → `Api\V1\StudentFeesController`:
  - `GET /fees/summary`, `GET /fees/installments`, `GET /payments`, `GET /payments/{payment}/receipt`
  - Mirrored under `/parent/fees/summary`, `/parent/fees/installments`, `/parent/payments`, `/parent/payments/{payment}/receipt`
  - Receipt enforces student ownership (`403 FORBIDDEN` on mismatch) and delegates PDF generation to `ComponentPaymentController@downloadPublicReceipt`.
- **Staff (`routes/api_v1_staff.php`)**:
  - Under `role:staff|faculty|super-admin|admin|college-admin`: `fee-category-analysis/*`, `payment-defaulters`, `payment-reminders/*`, `receipts/{receipt_number}(/pdf)`, `reports/my-payments/export`.
  - Under `permission:manage financials`: `fees/monthly-totals`, `component-payments/*`, `fee-categories/*`, `fee-structures/*`, `student-fees/*`, `payments/component-dashboard/{student}`, `payments/{payment}/receipt`, `payments/{payment}/webhook`, `payments/{student}/{payment}/receipt(/pdf|/preview)`, `students/{student}/apply-concession`, `students/{student}/apply-auto-gender-concession`.
  - Under individual permissions: `payments/{payment}/history` (`view payment history`), `payments/{payment}/revert` (`revert payments`), `payments/{payment}/update` (`edit payments`).
  - Backed by `App\Services\Fees\StaffFeesService` for list/summary endpoints; mutation/analysis/reminder endpoints largely delegate straight to web controllers (see §13 discrepancies).

### 3.4 Console Commands & Schedule (`routes/console.php`)
| Command Signature | Schedule | Purpose |
|---|---|---|
| `payments:enhanced-reminders {--fee-type=} {--student-id=} {--dry-run} {--force}` | Twice daily at `10:00` and `16:00` with `--fee-type=urgent` (`withoutOverlapping`, logged to `storage/logs/urgent-reminders.log`) | Queries students with overdue `student_fees`, determines type (`overdue` ≤ 7d, `escalation` ≤ 30d, `final_notice` > 30d), skips if reminded in last 24h (unless `--force`), calls reminder service + `StudentParentAlertService::feeDue()`. |
| `reminders:cleanup {--days=30}` | Not scheduled | `CleanupPaymentReminders`: deletes `payment_reminders` with `created_at < now()->subDays($days)` and `status != 'pending'`; outputs deleted count. |
| `finance:health-check` | Not scheduled | Legacy command calling `Admin\InvoiceController::checkFinancialHealth()`. |

### 3.5 Key Service Methods
- **`App\Services\ComponentPaymentService`**: `processPayment`, `applyConcession`, `createFeeComponentsForBatch`, `createFeeComponentsForStudent`, `getStudentFinancialSummary`, `getStudentOverdueAmount`, `getOverdueAmount`, `hasOutstandingFees`, `getOverdueFees`, `getBatchComponentStats`, `getDashboardFinancialData`, `getComponentReminderOverview`, `getMonthlyCollectionTrends`, `getCollectionEfficiency`, `getPaymentBehaviorAnalytics`, `getOutstandingFeesSummary`, `getPaymentStatistics`, `getDefaulterStudents`, `getRecoveryTrends`, `getCollectionSummary`, `getStudentsWithOverdueFees`, `generatePaymentReport`.
- **`App\Services\ComponentPaymentReminderService`**: `sendReminder`, `sendTestReminder`, `queueReminder`, `processPendingReminders`, `setupComponentReminderSchedule`, `cancelRemindersForStudentFee`, `updateDefaulters`, `performHealthCheck`, `getReminderStats`, `getReminderStatistics`, `getCollectionEfficiency`, `getDefaulterStudents`, `getTotalDefaultersCount`.
- **`App\Services\ComponentPaymentAnalyticsService`**: `getPaymentBehaviorInsights`, `getBatchWisePerformance`. (See §13 missing imports.)
- **`App\Services\Fees\StaffFeesService`**: `listPayments`, `monthlyTotals`, `studentDashboard`, `listFeeCategories`, `listFeeStructures`, `listStudentFees`, `listReminders`.
- **`App\Helpers\PaymentHelper`** (bound as singleton in `AppServiceProvider`; also backing Blade directives `@currency`, `@riskScore`, `@paymentPriority`, `@lateFee`, `@nextReminderDate`, `@collectionEfficiency`):
  - Public static: `getPaymentPriority($feeCategory, int $overdueDays)`, `calculateLateFee(float $amount, int $overdueDays)`, `getNextReminderDate(int $reminderCount, Carbon $dueDate)`, `formatAmount(float $amount)`, `getStudentRiskScore(Student $student)`, `getAveragePaymentDelay(Student $student)`, `getCollectionEfficiency(Carbon $startDate, Carbon $endDate)`, `getPaymentBehaviorInsights(Student $student)`, `getSeasonalTrends()`, `getBatchWisePerformance()`, `getPaymentMethodAnalysis()`.
  - Private static: `generateBehaviorInsights(...)`, `getTotalDefaultersCount()` (unused), `getPerformanceGrade(float $collectionRate)`.
- **`App\Observers\PaymentObserver`** (registered in `AppServiceProvider::boot()` via `Payment::observe(PaymentObserver::class)`):
  - `created(Payment $payment)`: loads `student`, formats `₹` amount and `d-m-Y` payment date, and calls `WhatsAppService::sendPaymentReminder()` synchronously for `student->student_mobile` and `student->father_mobile` with `['student_name', 'amount', 'due_date' => $paymentDate, 'fee_type' => 'Fee Payment']` and message `"Payment Received: {$amount} for {$student->name}"`. Exceptions are caught and logged.
- **`App\Http\Middleware\CheckPaymentAccess`** (aliased as `check.payment.access` in `app/Http/Kernel.php:77`):
  - Redirects unauthenticated users to `route('login')`; allows access if user has **any** of `view financials`, `manage financials`, `view reports`, or `manage settings`, otherwise aborts `403`. Currently not attached to any route.

---

## 4. Business Logic

### 4.1 Fee Calculation & Installment Splitting
- **Net Fee:** `net_amount = amount - concession_amount`
- **Remaining Balance:** `remaining = max(0, amount - concession_amount - paid_amount)`
- **Installment Splitting** (`ComponentPaymentService::createFeeComponentsForStudent`):
  - `payment_terms = max(1, $feeStructure->payment_terms ?? 1)` (range `1–12`).
  - Base installment: `floor(($categoryAmount / $paymentTerms) * 100) / 100`.
  - Final installment absorbs rounding remainder: `$categoryAmount - ($installmentAmount * ($paymentTerms - 1))`.
  - Due dates: `now()->addMonths($i - 1)->addDays(30)`.
  - Idempotent per `(student_id, fee_category_id, academic_year, installment_number)`.
- **Fee Status Rules** (`StudentFee::updateStatus()`, auto-run on `creating` and `updating` when `amount`, `paid_amount`, or `concession_amount` is dirty):
  - `paid_amount >= (amount - concession_amount)` → `'paid'` (sets `paid_date = now()` if null).
  - `paid_amount > 0` → `'partial'`.
  - Otherwise → `'unpaid'` (never stores `'overdue'` in DB; `getDisplayStatus()` computes `'overdue'` dynamically for UI when `status === 'unpaid'` and `due_date->isPast()`).
- **Dropout Exclusion:** `FeeCategoryAnalysisController` and `PaymentReminderController::sendCategoryReminders` / `sendStudentReminder` explicitly exclude `students.status === 'dropout'`.
- **Efficiency Score** (`FeeCategoryAnalysisController::calculateEfficiencyScore`):
  - `0.4 × min(collectionRate, 100)` + `0.3 × max(0, 100 - overdueRate)` + `0.2 × min(completionRate, 100)` + `0.1 × max(0, 100 - pendingRate)`, capped at `100`, rounded to 1 decimal.
- **Urgency Levels** (`FeeCategoryAnalysisController::calculateUrgencyLevel`):
  - `critical`: `daysOverdue > 60 && remaining > 5000`
  - `high`: `daysOverdue > 30 && remaining > 2000`
  - `medium`: `daysOverdue > 7 || remaining > 1000`
  - `low`: otherwise.
- **`PaymentHelper` Calculations & Scoring Rules:**
  - **Late Fee (`calculateLateFee`):** Uses `setting('late_fee_percentage', 5)` and `setting('late_fee_grace_days', 7)`. Returns `0` when `overdueDays <= graceDays`; base `(amount * pct) / 100`, multiplied by `1.5×` if `overdueDays > 60` and `2×` if `overdueDays > 90` (rounded to 2 decimals).
  - **Priority Escalation (`getPaymentPriority`):** Reads base priority from `config('payment_reminders.fee_type_priorities')` (accepts `FeeCategory` or string; defaults to `'medium'`). `>60` days → `'critical'`; `>30` days bumps `low→medium`, `medium→high`, `high→critical` (fallback `'high'`); `>15` days keeps `low/medium/high` (fallback `'medium'`).
  - **Currency Format (`formatAmount`):** Uses `setting('currency_symbol', '₹')` with Indian abbreviations (`>=1e7` → `Cr`, `>=1e5` → `L`, `>=1e3` → `K`, else 2 decimals).
  - **Student Risk Score (`getStudentRiskScore`):** Weighted 0–100 score: **40%** overdue component ratio, **30%** overdue amount (`>₹50K` = 30, `>₹25K` = 20, `>₹10K` = 10), **20%** average payment delay (`>30d` = 20, `>15d` = 10), **10%** no payments in last 6 months (when `totalFees > 0`). Levels: `>=80` `critical`, `>=60` `high`, `>=40` `medium`, `>=20` `low`, else `minimal`.
  - **Payment Behavior & Batch Grades:** `getPaymentBehaviorInsights()` classifies `lateRate > 50%` → `chronic_late_payer`, `avgDelay > 15` → `delayed_payer`, `earlyPayments > latePayments` → `early_payer`, else `regular_payer`. `getPerformanceGrade()` scores batch collection rates: `>=95` `A+`, `>=90` `A`, `>=80` `B+`, `>=70` `B`, `>=60` `C+`, `>=50` `C`, else `D`.
  - **Next Reminder Date (`getNextReminderDate`):** Reads `config('payment_reminders.schedule')`. Count `0→due-7d`, `1→due-3d`, `2→due-1d`, `3→due+1d`, `4→due+7d`, `5→due+15d`, `6→due+30d`, `7+→due+30d + (count-6)*7d` (weekly).

### 4.2 Concessions
- **Manual Concession** (`ComponentPaymentController::applyConcession`):
  - Validates `concession_amount >= 0.01` and `<= remainingAmount` (`amount - paid_amount - concession_amount`).
  - If student has 0 `student_fees`, auto-generates them from batch `FeeStructure` and returns with a warning asking user to retry.
  - Increments `student_fees.concession_amount`, updates status (`paid` if remaining ≤ 0, `partial` if paid or concession > 0), logs Spatie Activity (`type: 'concession'`).
- **Auto Gender-Based Concession** (`ComponentPaymentController::applyGenderBasedConcession`):
  - Eligible only when `$student->gender === 'Female'` and `setting('womens_discount_percentage', 0) > 0`.
  - Calculates `concession = min(($fee->amount * $pct) / 100, $remainingAmount)` for each unpaid/partial fee.
  - Creates `StudentConcession` record with `status = 'applied'`, self-approved (`requested_by = approved_by = applied_by = auth()->id()`).
- **`StudentConcession` Lifecycle** (model methods): `pending` → `approved` / `rejected` → `applied` → `reversed`. `reverse()` subtracts `concession_amount` back from `student_fees` (floored at 0) and calls `updateStatus()`.

### 4.3 Standard vs Component Payments & Partial Payments
- All new payments are stored with `payment_type = 'component'` and linked to one or more `StudentFee` rows via `component_payment_items` (`payment_id`, `student_fee_id`, `amount_paid`).
- **Receipt Numbering:** Auto-generated on `Payment::creating` via `UnifiedIdentifierService::generateReceiptNumber()`, **except** `storeQuickPayment()` which manually builds `'RCP-' . date('Ymd') . '-' . str_pad(count + 1, 4, '0', STR_PAD_LEFT)` bypassing global scopes.
- **Partial Payments:** Supported natively. `ComponentPaymentController::store` allows paying any `amount` between `0.01` and `remainingAmount`; `StudentFee::applyPayment()` caps at `min($amount, $remainingAmount)` and sets status to `'partial'` until `remainingAmount <= 0` (or `<= 0.01` in `ComponentPaymentController::store`).
- **Service Allocation (`ComponentPaymentService::applyPaymentToComponent`):** Distributes a category-level payment across unpaid/partial `StudentFee` installments ordered by `due_date ASC` (FIFO).

### 4.4 Payment Editing, Audit Log & Reversion
- **Editability Gate (`Payment::canBeEdited()`):**
  - Blocked if `status` in `['cancelled', 'refunded']`.
  - Blocked if `created_at` older than **90 days**.
  - Requires `auth()->user()->can('edit payments')`.
  - Blocked if `is_reconciled` attribute is truthy.
- **Deletability Gate (`Payment::canBeDeleted()`):**
  - Only `payment_type === 'component'`.
  - Within `config('payments.deletable_window_days', 7)` days.
  - Status not in `['refunded', 'cancelled']`.
  - Requires `delete payments` permission.
- **Edit Flow (`PaymentEditController::update`):**
  - Strips component rows with empty `student_fee_id` or `amount <= 0`.
  - Checks `abs($totalComponentAmount - $amount) <= 0.05`.
  - Captures `originalState`, updates `Payment` (aligns `academic_year`/`academic_year_id` to student's batch), deletes & recreates `component_payment_items`, recomputes `paid_amount` from `ComponentPaymentItem::sum('amount_paid')` for **union of old and new** `student_fee_id`s, refreshes status, and writes `PaymentEditLog::logPaymentChange(..., 'update', ...)`.
- **Revert Flow (`PaymentEditController::revert`):**
  - Verifies `$logEntry->payment_id === $payment->id`.
  - Restores `amount`, `payment_method`, `payment_date`, `transaction_id`, `notes`, and `component_payment_items` from `$logEntry->old_values`.
  - Logs a `'revert'` entry in `PaymentEditLog`.
- **Audit Fields (`PaymentEditLog`):** `payment_id`, `user_id`, `action`, `old_values` (JSON), `new_values` (JSON), `changes_summary`, `changes`, `edit_reason`, `ip_address`, `user_agent`, `metadata`.

### 4.5 Defaulter Marking
- There is a dedicated `payment_defaulters` table/model (`defaulter_category`: `mild`/`moderate`/`severe`/`chronic`, `current_status`: `active`/`contact_pending`/`payment_promised`/`escalated`/`resolved`/`suspended`, `escalation_level`, `priority_score`, `contact_attempts`, `component_breakdown`).
- **In practice**, both `FeeCategoryAnalysisController::criticalDefaulters()` and `payment-defaulters.index` compute defaulters **dynamically** from `student_fees` where `due_date < NOW()`, `status IN ('unpaid','partial')`, `remaining > 0`, `students.status != 'dropout'`, `HAVING total_overdue > min_amount` (default `1000`), ordered by `total_overdue DESC, oldest_overdue_date ASC`, capped at 50 rows.
- `ComponentPaymentAnalyticsService::calculateDefaulterSeverity()` classifies by overdue amount: `>50,000` `critical`, `>25,000` `high`, `>10,000` `medium`, else `low`.

### 4.6 Reminder Scheduling, Throttling & Templates
- **Automated Schedule (`ComponentPaymentReminderService::setupComponentReminderSchedule`):**
  - `upcoming_due` / `email`: `due_date - reminder_days_before` (category → setting → `7`)
  - `upcoming_due` / `sms`: `due_date - 3 days`
  - `overdue` / `email`: `due_date + 1 day`
  - `overdue` / `sms`: `due_date + 7 days`
  - `escalation` / `phone_call`: `due_date + escalation_days_after` (category → setting → `15`)
  - `final_notice` / `physical_notice`: `due_date + 30 days`
  - Only creates reminders whose `scheduled_date` is in the future.
- **Rate Limiting (`ComponentPaymentReminderService::isRateLimited`):**
  - `email`: 5 / 24h per student
  - `sms`: 3 / 24h per student
  - `whatsapp`: 3 / 24h per student
  - `phone_call`: 2 / 24h per student
- **CLI Deduplication (`EnhancedPaymentReminders::wasRecentlyReminded`):** Skips student if a reminder of the same `reminder_type` was created in the last 24h (unless `--force`).
- **Validation Before Send:** Checks student exists & active, linked `studentFee` still has `remaining > 0`, valid email/phone format, not rate-limited, and `created_at >= now()->subDays(30)`.
- **Retry Policy (`SendPaymentReminder` job):** Queue `'reminders'`, `$timeout = 300`, `$tries = 3`, backoff `[60, 300, 900]` seconds, `retryUntil = now()->addHours(2)`. Cancels reminder if status ≠ `'pending'`, fee already paid, or student inactive.
- **Templates (`PaymentReminderTemplate`):** Lookup order: (1) active + exact `(reminder_type, channel)`, (2) active + `reminder_type` + `is_default`, (3) active + `channel` + `is_default`. Replaces `{variable}` placeholders (whereas `PaymentReminder::getFormattedMessage()` uses `[UPPERCASE]` placeholders). Saving with `is_default = true` clears `is_default` on siblings for the same `(reminder_type, channel)`. Default character limits: `sms = 160`, `whatsapp = 4096`, `email = null`.

---

## 5. Options & Configurations

| Source | Key / Option | Default | Effect |
|---|---|---|---|
| `config/app.php` | `enable_academic_year_global_scope` | `true` | Enables `academic_year` global scope on `StudentFee` (skipped in console & `api/*`) |
| `config/payments.php` (referenced) | `deletable_window_days` | `7` | Window in which component payments can be deleted |
| `config/payment_reminders.php` | `schedule.before_due_days.*` | `7`, `3`, `1` (`FIRST/SECOND/FINAL_REMINDER_DAYS`) | Days before due date (used by `PaymentHelper::getNextReminderDate()`) |
| `config/payment_reminders.php` | `schedule.after_due_days.*` | `1`, `7`, `15`, `30` (`FIRST/SECOND/THIRD_OVERDUE_DAYS`, `ESCALATION_DAYS`) | Days after due date for overdue/escalation reminders |
| `config/payment_reminders.php` | `schedule.escalation_days`, `final_notice_days`, `suspension_warning_days` | `30`, `45`, `60` | Special notice timing config (currently not read by `setupComponentReminderSchedule`) |
| `config/payment_reminders.php` | `schedule.daily_reminder_time`, `urgent_reminder_time` | `'09:00'`, `'16:00'` | Configured reminder times (`routes/console.php` hardcodes `10:00` and `16:00`) |
| `config/payment_reminders.php` | `schedule.send_on_weekends`, `skip_holidays` | `false`, `true` | Weekend/holiday flags (not enforced in reminder service) |
| `config/payment_reminders.php` | `fee_type_priorities.*` | `tuition_fee` (`critical`/`daily`), `exam_fee` (`high`/`daily`), `hostel_fee` (`high`/`weekly`), `lab_fee`/`library_fee` (`medium`/`weekly`), `uniform_fee` (`low`/`bi-weekly`), `transport_fee`/`sports_fee` (`low`/`monthly`) | Used by `PaymentHelper::getPaymentPriority()` |
| `config/payment_reminders.php` | `development.show_sql_queries` | `false` (`SHOW_REMINDER_SQL_QUERIES`) | Enables SQL logging in `AppServiceProvider` |
| `settings` table | `late_fee_percentage`, `late_fee_grace_days`, `currency_symbol` | `5`, `7`, `'₹'` | Used by `PaymentHelper::calculateLateFee()` and `formatAmount()` |
| `settings` table | `womens_discount_percentage` | `0` | % discount for automatic female student concession |
| `settings` table | `reminder_days_before` | `7` | Fallback days before due date for `upcoming_due` email |
| `settings` table | `escalation_days` | `15` | Fallback days after due date for `escalation` phone call |
| `settings` table | `current_academic_year` | fallback date calc | Used by `ComponentPaymentController::getCurrentAcademicYear()` |
| `settings` table | `college_name`, `contact_phone`, `contact_email` | `config('app.name')` / `''` | Template variables |
| `settings` groups | `payment_reminders`, `communication`, `defaulter_management` | — | Displayed/edited in `PaymentReminderSettingsController` |
| `config/mail.php` | `mail.default` | — | Checked in `validateConfiguration()` |
| `config/services.php` | `services.sms.api_key`, `services.whatsapp.api_key` | — | Checked in `validateConfiguration()` |
| Session | `selected_academic_year_id` | current AY | Scopes `StudentFee`, `FeeStructure`, `Payment`, and analysis queries |
| Hardcoded limits | Edit window | `90 days` | `Payment::canBeEdited()` |
| Hardcoded limits | Reminder max age | `30 days` | `ComponentPaymentReminderService::validateReminder()` |
| Hardcoded limits | Reminder max retries | `3` | `PaymentReminder::canRetry()`, `SendPaymentReminder::$tries` |
| Hardcoded limits | Overdue min threshold | `₹1,000` | `FeeCategoryAnalysisController::getCriticalDefaulters()` |

---

## 6. User Workflows

1. **Setup Fee Structure & Generate Batch Fees:** Admin creates `FeeCategory` items → creates `FeeStructure` for a `Batch` with `payment_terms` & component amounts → runs `Generate for Batch` (`POST admin/student-fees/generate-for-batch`) → system creates installment `StudentFee` rows for every student in the batch.
2. **Record Student Fee Payment:** Staff opens Student Component Dashboard → selects unpaid/partial fee components (or uses Quick Payment) → enters method, date, optional transaction ID & notes → submits → `Payment` + `ComponentPaymentItem` rows created, `StudentFee.paid_amount`/`status` updated, receipt number generated, push notification dispatched, webhook event fired → HTML/PDF receipt viewable or shareable via public `/receipts/{receipt_number}`.
3. **Apply Fee Concession:** Staff selects a fee component on student's profile → submits manual concession amount + reason (or clicks Auto Gender Concession for eligible female students) → `concession_amount` incremented, status updated, Spatie activity logged.
4. **Edit or Revert a Payment:** User with `edit payments` opens edit form (within 90 days) → modifies amounts/components/method/date with mandatory `edit_reason` → system validates sum parity (±₹0.05), recalculates affected `StudentFee` rows, logs `PaymentEditLog`. User with `revert payments` picks a log entry and supplies `revert_reason` to restore prior state.
5. **Analyze Pending Fees & Chase Defaulters:** Staff opens Fee Category Analysis → filters by AY/course/batch/category/status/dates → drills into category or Critical Defaulters → exports Excel (`overview`/`detailed`/`category_single`/`pending`/`pending_simple`) or queues category/student reminders.
6. **Student/Parent Views Fees & Downloads Receipt (App/Web):** Authenticated student/parent hits `/api/v1/fees/summary`, `/fees/installments`, `/payments`, and downloads `/payments/{payment}/receipt` (PDF).

---

## 7. Input & Output

### Key Inputs
- **Fee Category:** `name` (req, unique), `category_code` (opt, unique), `category_type`, `is_mandatory`, `is_recurring`, `recurrence_type`, `late_fee_percentage` (0–100), `reminder_days_before` (int ≥ 0), `escalation_days_after` (int ≥ 0).
- **Fee Structure:** `batch_id` (req, exists, unique), `payment_terms` (req, int 1–12), `components[]` (`fee_category_id`, `amount ≥ 0`).
- **Student Fee:** `student_id`, `fee_structure_id`, `fee_category_id`, `amount ≥ 0`, `due_date`, `academic_year`. Update adds `status` (`unpaid|paid|partial|overdue`), `paid_amount`, `concession_amount`.
- **Component Payment (`store`):** `student_id`, `total_amount` (0.01–999999.99), `payment_method` (`cash|online|upi|cheque|card`), `payment_date` (≤ today), `transaction_id`, `notes`, `components[student_fee_id][selected|amount]`.
- **Quick Payment:** `student_id`, `student_fee_id`, `amount ≥ 0.01`, `payment_method`, `payment_date`, `transaction_id`, `notes`.
- **Record Component Payment:** `components[][fee_category_id, amount ≥ 0.01]`, `payment_method`, `payment_date`, `transaction_id`, `notes`.
- **Payment Edit:** `amount ≥ 0.01`, `payment_method`, `payment_date`, `transaction_id`, `notes`, `edit_reason` (req, max 500), `components[][student_fee_id, amount ≥ 0.01]`.
- **Payment Revert:** `log_id` (exists `payment_edit_logs,id`), `revert_reason` (req, max 500).
- **Concession:** `student_fee_id`, `concession_amount ≥ 0.01`, `reason` (max 500).
- **Reminder Create:** `student_id`, `student_fee_id`, `fee_category_id`, `reminder_type` (`upcoming_due|overdue|escalation|final_notice`), `channel` (`email|sms|whatsapp|phone_call`), `scheduled_date` (≥ now), `status` (`pending|scheduled`), `message_content` (max 1000).

### Key Outputs
- **Web Views:** Blade templates under `admin.fee_categories.*`, `admin.fee_structures.*`, `admin.student-fees.*`, `admin.fee-category-analysis.*`, `admin.payments.*`, `admin.component-payments.*`, `admin.payment-edit.*`, `admin.payment-reminders.*`, `public.receipt*`, `student.fee_payment`.
- **PDF / HTML Receipts:** A5 portrait DomPDF download (`receipt-{receipt_number}.pdf`).
- **Excel / CSV Exports:**
  - `FeeCategoryAnalysisExport`: `overview` (19 cols), `detailed` (student × dynamic category matrix, landscape), `category_single` (14 cols), `pending` (17 cols), `pending_simple` (8 cols).
  - `PaymentActivityExport`: 5 cols (`Date`, `Action`, `User`, `Details`, `IP Address`).
  - Reminder CSV: 11 cols (`ID`, `Student Name`, `Enrollment Number`, `Fee Category`, `Reminder Type`, `Channel`, `Status`, `Scheduled Date`, `Sent Date`, `Overdue Amount`, `Message Content`).
- **Mobile API JSON (`ApiResponse` envelope `{success, data, error, meta}`):**
  - `fees/summary`: `{student_id, total_fee, paid_amount, concession_amount, pending_amount}`
  - `fees/installments`: array of `{id, category, amount, paid_amount, concession_amount, remaining_amount, due_date, status}`
  - `payments`: array of `{id, receipt_number, amount, payment_date, payment_method, payment_type, status}`
  - `staff/fees/monthly-totals`: `{month, payments_count, collected_total, fee_total, fee_paid_total, concession_total, outstanding_total}`

---

## 8. Validations & Error Handling

- All transactional mutations (`store`, `storeQuickPayment`, `recordComponentPayment`, `bulkStore`, `update`, `destroy`, `applyConcession`, `applyGenderBasedConcession`, `PaymentEditController::{update,revert}`, `StudentFeeController::generateForBatch`) wrap DB writes in `DB::beginTransaction()` / `commit()` / `rollBack()`.
- Sum parity checks:
  - `ComponentPaymentController::store`: rejects if `abs(total_amount - sum(components)) > 0.01`.
  - `PaymentEditController::update`: rejects if `abs(sum(components) - amount) > 0.05`.
- Ownership checks: `student_fee.student_id === student.id` on quick payment, payment store, concession; `payment.student_id === student.id` on receipts (web & API); `logEntry.payment_id === payment.id` on revert.
- Overpayment/over-concession guards block amounts exceeding `remaining_amount`.
- Dropout safeguards block sending reminders to dropout students and exclude them from analysis queries.
- All failures are logged with `Log::error` (and Spatie activity log on concession errors). API student receipt returns standardized `403`/`404` via `ApiResponse::fail()`.

---

## 9. Roles & Permissions (Exact Spatie Permissions/Roles)

| Surface / Route Group | Exact Middleware / Gate |
|---|---|
| Public receipts (`receipts/{receipt_number}(/pdf)`) | None (unauthenticated) |
| Web `component-payments/*`, `fee-categories/*`, `fee-structures/*`, `student-fees/*`, `payments/*`, `students/*/apply-concession`, `students/*/apply-auto-gender-concession` | `permission:manage financials` |
| Web `payment-reminders/*`, `payment-defaulters` | `permission:view backend` |
| Web `fee-category-analysis/*` | Outer admin auth group only (no specific `permission:` middleware on the prefix) |
| Web & Staff API `payments/{payment}/edit`, `payments/{payment}/update` | `permission:edit payments` (plus `Payment::canBeEdited()` check) |
| Web & Staff API `payments/{payment}/history` | `permission:view payment history` |
| Web & Staff API `payments/{payment}/revert` | `permission:revert payments` |
| Payment delete (`Payment::canBeDeleted()`) | `delete payments` (checked inside helper, not enforced in `ComponentPaymentController::destroy()`) |
| `check.payment.access` middleware (`CheckPaymentAccess`) | Any of `view financials`, `manage financials`, `view reports`, `manage settings` (aliased in `app/Http/Kernel.php:77`, currently unused on routes) |
| Staff API `fee-categories/*`, `fee-structures/*`, `student-fees/*`, `component-payments/*`, `fees/monthly-totals`, `payments/*`, concessions | `permission:manage financials` |
| Staff API `fee-category-analysis/*`, `payment-defaulters`, `payment-reminders/*`, `receipts/*`, `reports/my-payments/export` | `role:staff\|faculty\|super-admin\|admin\|college-admin` |
| Student / Parent API (`/api/v1/fees/*`, `/payments/*`, `/parent/*`) | Student/parent auth token (Sanctum) + ownership check against resolved `Student` |

---

## 10. Dependencies & Integrations

- **Internal Services:** `UnifiedIdentifierService` (receipt numbers & category codes), `AcademicYearService`, `StudentParentAlertService` (FCM push alerts), `ComponentPaymentService`, `ComponentPaymentReminderService`, `StaffFeesService`.
- **Database & Traits:** `HasAcademicYear` (on `FeeStructure`, `Payment`), custom global scope (on `StudentFee`), `WebhookEnabled` (on `FeeStructure`, `StudentFee`, `StudentConcession`, `Payment`), Spatie `LogsActivity` (on `FeeCategory`) and `activity()` helper.
- **PDF & Excel:** `Barryvdh\DomPDF\Facade\Pdf` (A5 receipts), `Maatwebsite\Excel\Facades\Excel` (`.xlsx` exports).
- **Queue:** `SendPaymentReminder` on queue `reminders` (`ShouldQueue`).
- **External Channels (Reminder Service):** Email (`Mail` facade), SMS, WhatsApp, Phone Call, Physical Notice — **note:** actual dispatch in `ComponentPaymentReminderService` is currently stubbed/log-only (see §13).
- **Outbound Webhooks:** `EloquentWebhookEvent` / `WebhookEnabled::fireWebhookEvent('created')`.

---

## 11. Database & Data Flow

### Core Tables
- `fee_categories` — master list of fee types (`name`, `description`, `category_code`, `category_type`, `is_mandatory`, `is_recurring`, `recurrence_type`, `late_fee_percentage`, `reminder_days_before`, `escalation_days_after`, `is_required`, `is_installment_allowed`, `display_order`, `status`).
- `fee_structures` — one per `batch_id` (`batch_id`, `total_amount`, `amount`, `payment_terms`).
- `fee_structure_fee_category` — pivot (`fee_structure_id`, `fee_category_id`, `amount`).
- `student_fees` — per-student, per-category, per-installment ledger (`student_id`, `fee_structure_id`, `fee_category_id`, `invoice_id` nullable, `academic_year`, `installment_number`, `total_installments`, `amount`, `original_amount`, `paid_amount`, `concession_amount`, `concession_notes`, `due_date`, `paid_date`, `status` enum `['unpaid','paid','partial','waived']`).
- `student_concessions` — concession audit (`student_id`, `student_fee_id`, `fee_category_id`, `concession_type`, `concession_value`, `concession_amount`, `percentage`, `status`, `notes`, `reason`, `requested_by`, `approved_by`, `approved_at`, `applied_by`, `applied_at`, `reversed_by`, `reversed_at`, `reversal_reason`).
- `payments` — payment headers (`student_id`, `invoice_id` nullable, `amount`, `payment_date`, `payment_method`, `payment_type` enum `['component','bulk','partial','full']`, `component_details` JSON, `transaction_id`, `receipt_number` unique, `academic_year`, `academic_year_id`, `notes`, `status`, `created_by`, `updated_by`).
- `component_payment_items` — line-item allocation (`payment_id`, `student_fee_id`, `amount_paid`, `notes`).
- `payment_edit_logs` — immutable audit log (`payment_id`, `user_id`, `action`, `old_values`, `new_values`, `changes_summary`, `changes`, `edit_reason`, `ip_address`, `user_agent`, `metadata`).
- `payment_reminders` — outbound reminder queue (`student_id`, `invoice_id` nullable, `student_fee_id`, `fee_category_id`, `reminder_type` enum, `status` enum `['pending','sent','failed','cancelled']`, `scheduled_date`, `sent_at`, `channel` enum, `recipient_details` JSON, `message_content`, `response_received`, `error_message`, `retry_count`, `last_retry_at`).
- `payment_reminder_templates` — customizable message templates.
- `payment_reminder_logs` — audit trail for reminder actions.
- `payment_defaulters` — defaulter tracking table (currently under-used; analysis queries `student_fees` directly).
- `fee_installments` — created by migration `2025_07_23_115851`, unused by current controllers/services.
- SQL View: `student_financial_summary`.

### Data Flow
`FeeCategory` + `FeeStructure` (pivot) → `StudentFee` (installments) → `StudentConcession` (reduces net due) + `Payment` → `ComponentPaymentItem` (updates `student_fees.paid_amount` & `status`) → `PaymentEditLog` (on create/update/revert) → `FeeCategoryAnalysis` / `PaymentReminder` → `PaymentReminderLog`.

---

## 12. Edge Cases

- **Missing Fee Components on Concession:** `applyConcession` auto-generates fee components from batch `FeeStructure` and aborts with a warning telling the user to retry.
- **Rounding Remainders in Installments:** Absorbed into the last installment (`$i === $paymentTerms`).
- **Academic Year Scope Leakage:** `StudentFee` global scope is bypassed in console and `api/*`, and manually bypassed in exports, public receipts, and `ComponentPaymentController::index`. Payments without `academic_year` match via fallback `student.batch.academic_year_id`.
- **Zero-Amount Component Rows on Edit:** `PaymentEditController::update` strips empty/zero rows before validating `min:1`.
- **Removed Component During Edit:** `PaymentEditController::update` unions old and new `student_fee_id`s so removed fees get their `paid_amount` decremented and status reset.
- **Dropout Students:** Excluded from analysis/exports/defaulters and blocked from individual reminders (`400`).
- **Public Receipt Access:** Unauthenticated, scoped strictly to `payment_type === 'component'`, returns `404` otherwise.
- **DomPDF Unavailable:** Falls back to inline HTML receipt view.
- **Payment Deletion Reversal:** `ComponentPaymentController::destroy` decrements `paid_amount` using `$item->amount` (works via `ComponentPaymentItem::getAmountAttribute()` accessor for `amount_paid`).
- **Duplicate `StudentParentAlertService` Calls:** Both `ComponentPaymentController::store` and `EnhancedPaymentReminders::handle` invoke alert methods twice in a row (duplicate push notifications).

---

## 13. Existing Functionality Verification (Checklist & Discrepancies/Gaps)

### Feature Checklist
- [x] Fee categories & batch fee structures CRUD
- [x] Batch installment generation (`generateForBatch`)
- [x] Multi-component payment recording, quick payment, bulk payment store
- [x] Manual & auto gender-based concessions
- [x] HTML & A5 PDF receipts (admin, student/parent API, public)
- [x] Payment edit, history, and revert with `PaymentEditLog`
- [x] Fee category analysis dashboard, category drill-down, critical defaulters, recovery tracking, 5-sheet Excel export
- [x] Payment reminder CRUD, manual send, queue job, cancel, reschedule, bulk action, CSV export, settings UI
- [x] Student/parent read-only fee summary, installments, payment history, PDF receipt APIs

### Verified Discrepancies, Bugs & Gaps
1. **Mass Assignment Drop on `FeeCategory`:** `FeeCategoryController` validates and passes `category_code`, `category_type`, `is_mandatory`, `is_recurring`, `recurrence_type`, `late_fee_percentage`, `reminder_days_before`, `escalation_days_after`, but **none of them are in `FeeCategory::$fillable`** — silently discarded on create/update.
2. **Broken `Admin\PaymentController::store` → `ComponentPaymentService::processPayment` Contract:** Controller passes `['student_fee_id', 'amount']` per component, while `processPayment()` reads `$component['fee_category_id']` (undefined array key). (`Admin\PaymentController::store` is also not currently wired in `routes/web.php`.)
3. **Broken `StaffFeesService` Column Names:**
   - `listPayments()` / `monthlyTotals()` query `payments.payment_mode`, whereas the table/model uses `payment_method`.
   - `monthlyTotals()` sums `student_fees.total_amount`, whereas the table/model uses `amount`.
4. **Broken `StaffComponentPaymentController` Calls:**
   - `exportMyPayments()` filters `where('received_by', ...)` (column is `created_by`).
   - `show()` eager-loads `feeCategory` on `Payment` (no direct `feeCategory()` relationship exists).
5. **Staff API Returning Blade/Redirects:** `StaffFeeStructureController` (including `analysisShow($request, $feeCategory)` passing a `FeeCategory` model where `show($request, $id)` expects an int!), `StaffComponentPaymentController`, and `StaffPaymentReminderController` delegate many endpoints directly to web controllers returning Blade views or redirects instead of `ApiResponse` JSON.
6. **Reminder Delivery Stubbed / Broken:**
   - `ComponentPaymentReminderService::sendReminder()` expects an array (`$result['success']`) from `sendEmailReminder()`, which returns `bool` — guaranteed error on email send.
   - `sendEmailReminder()` (`Mail::to` commented out), `sendSMSReminder()`, `sendWhatsAppReminder()`, `schedulePhoneCall()`, and `generatePhysicalNotice()` are all log-only stubs.
   - `PaymentReminderTemplate` and `PaymentReminderLog` are referenced in `ComponentPaymentReminderService` **without `use` imports** (namespace resolution error).
   - `performHealthCheck()` returns hardcoded `'active'` statuses and `pending_jobs: 0`.
   - `updateDefaulters()` writes `type`, `message`, `priority`, `created_by` to `PaymentReminder` (fillable uses `reminder_type`, `message_content`).
7. **Broken Scheduled Command (`EnhancedPaymentReminders`):**
   - Calls `$this->reminderService->scheduleReminder(...)` — **method does not exist** on `ComponentPaymentReminderService`.
   - Scheduled with `--fee-type=urgent`, which filters `fee_categories.name LIKE '%urgent%'` instead of urgency.
   - Checks `$student->phone` instead of `student_mobile` / `father_mobile`.
   - Calls `StudentParentAlertService::feeDue()` **twice** consecutively.
8. **Duplicate Push Alert:** `ComponentPaymentController::store` calls `StudentParentAlertService::paymentRecorded()` **twice** consecutively.
9. **Missing Controller Methods for Registered Routes:**
   - `ComponentPaymentController`: `export`, `bulkAction`
   - `PaymentReminderController`: `bulkSend`, `bulkCancel`, `bulkReschedule`, `summaryReport`, `analytics`
10. **Missing Imports in `ComponentPaymentAnalyticsService`:** Uses `DB`, `Carbon`, `FeeCategory`, `StudentFee`, `ComponentPaymentItem` without `use` imports.
11. **Status Enum Mismatches:**
    - `payment_reminders.status` migration enum is `['pending','sent','failed','cancelled']`, yet controllers/services write `'scheduled'`, `'queued'`, and `'processing'`.
    - `student_fees.status` migration enum is `['unpaid','paid','partial','waived']`, yet `StudentFeeController::update` accepts `'overdue'` and `PaymentEditController::updateStudentFeeStatus()` writes `'pending'`.
12. **Unimplemented / Legacy Artifacts:**
    - `finance:health-check` still calls legacy `Admin\InvoiceController::checkFinancialHealth()`.
    - `payment_defaulters` table and `fee_installments` table are not actively populated by the current controllers.
    - `ComponentPaymentController::destroy` does not enforce `Payment::canBeDeleted()` / `delete payments` permission.
    - `ComponentPaymentController::storeQuickPayment` bypasses `UnifiedIdentifierService::generateReceiptNumber()` (race condition risk on concurrent daily count).
    - `PaymentEditController::revertComponentItems` does not refresh removed component `student_fee_id`s from `$currentComponents`.
    - `routes/web.php` registers duplicate `GET fee-category-analysis/{feeCategory}` route (lines 282 & 285), and `fee-category-analysis/*` lacks `permission:manage financials`.
13. **`PaymentHelper` & `AppServiceProvider` Bugs:**
    - **Inverted `diffInDays` sign:** Both `getAveragePaymentDelay()` and `getPaymentBehaviorInsights()` compute `Carbon::parse($payment->payment_date)->diffInDays(Carbon::parse($item->studentFee->due_date), false)`, which is **positive for early payments** and **negative for late payments** — counting early payments as late and vice versa.
    - **Collection efficiency mismatch:** `getCollectionEfficiency()` compares `student_fees` filtered by `due_date` against `payments` filtered by `payment_date` (different cohorts).
    - **Broken Blade directives:** `AppServiceProvider` registers `@paymentPriority`, `@lateFee`, `@nextReminderDate`, and `@collectionEfficiency` with 2 PHP callback parameters instead of a single `$expression` string, and `@collectionEfficiency` reads `$efficiency['efficiency_percentage']` instead of `$efficiency['percentages']['efficiency_percentage']`.
    - **Missing methods expected by tests:** `tests/Feature/PaymentReminderSystemTest.php` calls 8 methods that no longer exist on `PaymentHelper` (`generateReminderMessage`, `getPaymentPerformanceScore`, `getDashboardStats`, `getFeeTypeStats`, `categorizeDefaulter`, `generateCSVHeaders`, `formatCSVRow`, `generatePaymentForecast`).
    - `getTotalDefaultersCount()` is dead private code; `Collection` import is unused.
14. **`PaymentObserver` Side-Effects & Sync Dispatch:** `PaymentObserver::created()` fires `WhatsAppService::sendPaymentReminder()` **synchronously** inside the model `created` event (no queue/`afterCommit`), maps payment date to the `due_date` template field, and swallows all exceptions via `Log::error`.
15. **`CheckPaymentAccess` Unused & Web-Only:** Registered as `check.payment.access` in `app/Http/Kernel.php:77` (not applied to any route); redirects unauthenticated users to `route('login')` rather than returning JSON on API calls.
16. **`CleanupPaymentReminders` & `config/payment_reminders.php` Drift:**
    - `reminders:cleanup` is unscheduled, deletes non-`pending` records by `created_at` (not `sent_at`/`scheduled_date`), and does not validate `--days` as a positive integer.
    - `ComponentPaymentReminderService::setupComponentReminderSchedule()` ignores `config/payment_reminders.php` (`schedule.before_due_days`, `after_due_days`, `escalation_days=30`, `final_notice_days=45`, `suspension_warning_days=60`, `send_on_weekends`, `skip_holidays`) and hardcodes its own offsets (`3`, `1`, `7`, `15`, `30`). `routes/console.php` also hardcodes `10:00` instead of `daily_reminder_time` (`'09:00'`).
