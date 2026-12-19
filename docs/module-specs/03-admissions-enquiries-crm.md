# Module 03: Admissions, Enquiries & CRM — Micro-Level Functional Specification

> **Repository:** UVCHM College ERP (Laravel 11)  
> **Scope:** Public Enquiry Capture, Enquiries CRM, Bulk Import/Export, Lead Distribution, Follow-Ups & Follow-Up Calendar, Visitors Log, Admissions Lifecycle & Conversion, Admissions & Referral Reports, Commission Payouts, Staff Call Sync & Recordings, and DB-Locked ID Sequences.  
> **Source Basis:** Verified directly against routes, controllers, services, models, imports/exports, console commands, and migrations in the repository.

---

## 1. Module Overview

Module 03 manages the full pre-enrollment and admission-conversion funnel for UVCHM, together with front-desk visitor tracking, referral commission payouts, and staff mobile call-log/recording CRM integration.

It spans both the **Admin Web Portal** (`/enquire`, `/admin/*`) and the **Staff Mobile API v1** (`/api/v1/staff/*`), backed by shared domain models (`Enquiry`, `Admission`, `FollowUp`, `Visitor`, `IdSequence`, `CallLog`, `CallLogLink`, `CallRecording`) and services (`EnquiryService`, `AdmissionService`, `LeadDistributionService`, `EnrollmentService`, `UnifiedIdentifierService`, `CallSyncService`, `CallRecordingService`, `CallStats`).

### Sub-Domains
1. **Public Enquiry Capture** — unauthenticated web form (`/enquire`) with automatic counselor round-robin assignment.
2. **Enquiries CRM** — searchable/filterable lead pipeline with faceted counts, KPI summary cards, inline quick-update, entrance test & kit tracking, agreed fee, duplicate mobile detection, bulk operations, CSV/Excel import & export, and Facebook/Social Media leads view.
3. **Follow-Ups & Calendar** — polymorphic activity/follow-up timeline (`Enquiry` / `Admission`) and FullCalendar-compatible follow-up schedule with overdue/today/upcoming indicators.
4. **Visitors Log** — front-desk check-in/check-out register.
5. **Admissions Lifecycle** — conversion from enquiry to admission, approve/reject workflow, optional student creation with sequence-generated enrollment number.
6. **Admissions & Referral Reporting** — funnel/source conversion analytics, referral eligibility (`>= 30%` fee paid), CSV export, and commission payout (including automatic `Fee Discount` concession application).
7. **Staff Call Sync & Recordings CRM** — caller directory matching (8-digit phone suffix), idempotent call log sync (`user_id` + `external_ref`), auto-completing due enquiry follow-ups, missed-call notifications, call KPIs, R2-backed recording upload & 60s signed playback URLs, and daily 6-month retention purge.

---

## 2. Features & Sub-Features

| Sub-Domain | Feature | Web | Staff API v1 |
|---|---|---:|---:|
| Public Enquiries | Public enquiry form & submission (`/enquire`) | Yes | No |
| Public Enquiries | Success confirmation page (`/enquiry-success`) | Yes | No |
| Enquiries CRM | Paginated list, search, multi-facet filters & sorting | Yes | Partial (no facets/sort) |
| Enquiries CRM | Status KPI counts & test/discount/kit metrics | Yes | No |
| Enquiries CRM | Create / View / Edit / Delete enquiry | Yes | Yes |
| Enquiries CRM | Live duplicate mobile check (enquiries + students) | Yes | Yes |
| Enquiries CRM | AJAX quick-search (max 10 web / 15 API) | Yes | Yes |
| Enquiries CRM | Inline quick-update (status, counselor, follow-up, source, test, fee, kit) | Yes | Yes |
| Enquiries CRM | Bulk assign, bulk update, bulk delete | Yes | Yes |
| Enquiries CRM | Bulk CSV/XLSX/XLS import with duplicate detection & sample download | Yes | Yes (delegates to web) |
| Enquiries CRM | Filtered CSV export & selected-IDs CSV export | Yes | Yes (delegates to web) |
| Enquiries CRM | Facebook / Social Media leads filtered view | Yes | Yes |
| Follow-Ups | Add follow-up note with optional outcome & next follow-up date | Yes | Yes |
| Follow-Ups | Unified timeline (follow-ups + Spatie activity log) | Yes | Partial (follow-ups only) |
| Follow-Ups | Follow-up calendar JSON feed (overdue/today/upcoming) | Yes | Yes |
| Follow-Ups | Follow-up calendar drag/date update | Yes (`UnifiedCalendarController`) | Yes (`StaffCalendarProfileController`) |
| Visitors | Full CRUD visitor check-in/check-out register | Yes | Yes |
| Admissions | Filtered list, status counters (web), detail view | Yes | Yes |
| Admissions | Create admission prefilled from enquiry (`convert`) | Yes | Prefill JSON only |
| Admissions | Approve / Reject / Finalize & Approve admission | Yes | Yes |
| Admissions | Optional student creation on approval | Yes | Yes |
| Admissions | Add follow-up note to admission | Yes | Yes |
| Reports | Admissions funnel & source breakdown report | Yes | No |
| Reports | Referral report, source/referral share, CSV export | Yes | Partial (paginated list) |
| Reports | Mark referral commission paid (single & bulk) | Yes | Yes (delegates to web) |
| Calls CRM | Visible match keys & caller directory | No | Yes |
| Calls CRM | Batch call log sync (`calls: max 200`) | No | Yes |
| Calls CRM | Call log list (cursor-paginated API / paginated web) & KPI stats | Yes | Yes |
| Calls CRM | Student-specific & Enquiry-specific call histories | No | Yes |
| Calls CRM | Attach call note (creates `FollowUp`) | No | Yes |
| Calls CRM | Soft-delete call log with reason | No | Yes |
| Calls CRM | Upload call recording to R2 (feature-flagged) | No | Yes |
| Calls CRM | Signed 60s playback URL (audit-logged) | Yes | Yes |
| Calls CRM | Toggle per-user `call_sync_enabled` | Yes (`UserController`) | No |
| Calls CRM | Automated 6-month recording purge (`calls:purge-recordings`) | Console | N/A |

---

## 3. Functional Logic (Routes, Controllers & Services)

### 3.1 Public Routes (`routes/web.php`)
- `GET /enquire` → `enquiry.public.create` → `PublicEnquiryController::create()` (renders `admission_form` with sorted courses).
- `POST /enquire` → `enquiry.public.store` → `PublicEnquiryController::store(Request, LeadDistributionService)`: validates fields, assigns counselor via `getNextCounselorId() ?? optional(Auth::user())->id`, sets `status = 'New'`, redirects to `enquiry.success`.
- `GET /enquiry-success` → `enquiry.success` → closure returning `view('public.enquiry_success')`.
- **Unrouted controller:** `App\Http\Controllers\Admin\PublicEnquiryController` exists with `create()` / `store(Request)` (adds `NotificationService` alerts for new & referral enquiries), but is **not registered** in `routes/web.php`.

### 3.2 Admin Web Routes (`routes/web.php`, prefix `/admin`, name `admin.*`, middleware `auth`, `permission:view backend`)

**Follow-Up Calendar (no extra permission beyond `view backend`):**
- `GET /admin/follow-up-calendar` → `admin.follow-ups.calendar` → `Admin\FollowUpCalendarController::index()`
  - AJAX: returns FullCalendar event array (`id`, `title`, `start`, `url`, `backgroundColor`, `borderColor`, `textColor`, `allDay`, `extendedProps`). Default range: `-1 month` to `+2 months`.
  - HTML: loads up to 500 non-Admitted enquiries with `next_follow_up_date`, renders `admin.calendar.index` (fallback `calendar.index`).
- `POST /admin/follow-up-calendar/update` → `admin.follow-ups.update` → `UnifiedCalendarController::updateDate()` (outside this module's controller list).

**Enquiries, Visitors & Admissions (middleware `permission:manage admissions`):**
- `GET /admin/enquiries/check-mobile` → `Admin\EnquiryController::checkMobile()`
- `GET /admin/enquiries/facebook-leads` → `Admin\EnquiryController::facebookLeads()` (forces `source = 'Social Media'`, flashes `is_facebook_view`, delegates to `index()`).
- `GET /admin/enquiries/ajax-search` → `Admin\EnquiryController::ajaxSearch()` (query param `query`, limit 10, role-scoped).
- `GET /admin/enquiries/export` → `Admin\EnquiryController::export()` (sets `_skip_default_filter = true`, downloads CSV via `EnquiriesExport`).
- `GET /admin/enquiries/export-selected` → `Admin\EnquiryController::exportSelected()` (validates `ids[]`, checks ownership for non-admins, downloads CSV).
- `GET /admin/enquiries/import/sample` → `Admin\EnquiryController::downloadSample()` (returns hardcoded CSV template).
- `POST /admin/enquiries/bulk-assign` → `Admin\EnquiryController::bulkAssign()` (`ids[]`, `target_user_id`).
- `POST /admin/enquiries/bulk-delete` → `Admin\EnquiryController::bulkDelete()` (`ids[]`).
- `POST /admin/enquiries/bulk-update` → `Admin\EnquiryController::bulkUpdate()` (`ids[]`, `field` in `status|next_follow_up_date|source`, `value`).
- `POST /admin/enquiries/import` → `Admin\EnquiryController::import()` (`file`, optional `assigned_to_user_id`, `default_source`). Uses `EnquiriesImport`.
- `Route::resource('enquiries', EnquiryController::class)`: `index`, `create`, `store`, `show`, `edit`, `update`, `destroy`.
  - `index()` computes `getStats()`, `getFacetCounts()`, sorts via allow-listed fields (with left-joins for `course_name` and `counselor_name`), paginates (`10|25|50|100`, default `25`), caches `courses_list`, `active_counselors`, `enquiry_sources` for 10 min.
  - `store()` checks duplicate mobile (enquiries + students), resolves assignee (`assigned_to_user_id` → `getNextCounselorId()` → `Auth::id()`), coerces `include_uniform`/`include_books` via `$request->has()`.
  - `show()` / `edit()` load `followUps.user` + Spatie `Activity` records for both `Enquiry` and its `FollowUp` IDs, merged into descending `$timeline`.
- `GET /admin/enquiries/{enquiry}/convert` → `Admin\EnquiryController::convertToAdmission()` (blocks if `status === 'Admitted'`, redirects to `admin.admissions.create`).
- `POST /admin/enquiries/{enquiry}/quick-update` → `Admin\EnquiryController::quickUpdate()` (updates single allow-listed field, returns refreshed `stats`).
- `POST /admin/enquiries/{enquiry}/follow-ups` → `Admin\EnquiryController::addFollowUp()` (uses `$enquiry->followUps()->create(...)` — properly polymorphic).
- `Route::resource('visitors', VisitorController::class)` (`index`, `create`, `store`, `edit`, `update`, `destroy` — no `show` method implemented).
- `GET /admin/admissions` → `Admin\AdmissionController::index()` (filters by active academic year if column exists, `course_id`, `status`, `search`; computes status counts).
- `GET /admin/admissions/create/{enquiry}` → `Admin\AdmissionController::create(Enquiry)`
- `GET /admin/admissions/{admission}` → `Admin\AdmissionController::show(Admission)`
- `POST /admin/admissions/{admission}/approve` → `Admin\AdmissionController::approve()`
- `POST /admin/admissions/{admission}/reject` → `Admin\AdmissionController::reject()`
- `POST /admin/admissions/{admission}/follow-ups` → `Admin\AdmissionController::addFollowUp()`
- `POST /admin/admissions/finalize` → `Admin\AdmissionController::finalizeAndApprove()` (validates `admission_id`, delegates to `approve()`).
  - Note: `AdmissionController` also defines `store()`, `edit()`, `update()`, `destroy()`, none of which are registered in `routes/web.php`.

**Reports (in reports permission group):**
- `GET /admin/reports/admissions` → `Admin\AdmissionReportController::index()` (default last 90 days; computes enquiry/admission counts, conversion/approval rates, source breakdown, funnel data).
- `GET /admin/reports/referrals` → `Admin\ReferralReportController::index()` (HTML view, AJAX JSON, or `?export=excel` CSV stream).
- `POST /admin/reports/referrals/{student}/mark-commission-paid` (`where student numeric`) → `Admin\ReferralReportController::markCommissionPaid()`
- `POST /admin/reports/referrals/bulk-pay` → `Admin\ReferralReportController::bulkMarkCommissionPaid()`

**Calls & Call Sync Toggle (inside `permission:manage settings` group in `routes/web.php` lines 817–843):**
- `POST /admin/users/{user}/toggle-call-sync` (`permission:manage users`) → `UserController::toggleCallSync()` (flips `users.call_sync_enabled`, default `true`).
- `GET /admin/calls` (`role:super-admin|admin|college-admin|staff`) → `Admin\CallWebController::index()` (defaults to `range=7d`, paginates 30/page, groups calls by `Asia/Kolkata` date).
- `GET /admin/calls/{call}/recording` (`role:super-admin|admin|college-admin|staff`) → `Admin\CallWebController::recording()` (calls `CallRecordingService::signedPlaybackUrl()`).
- **Note:** All 3 routes above are **registered twice verbatim** in `routes/web.php` (lines 831–842).

### 3.3 Staff API v1 Routes (`routes/api_v1_staff.php`)

**Role-gated (`role:staff|faculty|super-admin|admin|college-admin`):**
- `GET /api/v1/staff/follow-up-calendar` → `StaffFollowUpCalendarController::index()` (returns JSON events with `is_overdue`, `is_today`).
- `POST /api/v1/staff/follow-up-calendar/update` → `StaffCalendarProfileController::updateFollowUpDate()` (outside this module's controller list).
- `GET /api/v1/staff/calls/numbers` → `StaffCallController::numbers()` → `CallSyncService::visibleMatchKeys()`
- `GET /api/v1/staff/calls/caller-directory` → `StaffCallController::callerDirectory()` → `CallSyncService::callerDirectory()`
- `POST /api/v1/staff/calls/sync` → `StaffCallController::sync(SyncCallsRequest)` → `CallSyncService::sync()`
- `GET /api/v1/staff/calls` → `StaffCallController::index()` (cursor-paginated, `per_page` 1–50, `CallStats::applyFilters()`)
- `GET /api/v1/staff/calls/stats` → `StaffCallController::stats()` → `CallStats::kpis()`
- `POST /api/v1/staff/calls/recordings` → `StaffCallController::uploadRecording(UploadCallRecordingRequest)` → `CallRecordingService::upload()`
- `GET /api/v1/staff/calls/{call}/recording` → `StaffCallController::recording()` → `CallRecordingService::signedPlaybackUrl()`
- `POST /api/v1/staff/calls/{call}/note` → `StaffCallController::addNote()`
- `GET /api/v1/staff/students/{student}/calls` → `StaffCallController::studentCalls()` (latest 100)
- `GET /api/v1/staff/enquiries/{enquiry}/calls` → `StaffCallController::enquiryCalls()` (latest 100)

**Admin Role-gated (`role:super-admin|admin|college-admin`):**
- `DELETE /api/v1/staff/calls/{call}` → `StaffCallController::destroy()` (requires `reason`, records `deleted_reason` + `deleted_by`, soft deletes).

**Admissions Permission-gated (`permission:manage admissions`):**
- `GET /api/v1/staff/admissions` → `StaffAdmissionController::index()` → `AdmissionService::list()`
- `POST /api/v1/staff/admissions/finalize` → `StaffAdmissionController::finalizeAndApprove()`
- `GET /api/v1/staff/admissions/{admission}` → `StaffAdmissionController::show()`
- `POST /api/v1/staff/admissions/{admission}/approve` → `StaffAdmissionController::approve()` → `AdmissionService::approve()`
- `POST /api/v1/staff/admissions/{admission}/reject` → `StaffAdmissionController::reject()` → `AdmissionService::reject()`
- `POST /api/v1/staff/admissions/{admission}/follow-ups` → `StaffAdmissionController::addFollowUp()` → `AdmissionService::addFollowUp()`
- `GET /api/v1/staff/enquiries` → `StaffEnquiryController::index()` → `EnquiryService::list()`
- `POST /api/v1/staff/enquiries` → `StaffEnquiryController::store()` → `EnquiryService::create()`
- `GET /api/v1/staff/enquiries/ajax-search` → `StaffEnquiryController::ajaxSearch()` → `EnquiryService::ajaxSearch()`
- `POST /api/v1/staff/enquiries/bulk-assign` → `StaffEnquiryController::bulkAssign()` (note: uses `assigned_to_user_id`, whereas web uses `target_user_id`)
- `POST /api/v1/staff/enquiries/bulk-delete` → `StaffEnquiryController::bulkDelete()`
- `POST /api/v1/staff/enquiries/bulk-update` → `StaffEnquiryController::bulkUpdate()` (note: takes `status` & `source` directly, whereas web takes `field` & `value`)
- `GET /api/v1/staff/enquiries/check-mobile` → `StaffEnquiryController::checkMobile()` → `EnquiryService::checkDuplicateMobile()`
- `GET /api/v1/staff/enquiries/export` → delegates to `Admin\EnquiryController::export()`
- `GET /api/v1/staff/enquiries/export-selected` → delegates to `Admin\EnquiryController::exportSelected()`
- `GET /api/v1/staff/enquiries/facebook-leads` → `StaffEnquiryController::facebookLeads()` (filters `source = 'Facebook'`, **differs** from web `'Social Media'`)
- `POST /api/v1/staff/enquiries/import` → delegates to `Admin\EnquiryController::import()`
- `GET /api/v1/staff/enquiries/import/sample` → delegates to `Admin\EnquiryController::downloadSample()`
- `GET/PUT/PATCH/DELETE /api/v1/staff/enquiries/{enquiry}` → `show()`, `update()`, `destroy()`
- `GET /api/v1/staff/enquiries/{enquiry}/convert` → `convertToAdmission()` (returns `enquiry` + `prefill` JSON)
- `POST /api/v1/staff/enquiries/{enquiry}/follow-ups` → `addFollowUp()` → `EnquiryService::addFollowUp()`
- `POST /api/v1/staff/enquiries/{enquiry}/quick-update` → `quickUpdate()` → `EnquiryService::quickUpdate()`
- `GET/POST /api/v1/staff/visitors`, `GET/PUT/PATCH/DELETE /api/v1/staff/visitors/{visitor}` → `StaffVisitorController`

**Reports Permission-gated (`permission:manage reports`):**
- `GET /api/v1/staff/reports/referrals` → `StaffReferralReportController::index()` (students with non-empty `referral_name`, optional `paid` boolean filter)
- `POST /api/v1/staff/reports/referrals/bulk-pay` → delegates to `Admin\ReferralReportController::bulkMarkCommissionPaid()`
- `POST /api/v1/staff/reports/referrals/{student}/mark-commission-paid` → delegates to `Admin\ReferralReportController::markCommissionPaid()`

### 3.4 Scheduled Command (`routes/console.php`)
- `calls:purge-recordings` (`App\Console\Commands\PurgeExpiredCallRecordings`) runs **daily at 02:30 `Asia/Kolkata`**, calling `CallRecordingService::purgeExpired()`.

---

## 4. Business Logic

### 4.1 Lead Distribution (`LeadDistributionService`)
- `getNextUserForRole(array $roles, string $settingKey): ?int`:
  1. Loads all active users (`status = 'active'`) having any role in `$roles`, ordered ascending by `users.id`.
  2. Returns `null` if no active users match.
  3. Reads last assigned user ID from `settings` table (`Setting::where('key', $settingKey)->value('value')`).
  4. Selects first user if no previous ID, previous user is no longer in list, or previous user is the last element; otherwise selects `$users[$lastIndex + 1]`.
  5. Persists new ID via `Setting::updateOrCreate(['key' => $settingKey], ['value' => $nextUser->id])`.
- `getNextCounselorId()` uses roles `['counselor', 'Counselor']` and key `last_assigned_counselor_id` (used by `PublicEnquiryController::store`, `Admin\EnquiryController::store`, `EnquiryService::create`).
- `getNextCollegeAdminId()` uses roles `['college-admin', 'College-admin']` and key `last_assigned_college_admin_id` (used by `EnquiriesImport`).
- **Concurrency note:** There is no DB lock/transaction around reading and updating `last_assigned_*` in `settings`, so simultaneous submissions can assign the same user twice.

### 4.2 Duplicate Mobile Detection
- Implemented in 4 places (`Admin\EnquiryController::store`, `Admin\EnquiryController::checkMobile`, `EnquiryService::checkDuplicateMobile`, `EnquiriesImport::model`).
- Strips non-digits (`preg_replace('/[^0-9]/', '', $phone)`).
- Uses last **10 digits** as `LIKE "%{$suffix}"` search suffix (or full string if `< 10` digits).
- Checks `students.student_mobile`, `students.father_mobile`, and `enquiries.phone_number`.
- `checkMobile` supports `?id=` to exclude the currently edited enquiry.

### 4.3 Enquiry Status Progression & Default Visibility
- Allowed `enquiries.status` values: `'New'`, `'Contacted'`, `'Interested'`, `'Not Interested'`, `'Admitted'`, `'Follow-up'`, `'Interested Next Year'`, `'Next Entrance Exam'`.
- Default list view hides `'Not Interested'` unless the user explicitly filters by `status`, enters a `search` term, or sets `_skip_default_filter=true` (used by `export()`).
- Setting `next_follow_up_date`:
  - `Admin\EnquiryController::quickUpdate()` & `EnquiryService::quickUpdate()` advance `New` → `Contacted`.
  - `Admin\EnquiryController::addFollowUp()` & `bulkUpdate()` advance `New` → `Contacted` while explicitly preserving `Interested`, `Follow-up`, `Interested Next Year`, `Admitted`, `Next Entrance Exam`.

### 4.4 Bulk Enquiry Import (`EnquiriesImport`)
- Implements `ToModel`, `WithHeadingRow`.
- Header aliases:
  - Phone: `mobile_number` | `phone` | `mobile` (min 6 digits after stripping non-numeric; rows with `< 6` skipped).
  - Name: `name` | `student_name` | `student` (required).
  - Source: `source` | `lead_source` | `enquiry_source` | `source_of_enquiry` → fallback `$defaultSource` → fallback `'Bulk Import'`.
- Skips duplicates matching existing `Student` (`student_mobile`/`father_mobile`) or `Enquiry` (`phone_number`) using last 10 digits, recording `{name, phone, reason}` in `$duplicates`.
- Course matching: exact `courses.name` first, then `LIKE '%name%'`.
- Assignee priority: (1) manual `$assignedTo`, (2) `LeadDistributionService::getNextCollegeAdminId()`, (3) `Auth::id()`.
- Forces `status = 'New'` and leaves `next_follow_up_date = null`.

### 4.5 Enquiry-to-Admission Conversion & Approval
- `convertToAdmission` checks ownership (web) and prevents converting enquiries with `status === 'Admitted'`.
- `Admin\AdmissionController::store()` (unrouted) wraps creation of `Admission` (`status = 'pending'`) and `Enquiry::update(['status' => 'converted'])` in a DB transaction.
- `approve()` / `AdmissionService::approve()`:
  - Requires `status === 'pending'`; otherwise throws/returns error.
  - Inside `DB::transaction`: updates `status` to `'approved'`, optionally calls `createStudentFromAdmission()`, and attempts to log a `FollowUp`.
  - `finalizeAndApprove()` simply finds the admission by `admission_id` and delegates to `approve()`.
- `reject()` / `AdmissionService::reject()`:
  - Requires `status === 'pending'` and `rejection_reason`.
  - Inside `DB::transaction`: sets `status = 'rejected'`, `rejected_at`, `rejected_by`, `rejection_reason`, and attempts to log a `FollowUp`.

### 4.6 ID Sequence Generation (`IdSequence`, `EnrollmentService`, `UnifiedIdentifierService`)
- `EnrollmentService::generateForCourse(Course)` / `generateForBatch(Batch)` delegate to `UnifiedIdentifierService::generateEnrollmentNumber(Course, ?Batch)`.
- Format: `UV-{CoursePrefix}-{YY}{SEQ}` (3-digit zero-padded sequence, e.g., `UV-ADHM-26047`).
  - `CoursePrefix`: `$course->enrollment_prefix ?? strtoupper(substr($course->name, 0, 4))`.
  - `YY`: 2-digit start year from `$batch->academicYear->start_date`, fallback `date('y')`.
- `UnifiedIdentifierService::getNextSequence($entityType, $prefix, $padLength = 3)`:
  - Wraps in `DB::transaction()`.
  - Uses `IdSequence::lockForUpdate()->firstOrCreate(['entity_type' => $entityType, 'prefix' => $prefix], ['last_number' => 0])`.
  - Increments `last_number` by 1, saves, left-pads with `'0'`, returns `$prefix.$numberString`.
- `id_sequences` enforces a unique composite index on `['entity_type', 'prefix']`.

### 4.7 Referral Eligibility & Commission Payouts (`ReferralReportController`)
- Queries `Student::allYears()` (unscoped across academic years) and computes per student:
  - `finalTotal = totalAmount - concession`
  - `remaining = finalTotal - paid`
  - `percentagePaid = finalTotal > 0 ? round(($paid / $finalTotal) * 100, 1) : 0`
  - `isEligible = percentagePaid >= 30`
- Single payout (`markCommissionPaid`):
  - Saves `referral_commission_paid_at`, `referral_commission_amount`, `referral_payment_mode`, `referral_payment_remarks`.
  - When `payment_mode === 'Fee Discount'`, looks up referrer by exact `Student::allYears()->where('name', $student->referral_name)->first()`, locates latest `unpaid`/`partial` `StudentFee` (fallback: any latest fee record), applies concession via `$feeRecord->applyConcession()`, and inserts a `student_concessions` row via raw `DB::table('student_concessions')->insert(...)` (bypassing model `boot()`).
- Bulk payout (`bulkMarkCommissionPaid`):
  - Pays only rows where `referral_commission_paid_at IS NULL` and `referral_name IS NOT NULL`.
  - Hardcodes `$defaultAmount = 1000` (does not apply `Fee Discount` concession logic).

### 4.8 Call Matching, Sync & Linking (`CallSyncService`)
- `phoneKey(?string $raw)`: strips non-digits; returns `null` if `< 6` digits; returns **last 8 digits** if `>= 8` digits, else full digits.
- `callerDirectory(User $staff)`: maps `phoneKey` → display label in priority order (first match wins):
  1. Active `Student` (`student_mobile`, `father_mobile`) → `student->name`
  2. Active `ParentContact` (`primary_phone`) → `"{contact_name} ({student_name})"` or `contact_name`
  3. Non-Admitted `Enquiry` (`phone_number`) → `"Enquiry: {student_name}"`
- `sync(User $staff, array $calls, ?string $deviceId)`:
  - Loads all `Student` rows, active `ParentContact` rows, and all `Enquiry` rows into memory.
  - For each call: skips if `phoneKey` is `null` or `resolveLinks()` returns empty (unmatched calls are not stored).
  - **Enquiry time-window guard:** skips linking an `Enquiry` if `started_at < enquiry->created_at - 30 days`.
  - Computes `phone_last4` (last 4 digits) and `phone_hash` (`ParentContact::phoneHash($digits) ?? hash('sha256', $key)`).
  - **Idempotency:** inside `DB::transaction`, checks `CallLog::withTrashed()->where('user_id', $staff->id)->where('external_ref', $externalRef)->first()`. If already present (even soft-deleted), skips creation and side effects.
  - Creates `CallLog` + one `CallLogLink` per matched entity (`Student`, `ParentContact`, `Enquiry`).
  - **Auto-complete follow-up:** if `duration > 0` and any link is `Enquiry::class`, sets `next_follow_up_date = null` for linked enquiries where `next_follow_up_date <= today (Asia/Kolkata)`.
  - **Missed-call alert:** if `direction === 'incoming' && duration === 0 && started_at >= now()->subHours(24)`:
    - Notifies the syncing staff user (`missed_call`, channel `'calls'`) unless `alerted_on_device` is `true`.
    - Notifies distinct `mentor_id`s of linked students (excluding the syncing staff user).
  - Updates `users.last_call_sync_at = now()`.

### 4.9 Call Stats & KPIs (`CallStats`)
- `dateRangeBounds()` parses `from`/`to` or `range` (`today`, `yesterday`, `7d`, `30d`, `all`) in `Asia/Kolkata`, converted to UTC bounds.
- Status filters: `outgoing`, `incoming`, `answered` (`duration_seconds > 0`), `missed` (`incoming` + `duration_seconds = 0`), `no_answer` (`outgoing` + `duration_seconds = 0`).
- `answerRate(answeredOutgoing, outgoing)`: `null` if `outgoing <= 0`, else `round((answeredOutgoing / outgoing) * 100)`.
- `kpis()` returns `total`, `outgoing`, `incoming`, `answered`, `missed`, `no_answer`, `answer_rate`, `total_duration_seconds`.

### 4.10 Call Recording Upload, Playback & Retention (`CallRecordingService`)
- Feature flag: `Setting::get('call_recording_upload_enabled', false)` (boolean). Upload throws `InvalidArgumentException` when disabled.
- Filename contract: `call_<external_ref>__<original_name>` (parsed via `parseFilename()`).
- Requires an existing non-deleted `CallLog` owned by `$staff->id` with matching `external_ref`.
- Uploads file to R2 disk under `staff-calls/{staff_id}/{uuid}.{ext}` (default ext `m4a`), deletes previous R2 object if replacing.
- Sets `delete_after = now()->addMonths(6)` via `CallRecording::updateOrCreate(['call_log_id' => $callLog->id], ...)`.
- `signedPlaybackUrl(User $viewer, CallLog)`:
  - Allowed only if `$viewer->id === $callLog->user_id` OR `$viewer->can('listen call recordings')`.
  - Logs activity in Spatie log `'call_recordings'` (`'Played call recording'`).
  - Returns `SignedFile::url($recording->r2_key, 60)` (60-second expiry).
- `purgeExpired()`: deletes all `CallRecording` rows where `delete_after <= now()` along with their R2 objects.

---

## 5. Options & Configurations

| Config / Option | Location | Values / Default |
|---|---|---|
| `Enquiry::SOURCES` | `app/Models/Enquiry.php` | `Website` (`Website / Google`), `Social Media`, `Agent`, `Referrals`, `Student Refer`, `Walk-in`, `Other` |
| Enquiry `status` enum | DB migration `2026_04_03_170751` | `New` (default), `Contacted`, `Interested`, `Not Interested`, `Admitted`, `Follow-up`, `Interested Next Year`, `Next Entrance Exam` |
| Admission `status` enum | DB migration `2025_06_11_113900` | `pending` (default), `approved`, `rejected` |
| Round-robin counselor key | `settings.key` | `last_assigned_counselor_id` |
| Round-robin college-admin key | `settings.key` | `last_assigned_college_admin_id` |
| Call recording upload flag | `settings.key` | `call_recording_upload_enabled` (default `false`) |
| User call sync toggle | `users.call_sync_enabled` | boolean, default `true` |
| Cache keys (10 min TTL) | `Admin\EnquiryController::index` | `courses_list`, `active_counselors`, `enquiry_sources` |
| Default pagination | Web / API | Enquiries web: `25` (`10\|25\|50\|100`); Admissions web: `15`; Visitors web: `25`; Calls web: `30`; API: `25` (clamped `1–50`) |
| Call recording storage disk | `CallRecordingService` | `r2`, prefix `staff-calls/{user_id}/`, max `51200` KB (50 MB) |
| Call recording retention | `CallRecordingService` / `console.php` | 6 months (`addMonths(6)`), purged daily at `02:30 Asia/Kolkata` |
| Playback signed URL TTL | `CallRecordingService` | `60` seconds |
| Timezone for dates/ranges | `CallSyncService`, `CallStats`, `console.php` | `Asia/Kolkata` |
| Default bulk referral payout | `ReferralReportController::bulkMarkCommissionPaid` | `1000` (hardcoded) |
| Referral eligibility threshold | `ReferralReportController::fetchData` | `30%` of net fee paid (`finalTotal = amount - concession`) |

---

## 6. User Workflows

1. **Public Enquiry Capture:** Prospective student opens `/enquire` → submits form → `LeadDistributionService::getNextCounselorId()` picks next active counselor → `Enquiry` saved as `New` → redirected to `/enquiry-success`.
2. **Counselor Lead Handling:** Counselor views `/admin/enquiries` (restricted to own `assigned_to_user_id` unless admin) → searches/filters by status/source/course/date/test → logs follow-up note with optional outcome & `next_follow_up_date` (auto-advances `New` → `Contacted`) → updates status/test marks/agreed fee/kit flags inline via `quick-update`.
3. **Bulk Lead Import:** Staff uploads CSV/XLSX/XLS (optionally picking manual assignee & default source) → `EnquiriesImport` skips invalid & duplicate phones, auto-matches courses, round-robins across `college-admin` users → flashes imported/skipped counts + duplicate details modal.
4. **Follow-Up Calendar:** Staff views `/admin/follow-up-calendar` (color-coded Red=overdue, Orange=today, Blue=upcoming) → clicks event to open enquiry edit page or reschedules via drag/drop endpoint.
5. **Front-Desk Visitor Entry:** Staff creates visitor record on check-in (`visitor_name`, `phone_number`, `purpose_of_visit`, `check_in_time`) → updates with `check_out_time` on exit.
6. **Enquiry → Admission → Student:** Staff clicks Convert on enquiry → opens admission form prefilled from enquiry → admission created as `pending` → admin reviews on `/admin/admissions/{id}` → approves (optionally creating `Student` with `IdSequence`-locked `UV-{COURSE}-{YY}{SEQ}` enrollment number) or rejects with reason.
7. **Referral Commission Payout:** Admin views `/admin/reports/referrals` → filters by date/course/batch/source/commission status → checks `>= 30%` fee-paid eligibility → marks single commission paid (if `Fee Discount`, automatically credits referrer's latest fee record and inserts `student_concessions`) or bulk-pays selected unpaid students at ₹1,000 each.
8. **Staff Mobile Call Sync & Recording:** Mobile app fetches `/api/v1/staff/calls/caller-directory` → posts synced calls to `/api/v1/staff/calls/sync` (max 200/batch) → server matches 8-digit phone keys, creates idempotent `CallLog` + `CallLogLink` rows, clears due enquiry follow-ups on answered calls, sends missed-call alerts → if upload enabled, uploads `call_<external_ref>__<name>` to R2 → authorized viewers stream via 60s signed URL.

---

## 7. Input & Output

### Key API Envelopes
All `/api/v1/staff/*` endpoints return `ApiResponse`:
`{ "success": bool, "data": mixed, "error": { "code": string, "message": string } | null, "meta": array }`

### Notable Request Payloads
- **Call Sync (`POST /api/v1/staff/calls/sync` — `SyncCallsRequest`):**
  - `device_id` (`nullable|string|max:120`)
  - `calls` (`required|array|max:200`): each item requires `external_ref` (`max:191`), `number` (`max:40`), `direction` (`outgoing|incoming`), `started_at` (`date`), `duration_sec` (`integer|0..86400`), optional `sim_label` (`max:60`), `alerted_on_device` (`boolean`).
  - Response `data`: `{ received, matched, logged, status: { last_sync_at, logged_today } }`.
- **Recording Upload (`POST /api/v1/staff/calls/recordings` — `UploadCallRecordingRequest`):**
  - `recording` (`required|file|mimes:m4a,mp3,wav,aac,ogg,amr,3gp|max:51200`)
  - `duration_seconds` (`nullable|integer|0..86400`)
- **Enquiry Export CSV (`EnquiriesExport`):** 17 columns — `ID`, `Student Name`, `Phone Number`, `Email`, `Gender`, `Course`, `Source`, `Referral`, `Counselor`, `They attended exam`, `Final Agreed Fee (₹)`, `Kit Assignments`, `Status`, `Created At`, `Next Follow-up`, `Address`, `Notes`.
- **Referral Export CSV (`ReferralReportController::streamCsv`):** UTF-8 BOM + 12 columns — `Admission Date`, `Enrollment No`, `Student Name`, `Course`, `Batch`, `Source`, `Referral Name`, `Status`, `Total Fee`, `Concession`, `Paid Amount`, `Due Amount`.

---

## 8. Validations & Error Handling

| Endpoint / Method | Key Rules | Error Handling |
|---|---|---|
| `PublicEnquiryController::store` | `student_name` req, `phone_number` req `max:20`, `email` nullable email, `gender` in `Male,Female,Other`, `course_id` exists | Generic `try/catch` → `back()->withInput()->with('error', ...)` |
| `Admin\EnquiryController::store` | `student_name` req, `phone_number` req `min:10`, `agreed_fee`/`uniform_price`/`books_price` `min:0` | Duplicate mobile returns JSON `422` (even for non-AJAX HTML requests!) |
| `Admin\EnquiryController::update` | `status` req in 8 statuses, `phone_number` req `max:20` | Ownership check → `abort(403)` |
| `Admin\EnquiryController::quickUpdate` | `field` allow-list (10 fields), field-specific secondary validation (`test_marks` `0..100`, `assigned_to_user_id` exists) | Logs error, returns JSON `500` |
| `Admin\EnquiryController::addFollowUp` | `notes` req, `next_follow_up_date` `after_or_equal:today` | AJAX returns `403` JSON; web `abort(403)` |
| `Admin\EnquiryController::import` | `file` req `csv,xlsx,xls` max `5120` KB | Catches `ValidationException` and generic `Exception`; flashes `import_duplicates` |
| `Admin\VisitorController::store`/`update` | Double `$request->validate()` — second call relaxes `phone_number`, `purpose_of_visit`, `check_in_time` to `nullable|string|max:255` | Redirects back on validation failure |
| `StaffAdmissionController::approve`/`reject` | `rejection_reason` req `max:500` | `InvalidArgumentException` → `422 INVALID_STATE` |
| `StaffEnquiryController::store` | Same core rules as web | `InvalidArgumentException` → `422 DUPLICATE_MOBILE` |
| `StaffCallController::uploadRecording` | `UploadCallRecordingRequest` + `call_<ref>__<name>` filename parse + feature flag check | `InvalidArgumentException` → `422 RECORDING_REJECTED` |
| `StaffCallController::recording` / `CallWebController::recording` | Owner or `listen call recordings` permission | `AccessDeniedHttpException` → `403`; missing recording → `404` |
| `StaffCallController::destroy` | `reason` req `max:255` | Soft-deletes with audit fields |

---

## 9. Roles & Permissions

Exact Spatie middleware/checks verified in routes and controllers:

| Area | Route Middleware | Controller-Level Checks |
|---|---|---|
| Public `/enquire`, `/enquiry-success` | None | None |
| Web Follow-up Calendar | `auth`, `permission:view backend` | `hasRole('Counselor')` scopes to `assigned_to_user_id` |
| Web Enquiries, Visitors, Admissions | `auth`, `permission:view backend`, `permission:manage admissions` | `EnquiryController::isUserAdmin()` treats only `admin`/`super-admin`/`superadmin` (and capitalized variants) as global; `college-admin` & others restricted to own `assigned_to_user_id` |
| Web Admissions & Referral Reports | `auth`, `permission:view backend` (+ reports group middleware) | None |
| Web Toggle Call Sync | `auth`, `permission:view backend`, `permission:manage settings`, `permission:manage users` | None |
| Web Calls Index & Recording | `auth`, `permission:view backend`, `permission:manage settings`, `role:super-admin\|admin\|college-admin\|staff` | Recording playback: owner OR `can('listen call recordings')` |
| API Follow-up Calendar & Calls | `auth:sanctum`, `abilities:staff`, `role:staff\|faculty\|super-admin\|admin\|college-admin` | Calendar scopes if `hasRole('Counselor')`; recording playback checks owner OR `can('listen call recordings')` |
| API Delete Call Log | `auth:sanctum`, `abilities:staff`, `role:super-admin\|admin\|college-admin` | Requires `reason` |
| API Enquiries, Admissions, Visitors | `auth:sanctum`, `abilities:staff`, `permission:manage admissions` | **No** `assigned_to_user_id` row-level scoping in `StaffEnquiryController` / `EnquiryService` |
| API Referral Report | `auth:sanctum`, `abilities:staff`, `permission:manage reports` | None |

---

## 10. Dependencies & Integrations

- **Spatie Laravel Permission** — role/permission gating on all admin/API routes and counselor scoping.
- **Spatie Activitylog** — logs changes on `Enquiry` (`status`, `next_follow_up_date`, `assigned_to_user_id`), `Admission` (`status`, `course_id`, `full_name`), `FollowUp` (`notes`), and manual playback audits in log channel `call_recordings`.
- **Maatwebsite Excel** — `EnquiriesImport` (`ToModel`, `WithHeadingRow`) and `EnquiriesExport` (`FromCollection`, `WithHeadings`, `WithMapping`).
- **Cloudflare R2 (`Storage::disk('r2')`)** — call recording object storage & deletion.
- **`App\Support\SignedFile`** — generates 60-second signed playback URLs for R2 objects.
- **`App\Services\NotificationService`** — missed-call alerts (channel `'calls'`), plus new/referral enquiry alerts in the unrouted `Admin\PublicEnquiryController`.
- **`App\Services\AcademicYearService`** — filters `Admin\AdmissionController::index()` by active academic year.
- **`App\Services\EnrollmentService` & `UnifiedIdentifierService`** — generates enrollment numbers using `IdSequence` with `lockForUpdate()`.
- **`App\Traits\WebhookEnabled`** — attached to `Enquiry`, `Admission`, `FollowUp`, `Visitor`.
- **FullCalendar (frontend)** — consumes JSON from `Admin\FollowUpCalendarController::index()`.
- **Cross-module models:** `Course`, `Batch`, `AcademicYear`, `Student`, `StudentFee`, `student_concessions` table, `Attendance\ParentContact`, `Setting`, `User`.

---

## 11. Database & Data Flow

### Primary Tables
- **`enquiries`**: `student_name`, `phone_number`, `email` (re-added in `2026_03_17`), `gender`, `date_of_birth` (added `2026_03_17`), `address`, `education_qualification`, `course_id`, `agreed_fee` (`decimal 10,2`), `source`, `referral_name`, `notes`, `next_follow_up_date`, `status` (8-value enum), `test_attended`, `test_marks`, `discount_offered`, `include_uniform`, `uniform_price`, `include_books`, `books_price`, `assigned_to_user_id`. Performance indexes added in `2026_03_25` & `2026_03_30`.
- **`admissions`**: `full_name`, `email` (unique in `2025_06_11`), `phone_number`, `date_of_birth`, `address`, `gender`, `education_qualification`, `course_id`, `enquiry_id`, `source`, `referral_name`, `status` (`pending|approved|rejected`), `notes`, timestamps.
- **`follow_ups`**: polymorphic table recreated in `2025_07_07` with `id`, `followable_type`, `followable_id`, `user_id` (cascade delete), `notes`, `outcome` (added `2026_03_31`), `timestamps`. (`FollowUp::$fillable` also lists `interaction_type`, `follow_up_date`.)
- **`visitors`**: `visitor_name`, `phone_number`, `purpose_of_visit`, `check_in_time`, `check_out_time`, `notes`.
- **`id_sequences`**: `entity_type` (50), `prefix` (50), `last_number` (`unsignedBigInteger`, default `0`), unique(`entity_type`, `prefix`).
- **`call_logs`**: `user_id`, `device_id`, `phone_hash` (indexed), `phone_last4`, `external_ref`, `direction`, `started_at` (indexed), `duration_seconds`, `sim_label`, `follow_up_id` (nullable FK → `follow_ups`), `deleted_reason`, `deleted_by`, `softDeletes`. Unique(`user_id`, `external_ref`), index(`user_id`, `started_at`).
- **`call_log_links`**: `call_log_id` (cascade delete), `linkable_type`, `linkable_id`, `student_id` (nullable FK → `students`), `started_at`. Indexes on (`linkable_type`, `linkable_id`) and (`student_id`, `started_at`).
- **`call_recordings`**: `call_log_id` (unique FK → `call_logs`, cascade delete), `r2_key`, `original_name`, `mime`, `size_bytes`, `duration_seconds`, `uploaded_by`, `delete_after` (indexed).
- **`users` additions**: `last_call_sync_at` (nullable timestamp), `call_sync_enabled` (boolean default `true`).

### Data Flow Summary
`Public Form / Admin UI / Bulk CSV / Staff API` → `Enquiry` → (`FollowUp` / `CallLog` + `CallLogLink` + `CallRecording`) → `Admission` (pending) → Approved → `Student` (via `IdSequence` enrollment number) → `StudentFee` → `ReferralReportController` (`referral_commission_*` + optional `student_concessions`).

---

## 12. Edge Cases

1. **Duplicate phone matching:** Last-10-digit suffix in Enquiries vs last-8-digit suffix in Calls CRM — numbers shorter than 6 digits are ignored by `CallSyncService::phoneKey()` and `EnquiriesImport`.
2. **Unmatched calls:** Calls whose phone number matches no `Student`, active `ParentContact`, or `Enquiry` are counted in `received` but dropped (not persisted).
3. **Pre-enquiry historical calls:** Calls occurring more than 30 days before `enquiry.created_at` are not linked to that enquiry.
4. **Soft-deleted call re-sync:** `CallSyncService` queries `withTrashed()` when checking `(user_id, external_ref)`, so deleted calls are not resurrected on subsequent syncs.
5. **Answered call with overdue/today follow-up:** Clears `next_follow_up_date` to `null`, but only if `duration_seconds > 0` and `next_follow_up_date <= today (Asia/Kolkata)`.
6. **Stale counselor on enquiry:** `Admin\EnquiryController::show()`/`edit()` explicitly union the current `assigned_to_user_id` into `$counselors` so reassignment dropdowns keep the current owner even if their role changed.
7. **Fee Discount exceeding remaining balance:** `ReferralReportController::markCommissionPaid()` reports a warning when `$appliedAmount < $request->amount`.
8. **Empty `enquiries` export:** Redirects back with flash error rather than downloading a header-only CSV.
9. **Replacing a call recording:** Old R2 object is deleted before `CallRecording::updateOrCreate()` updates the row and resets `delete_after` to `+6 months`.
10. **Lead distribution wrap-around:** If the previously assigned user is deactivated or deleted, round-robin resets to the first active user ordered by `id`.

---

## 13. Existing Functionality Verification

### Feature Checklist
- [x] Public enquiry form & round-robin counselor assignment
- [x] Enquiries CRUD, multi-facet filters, sorting, KPI stats & caching
- [x] Live duplicate mobile check (enquiries + students)
- [x] Bulk assign, bulk update, bulk delete, CSV/XLSX import & CSV export
- [x] Follow-up timeline (polymorphic `FollowUp` + Spatie Activitylog)
- [x] Follow-up calendar JSON & view (overdue/today/upcoming coloring)
- [x] Visitors CRUD register
- [x] Admissions list, detail, approve/reject/finalize, optional student creation
- [x] DB-locked `IdSequence` enrollment number generator (`UV-{COURSE}-{YY}{SEQ}`)
- [x] Admissions funnel & source breakdown report
- [x] Referral report, CSV export, `>= 30%` eligibility, single & bulk commission payouts, `Fee Discount` concession auto-apply
- [x] Staff call sync (idempotent, 8-digit match, follow-up auto-complete, missed-call alerts)
- [x] Call recording upload (R2, feature-flagged), 60s signed playback URL with audit log, daily 6-month purge command

### Discrepancies, Bugs & Gaps Found in Source Code
1. **Mass-assignment bug in `FollowUp::create()` (HIGH):**
   - `AdmissionService::approve()`, `reject()`, `addFollowUp()`, `Admin\AdmissionController::approve()`, `reject()`, `addFollowUp()`, `EnquiryService::addFollowUp()`, and `StaffCallController::addNote()` all pass `admission_id`, `enquiry_id`, `student_id`, and/or `status` to `FollowUp::create()`.
   - None of those columns exist in `FollowUp::$fillable` (`['user_id', 'notes', 'outcome', 'interaction_type', 'follow_up_date', 'followable_id', 'followable_type']`) or in the unified `follow_ups` migration (`2025_07_07_143123`). Only `Admin\EnquiryController::addFollowUp()` uses the working polymorphic relation `$enquiry->followUps()->create(...)`.
2. **Column mismatch in `createStudentFromAdmission()` (HIGH):**
   - Both `AdmissionService::createStudentFromAdmission()` and `Admin\AdmissionController::createStudentFromAdmission()` pass `phone_number`, `date_of_birth`, `address`, `guardian_name`, and `guardian_phone` to `Student::create()`, and omit `admission_id`.
   - `Student::$fillable` uses `student_mobile`, `dob`, `village`, `father_name`, and `father_mobile`, so those 5 fields are silently dropped on student creation.
3. **Duplicate routes in `routes/web.php` (LOW):**
   - `users/{user}/toggle-call-sync`, `calls.index`, and `calls.recording` are each registered twice verbatim (lines 831–842), and all three sit inside the outer `permission:manage settings` group even though `calls.index`/`calls.recording` declare `role:super-admin|admin|college-admin|staff` (effectively blocking non-settings staff from viewing web calls).
4. **Dead / unrouted controller code:**
   - `Admin\PublicEnquiryController` (with `NotificationService` alerts) is never routed; it also references non-existent table `assigned_to_users` in validation (`exists:assigned_to_users,id`).
   - `Admin\AdmissionController` methods `store()`, `edit()`, `update()`, `destroy()` are unrouted in `routes/web.php`.
5. **Web vs Staff API inconsistencies:**
   - `facebookLeads`: Web forces `source = 'Social Media'`; API filters `source = 'Facebook'`.
   - `bulkAssign`: Web validates `target_user_id`; API validates `assigned_to_user_id`.
   - `bulkUpdate`: Web accepts `{field, value}`; API accepts `{status, source}`.
   - Row-level scoping: Web `Admin\EnquiryController` restricts non-admins to `assigned_to_user_id = Auth::id()`; API `StaffEnquiryController` / `EnquiryService` applies **no** ownership scoping.
6. **Status mismatch on conversion:**
   - `Admin\AdmissionController::store()` sets `enquiry.status = 'converted'`, which is **not** in the `enquiries.status` DB enum (`2026_04_03_170751`).
7. **Duplicate `validate()` in `Admin\VisitorController`:**
   - `store()` and `update()` call `$request->validate(...)` twice; the second call overrides rules with looser `nullable|string|max:255` constraints.
8. **HTML vs JSON response in `Admin\EnquiryController::store()`:**
   - Duplicate mobile checks return `response()->json(..., 422)` unconditionally even on standard form submits.
9. **Non-atomic round-robin lead distribution:**
   - `LeadDistributionService::getNextUserForRole()` reads/writes `settings` without a DB transaction or `lockForUpdate()`, allowing concurrent requests to assign the same counselor.
10. **In-memory table scan in `CallSyncService::sync()`:**
    - Loads all `Student`, active `ParentContact`, and `Enquiry` rows into memory on every sync batch; scales linearly with total historical records.
11. **Unused `call_sync_enabled` enforcement:**
    - `UserController::toggleCallSync()` flips `users.call_sync_enabled`, but `StaffCallController::sync()` does not check it before accepting synced calls.
12. **Minor code defect in `ReferralReportController::fetchData()`:**
    - Duplicate `'student_id'` array key in `$detailedAdmissions[]` (lines 147 & 167); `bulkMarkCommissionPaid()` hardcodes `$defaultAmount = 1000` and skips `Fee Discount` concession application.
