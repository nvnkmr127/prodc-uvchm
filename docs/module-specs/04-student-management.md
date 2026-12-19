# Module 04: Student Management — Functional Specification

**System:** UVCHM College ERP (Laravel 11, PHP 8.2+)  
**Module:** 04 — Student Management (Directory, Lifecycle, Enrollment, Dropouts, Alumni, Mentoring, Documents, Portal & Analytics)  
**Scope:** Web Admin, Mentee Portal, Legacy Student Portal, Legacy API (`/api/*`), and Mobile API v1 (`/api/v1/*` and `/api/v1/staff/*`).  
**Source Verification:** Derived directly from codebase inspection (routes, controllers, services, models, imports/exports, commands, migrations).

---

## 1. Module Overview

Module 04 manages the complete lifecycle of a student in the UVCHM ERP from enrollment creation (post-admission or direct/bulk import) through active study, mentoring, document verification, profile change moderation, dropout/reactivation, graduation, and alumni networking. It also powers demographic reporting (age, address, customizable student reports), student portal self-service, biometric mapping, and lifecycle/engagement analytics.

### Primary Sub-Systems
| Sub-System | Web Entry Points | API Entry Points |
|---|---|---|
| **Student Directory & CRUD** | `/admin/students`, `/admin/students/{student}` | `/api/v1/staff/students/*`, `/api/students/*` |
| **Enrollment Numbering** | Auto-generated on create/import/batch change; CLI command | `EnrollmentService` → `UnifiedIdentifierService` |
| **Bulk Import & Logs** | `/admin/students/import`, `/admin/students/import-logs` | `/api/v1/staff/students/import*` |
| **Biometric Mapping** | `/admin/students/biometric-mapping*` | `/api/v1/staff/students/biometric-mapping*` |
| **Dropout & Reactivation** | `/admin/students/{student}/confirm-dropout`, `process-dropout`, `reactivate` | `/api/v1/staff/students/{student}/confirm-dropout`, `process-dropout`, `reactivate` |
| **Alumni Directory & Achievements** | `/admin/alumni*` | `/api/v1/alumni`, `/api/v1/me/career`, `/api/v1/me/achievements`, `/api/v1/staff/alumni` |
| **Mentor Allocation & Groups** | `/admin/mentor-allocations*`, `/admin/mentor-groups*` | `/api/v1/staff/mentor-allocations*`, `/api/v1/staff/mentor-groups*` |
| **Mentee Portal (Staff)** | `/my-mentees*`, `/my-availability` | `/api/v1/staff/my-mentees*`, `/api/v1/staff/mentoring/*` |
| **Student Documents** | `/admin/students/{student}/documents/{document}/review` | `/api/v1/documents*`, `/api/v1/staff/documents/*`, `/api/v1/staff/students/{student}/documents` |
| **Student Portal & Profile Requests** | `/student/*`, `/admin/student-requests*`, `/admin/student-portal-logs*` | `/api/v1/me/id-card`, `/api/v1/me/update-request*`, `/api/v1/staff/student-requests*`, `/api/v1/staff/student-portal-logs*` |
| **Reports & Analytics** | `/admin/reports/students*`, `/admin/reports/address*`, `/admin/reports/age*`, `/admin/analytics/student/*` | — |

---

## 2. Features & Sub-Features

1. **Student Directory & Profile Management**
   - Filterable/searchable directory scoped by Academic Year, Course, Batch, Mentor (`unassigned` or ID), Status (`active`, `graduated`, `dropout`), and quick filters (`recent` 30 days, `no-contact`).
   - Inline stats aggregation (total, active, graduated, dropout, on internship).
   - Full CRUD with photo upload & GD resizing/compression, automatic enrollment number generation, automatic fee component creation, and automatic biometric code assignment.
   - Student detail view combining profile, academic info, component fee ledger, payment history, monthly & overall attendance calendar, Spatie + payment + concession + attendance + fee activity timeline, uploaded documents, linked mobile devices, and active parent contacts.
   - Device reset (revokes Sanctum tokens with `device:mobile` ability and clears `fcm_token` on `DeviceToken`).
   - Referral & source autocomplete suggestions (`/admin/students/suggestions`).
   - Bulk actions: `delete`, `change_status`, `assign_batch`, `assign_mentor`, `remove_mentor`, `assign_group`, `remove_group`, `assign_counselor`.
   - Excel export of filtered or selected students.
   - Manual fee component lookup & assignment for unassigned components in the student's batch fee structure.
   - Per-student attendance data AJAX endpoint and PDF/Excel export.
2. **Enrollment Number Management**
   - Format: `{CollegePrefix}-{CourseCode}-{YY}{SEQ}` (e.g., `UV-ADHM-26047`), generated via `EnrollmentService` → `UnifiedIdentifierService`.
   - Yearly reassignment CLI command (`student:reassign-enrollments-yearly {academic_year}`) with collision avoidance and sequence synchronization.
3. **Bulk Student Import**
   - Excel/CSV upload (`.xlsx`, `.xls`, `.csv`, max 5 MB) validated by `SecureFileValidator`.
   - Optional auto-creation of fee components + ingestion of financial columns (`paid_amount`, `concession_amount`, `uniform_fee`, `payment_date`, `payment_method`, `payment_remarks`).
   - Cross-field and intra-file mobile number deduplication.
   - Row-level audit logging (`import_logs` and `import_log_details`), filterable log viewer, and Excel export.
   - Sample template download (`StudentsSampleExport`).
4. **Biometric Mapping**
   - Coverage statistics (total active, mapped, unmapped, percentage).
   - Searchable paginated mapping table with suggested codes.
   - Bulk update, auto-generation, Excel/CSV import, and unmapped student export.
5. **Dropout & Reactivation**
   - Confirmation screen showing current financial summary.
   - Transactional dropout processing preserving all payment history, snapshotting financial/attendance/academic metadata, and annotating unpaid fees with `[STUDENT DROPOUT - YYYY-MM-DD]`.
   - Reactivation restoring status to `active`, archiving previous dropout data into `dropout_metadata.reactivation_history`, and stripping dropout tags from fee notes.
   - Dropout statistics helper (`DropoutManagementService::getDropoutStatistics()`).
6. **Alumni Management & Network**
   - Admin listing of `graduated` students with approval/rejection workflow (`alumni_status`: `pending` → `approved` / `rejected`).
   - Student/alumni mobile API directory filtered by `batch`, `country`, and keyword `q` (only `status = 'graduated'` and `alumni_status = 'approved'`).
   - Career profile self-update (`current_employer`, `job_title`, `alumni_city`, `alumni_country`) and achievement submissions (`alumni_achievements`).
7. **Mentor Allocation & Mentor Groups**
   - Cross-department Mentor Groups with assigned `faculty_id` and `counselor_id` per academic year.
   - Bulk assign/unassign individual mentors or mentor groups; syncs `students.mentor_id`, `students.counselor_id`, `students.mentor_group_id`, and writes history rows to `mentor_allocations`.
   - Mentor availability enforcement (`users.is_available`).
   - At-risk escalation queue filtering (`needs_escalation = true`) and CSV exports (group roster & escalation queue).
8. **Mentee Portal (Staff/Faculty)**
   - Universal roster (`/my-mentees`) combining direct mentees (`mentor_id`), counseled students (`counselor_id`), and group members (`mentorGroup`).
   - Sorted by attention needed: escalated first, then lowest attendance percentage.
   - Detailed mentee view with attendance %, fee summary, recent attendance, and polymorphic `follow_ups` timeline.
   - Log mentoring interaction notes (`notes`, `outcome`, `interaction_type`, `follow_up_date`), toggle escalation flag, and toggle personal availability (`is_available`).
9. **Student Documents (R2 Storage)**
   - Student API upload (`10th`, `12th`, `aadhaar`, `tc`, `photo`, `other`, max 5 MB) stored privately on Cloudflare R2 (`r2` disk).
   - 60-second signed download URL generation via `SignedFile::url()`.
   - Staff review workflow (`approved` / `rejected` with mandatory remarks on rejection) triggering push/in-app notification.
10. **Student Portal, Digital ID Card & Profile Update Requests**
    - Legacy web portal login using `enrollment_number` + `student_mobile`/`father_mobile` (session-based auth, activity logging to `student_portal_activity_logs`).
    - Digital ID card API (`/api/v1/me/id-card` & `/api/v1/parent/me/id-card`) returning HMAC-SHA256 signed QR payload.
    - Profile update requests for `address`, `photo`, `personal` (student/father mobile), and `dob`.
    - Admin moderation queue with proof image preview, approve/reject action, automatic application of approved changes, and student notification.
11. **Reports & Advanced Analytics**
    - **Student Report:** Filterable by course, batch, mentor (deduplicated by name), internship status, and search; excludes dropouts; customizable column Excel/CSV export.
    - **Address Report:** `UNION ALL` across `students.village` and `enquiries.address` with top-address/course/status distributions, grouping, sorting, and CSV export.
    - **Age Report:** Excludes dropouts and internship batches; age buckets (`Under 18`, `18-21`, `22-25`, `26-30`, `31-35`, `36 and Above`, `Missing`), average age by course and gender, sortable student list.
    - **Student Analytics:** Overview dashboard, Lifecycle & Retention (dropout-risk students with attendance < 75% AND pending fees, enquiry→admission→approved funnel, cohort retention), and Engagement (DAU/WAU/rate, top active portal students, counselor enquiry conversion rate).

---

## 3. Functional Logic

### 3.1 Route → Controller → Service Map (Web Admin & Portals)

| Method & URI | Route Name | Controller Method | Service / Logic |
|---|---|---|---|
| `GET /admin/students` | `admin.students.index` | `Admin\StudentController@index` | Direct Eloquent + `AcademicYearService` + Cache (1 day for course/batch dropdowns) |
| `GET /admin/students/create` | `admin.students.create` | `Admin\StudentController@create` | Loads batches, active users (mentors/counselors), active `MentorGroup`s |
| `POST /admin/students` | `admin.students.store` | `Admin\StudentController@store` | `EnrollmentService`, `ComponentPaymentService::createFeeComponentsForStudent()`, `BiometricMappingService::assignBiometricCode()`, `MentorAllocation::create()` |
| `GET /admin/students/{student}` | `admin.students.show` | `Admin\StudentController@show` | Bypasses `academic_year` scope; loads fees, payments, attendance summary, activity logs, documents, devices, parents |
| `GET /admin/students/{student}/edit` | `admin.students.edit` | `Admin\StudentController@edit` | Loads student, batches, mentors, counselors, active mentor groups |
| `PUT/PATCH /admin/students/{student}` | `admin.students.update` | `Admin\StudentController@update` | Updates profile; on batch change regenerates enrollment & deletes unpaid fees; syncs `MentorAllocation` |
| `DELETE /admin/students/{student}` | `admin.students.destroy` | `Admin\StudentController@destroy` | Deletes public photo & student row |
| `PATCH /admin/students/{student}/status` | `admin.students.updateStatus` | `Admin\StudentController@updateStatus` | Direct status update (`active`, `graduated`, `dropout`) |
| `POST /admin/students/{student}/reset-device` | `admin.students.reset-device` | `Admin\StudentController@resetDevice` | Revokes `device:mobile` Sanctum tokens & `DeviceToken` rows |
| `POST /admin/students/{student}/documents/{document}/review` | `admin.students.documents.review` | `Admin\StudentController@reviewDocument` | `StudentDocumentService::review()` |
| `POST /admin/students/bulk-actions` | `admin.students.bulk-actions` | `Admin\StudentController@bulkActions` | Transactional bulk updates across 8 actions |
| `GET /admin/students/export` | `admin.students.export` | `Admin\StudentController@export` | `StudentsExport` (XLSX) |
| `GET /admin/students/suggestions` | `admin.students.suggestions` | `Admin\StudentController@getSuggestions` | Autocomplete for `Student Refer` or repeated `referral_name` |
| `GET /admin/get-batches-for-course/{course}` | `admin.students.get-batches-for-course` | `Admin\StudentController@getBatchesForCourse` | Returns course batches filtered by academic year with `has_fee_structure` |
| `GET /admin/students/{student}/unpaid-fees` | `admin.students.unpaid-fees` | `Admin\StudentController@getUnpaidFees` | Returns `unpaid`/`partial` fees with remaining > 0 |
| `GET /admin/students/{student}/unassigned-fee-components` | `admin.students.unassigned-fee-components` | `Admin\StudentController@getUnassignedFeeComponents` | Raw DB query comparing `fee_categories` vs `student_fees` |
| `POST /admin/students/{student}/assign-fee-component` | `admin.students.assign-fee-component` | `Admin\StudentController@assignFeeComponent` | Inserts into `student_fees` (Apr–Mar academic year) |
| `GET /admin/students/{student}/attendance-data` | `admin.students.attendance-data` | `Admin\StudentController@getAttendanceData` | `fetchMonthlyAttendanceData()` + `calculateOverallSummary()` |
| `POST /admin/students/{student}/attendance-export/{format}` | `admin.students.attendance-export` | `Admin\StudentController@exportAttendanceData` | `pdf` (`Pdf::loadView`) or `excel` (`AttendanceExport`) |
| `GET /admin/students/{student}/activity-logs` | `admin.students.activity-logs` | `Admin\StudentController@getActivityLogs` | ⚠️ Route exists; method is `private` in controller (see §13) |
| `GET /admin/students/{student}/activity-logs/count` | `admin.students.activity-logs.count` | `Admin\StudentController@getActivityLogsCount` | Counts Spatie + payment + concession + fee rows |
| `GET /admin/students/import` | `admin.students.import.create` | `Admin\StudentImportController@create` | Lists batches and last 10 `ImportLog`s |
| `POST /admin/students/import` | `admin.students.import.store` | `Admin\StudentImportController@store` | `SecureFileValidator`, `Excel::import(new StudentsImport(...))` |
| `GET /admin/students/import/sample` | `admin.students.import.sample` | `Admin\StudentImportController@downloadSample` | `StudentsSampleExport` |
| `GET /admin/students/import-logs` | `admin.students.import-logs` | `Admin\StudentImportController@importLogs` | Paginated `ImportLog` list (15/page) |
| `GET /admin/students/import-logs/{importLog}` | `admin.students.import-log.show` | `Admin\StudentImportController@showImportLog` | Log details with row-level `details.student` |
| `GET /admin/students/import-logs/{importLog}/export` | `admin.students.import-log.export` | `Admin\StudentImportController@exportImportLog` | `App\Exports\ImportLogExport` |
| `GET /admin/students/biometric-mapping` | `admin.students.biometric-mapping` | `Admin\StudentController@biometricMapping` | Active students with `BiometricMappingService::generateBiometricCode()` |
| `GET /admin/students/biometric-mapping/export` | `admin.students.biometric-mapping.export` | `Admin\StudentController@exportBiometricMapping` | ⚠️ Method mismatch: controller defines `exportUnmappedStudents()` |
| `POST /admin/students/biometric-mapping/import` | `admin.students.biometric-mapping.import` | `Admin\StudentController@importBiometricMapping` | `SecureFileValidator` → `BiometricMappingService::importBiometricMappings()` |
| `GET /admin/students/biometric-mapping/sample` | `admin.students.biometric-mapping.sample` | `Admin\StudentController@downloadBiometricMappingSample` | ⚠️ Method not defined in controller (see §13) |
| `POST /admin/students/biometric-mapping/bulk` | `admin.students.biometric-mapping.bulk` | `Admin\StudentController@bulkUpdateBiometricMapping` | `AttendanceService::bulkUpdateBiometricCodes()` |
| `POST /admin/students/biometric-mapping/auto-generate` | `admin.students.biometric-mapping.auto-generate` | `Admin\StudentController@autoGenerateBiometricMapping` | `AttendanceService::autoGenerateBiometricCodes()` |
| `GET /admin/students/{student}/confirm-dropout` | `admin.students.confirm-dropout` | `Admin\DropoutController@confirmDropout` | Displays financial summary before dropout |
| `POST /admin/students/{student}/process-dropout` | `admin.students.process-dropout` | `Admin\DropoutController@processDropout` | `DropoutManagementService::processDropout()` |
| `POST /admin/students/{student}/reactivate` | `admin.students.reactivate` | `Admin\StudentController@reactivateStudent` | `DropoutManagementService::reactivateStudent()` (returns JSON) |
| `GET /admin/alumni` | `admin.alumni.index` | `Admin\AlumniController@index` | Lists `status = 'graduated'` with `batch.course`, `studentFees` |
| `POST /admin/alumni/{student}/approve` | `admin.alumni.approve` | `Admin\AlumniController@approve` | Sets `alumni_status = 'approved'`, timestamps & approver ID |
| `POST /admin/alumni/{student}/reject` | `admin.alumni.reject` | `Admin\AlumniController@reject` | Sets `alumni_status = 'rejected'`, clears approval columns |
| `GET /admin/mentor-allocations` | `admin.mentor-allocations.index` | `Admin\MentorAllocationController@index` | Active students, available mentors (`is_available = true`), groups, summaries |
| `POST /admin/mentor-allocations/assign` | `admin.mentor-allocations.assign` | `Admin\MentorAllocationController@assign` | Enforces `is_available`, updates `mentor_allocations` & `students.mentor_id` |
| `POST /admin/mentor-allocations/unassign` | `admin.mentor-allocations.unassign` | `Admin\MentorAllocationController@unassign` | Deactivates allocations, nulls `students.mentor_id` |
| `POST /admin/mentor-allocations/assign-group` | `admin.mentor-allocations.assign-group` | `Admin\MentorAllocationController@assignGroup` | Sets group, faculty mentor, counselor; logs `MentorAllocation` |
| `POST /admin/mentor-groups` | `admin.mentor-groups.store` | `Admin\MentorAllocationController@storeGroup` | Creates `MentorGroup` |
| `PUT /admin/mentor-groups/{group}` | `admin.mentor-groups.update` | `Admin\MentorAllocationController@updateGroup` | Updates group; optional `apply_to_members` sync |
| `DELETE /admin/mentor-groups/{group}` | `admin.mentor-groups.destroy` | `Admin\MentorAllocationController@destroyGroup` | Nulls `students.mentor_group_id` then deletes group |
| `GET /admin/mentor-groups/{group}/export` | `admin.mentor-groups.export` | `Admin\MentorAllocationController@exportGroupCsv` | Streams UTF-8 BOM CSV |
| `GET /admin/mentor-allocations/escalations/export` | `admin.mentor-allocations.escalations.export` | `Admin\MentorAllocationController@exportEscalations` | Streams CSV of active `needs_escalation` students |
| `GET /my-mentees` | `my-mentees.index` | `MenteeController@index` | Roster sorted by `needs_escalation DESC, attendance_percentage ASC` |
| `GET /my-mentees/{student}` | `my-mentees.show` | `MenteeController@show` | Profile + attendance + fees + `follow_ups` timeline |
| `POST /my-mentees/{student}/notes` | `my-mentees.notes.store` | `MenteeController@addNote` | Creates polymorphic `FollowUp` on student |
| `POST /my-mentees/{student}/escalate` | `my-mentees.escalate` | `MenteeController@toggleEscalation` | Toggles `needs_escalation`, `escalated_at`, `escalated_by` |
| `POST /my-availability` | `my-availability.toggle` | `MenteeController@toggleAvailability` | Toggles `users.is_available` |
| `GET /student/login` | `student.login` | `StudentPortalController@loginPage` | Renders login view with no-cache headers |
| `POST /student/authenticate` | `student.authenticate` | `StudentPortalController@authenticate` | Enrollment + mobile auth; sets `student_portal_auth` session |
| `GET/POST /student/logout` | `student.logout` | `StudentPortalController@logout` | Logs logout, forgets session keys |
| `GET /student/dashboard` | `student.dashboard` | `StudentPortalController@dashboard` | Completeness score + pending profile requests |
| `POST /student/request-update` | `student.request.update` | `StudentPortalController@requestUpdate` | Inserts `student_profile_requests`, compresses photo to < 500 KB |
| `GET /student/data/payments` | `student.data.payments` | `StudentPortalController@getPaymentData` | Pending fees + component payment history JSON |
| `GET /student/data/attendance` | `student.data.attendance` | `StudentPortalController@getAttendanceData` | Monthly calendar with holiday/internship/low-punch rules |
| `GET /admin/student-requests` | `admin.student-requests.index` | `Admin\StudentRequestController@index` | Lists `student_profile_requests` by status |
| `POST /admin/student-requests/{id}/action` | `admin.student-requests.action` | `Admin\StudentRequestController@action` | Approve (applies changes) or reject + `NotificationService::notify()` |
| `GET /admin/student-requests/{id}/preview` | `admin.student-requests.preview` | `Admin\StudentRequestController@preview` | Serves `storage/app/{proof_file}` |
| `GET /admin/reports/students` | `admin.reports.students.index` | `Admin\StudentReportController@index` | Non-dropout student report with filters |
| `GET /admin/reports/students/export` | `admin.reports.students.export` | `Admin\StudentReportController@export` | `StudentReportExport` (XLSX) or streamed CSV |
| `GET /admin/reports/address` | `admin.reports.address.index` | `Admin\AddressReportController@index` | `UNION ALL` of students + enquiries |
| `GET /admin/reports/address/export` | `admin.reports.address.export` | `Admin\AddressReportController@export` | Streamed CSV |
| `GET /admin/reports/age` | `admin.reports.age.index` | `Admin\AgeReportController@index` | Age buckets, averages, sortable list (AJAX partial supported) |
| `GET /admin/analytics/student` | `admin.analytics.student.index` | `Admin\StudentAnalyticsController@index` | Lifecycle + engagement overview |
| `GET /admin/analytics/student/lifecycle` | `admin.analytics.student.lifecycle` | `Admin\StudentAnalyticsController@lifecycle` | Dropout risk, funnel, cohort retention |
| `GET /admin/analytics/student/engagement` | `admin.analytics.student.engagement` | `Admin\StudentAnalyticsController@engagement` | Portal engagement rate, top students, counselor conversion |

### 3.2 API Endpoints (Mobile v1 & Legacy)

**Student / Parent / Alumni API (`routes/api_v1.php`, prefix `/api/v1`):**
- `GET /me/id-card` (`abilities:student`) & `GET /parent/me/id-card` (`abilities:parent`, `parent.student`) → `StudentProfileController@idCard`
- `GET /me/update-requests` & `POST /me/update-request` (`abilities:student`) → `StudentProfileController@listUpdateRequests` / `requestUpdate` → `StudentProfileRequestService::submit()`
- `GET /documents`, `POST /documents`, `GET /documents/{document}/url` (`abilities:student`) → `StudentDocumentController` → `StudentDocumentService`
- `GET /alumni` (`ability:student,alumni`) → `StudentAlumniController@index`
- `PUT /me/career`, `POST /me/achievements` (`ability:student,alumni`) → `StudentAlumniController@updateCareer` / `storeAchievement`

**Staff API (`routes/api_v1_staff.php`, prefix `/api/v1/staff`):**
- **Documents (`permission:manage students`):** `GET /documents/pending`, `GET /students/{student}/documents`, `POST /documents/{document}/review` → `StaffDocumentController` → `StudentDocumentService`
- **Students (`permission:manage students`):** `GET/POST /students`, `GET/PUT/PATCH/DELETE /students/{student}`, `PATCH /students/{student}/status`, `POST /students/{student}/reactivate`, `GET /students/suggestions`, `GET /students/{student}/activity-logs*`, `GET /students/{student}/attendance-data` → `StaffStudentController` → `StudentDirectoryService`
  - Proxied to web `Admin\StudentController`: `bulk-actions`, `export`, `attendance-export/{format}`, `unassigned-fee-components`, `assign-fee-component`, `biometric-mapping*`
- **Extras (`permission:manage students`):** `GET /alumni`, `GET /students/{student}/confirm-dropout`, `GET /students/import-logs`, `GET /students/import-logs/{importLog}` → `StaffStudentExtrasController`
  - Proxied to web controllers: `process-dropout`, `import`, `import-logs/{importLog}/export`, `import/sample`
- **Portal Logs & Profile Requests (`role:staff|faculty|super-admin|admin|college-admin`):** `/student-portal-logs*`, `/student-requests*` → proxied to web controllers via `StaffStudentExtrasController`
- **Mentor Allocations (`permission:manage students`):** `GET /mentor-allocations`, `POST /assign`, `POST /assign-group`, `POST /unassign`, `POST/PUT/DELETE /mentor-groups*`, CSV exports → `StaffMentorAllocationController`
- **My Mentees (`role:faculty|staff|super-admin|admin|college-admin`):** `GET /my-mentees`, `GET /my-mentees/{student}`, `POST /my-mentees/{student}/notes`, `POST /my-mentees/{student}/escalate` → `StaffMenteeController` → `MenteeService`

**Legacy API (`routes/api.php` & `routes/web.php`):**
- `GET /api/students/search`, `GET /api/students/{student}` (`auth:sanctum`) → `Api\StudentController`
- `GET /api/v1/staff/students/{student}/dashboard` → `Api\StudentApiController@dashboard`
- `POST /api/v1/staff/students` → `Api\StudentApiController@store` (⚠️ missing method)

### 3.3 CLI Commands
- `php artisan student:reassign-enrollments-yearly {academic_year}` (`App\Console\Commands\ReassignEnrollmentsCommand`) — Reassigns enrollment numbers matching `/^UV-[A-Z]+-(\d{2})(\d+)$/i` to the target academic year's 2-digit start year, resolves collisions sequentially, and updates `UnifiedIdentifierService::setSequence('enrollment', $prefix, $maxSuffix)`.

### 3.4 Stub / Unused Controllers
- `app/Http/Controllers/Faculty/StudentController.php` is an empty class with no methods or routes.
- `app/Services/AnalyticsService.php` is a standalone dashboard analytics class (not wired to `StudentAnalyticsController` and contains broken imports/column names — see §13).

---

## 4. Business Logic

### 4.1 Student Lifecycle & Status Transitions
Canonical web/model statuses: `active`, `graduated`, `dropout`.

```mermaid
stateDiagram-v2
    [*] --> active : Create / Import / Admission Approval
    active --> dropout : DropoutManagementService::processDropout()
    dropout --> active : DropoutManagementService::reactivateStudent()
    active --> graduated : Status update / Bulk change_status
    graduated --> active : Status update / Bulk change_status
```

- **Dropout impact:** Scopes `scopeActive()`, `scopeDropout()`, `scopeGraduated()`, `scopeNonDropout()`. Methods `hasOutstandingFees()`, `getOverdueFees()`, `getTotalOutstandingAmount()`, `getOverdueAmount()`, `getTotalUnpaidAmount()` all return `false`/`0`/`collect()` when `status === 'dropout'`.
- **Financial preservation on dropout:** `getFinancialSummary()` returns `total_outstanding: 0`, `payment_status: 'dropout'`, `total_paid: $student->total_paid_amount`, and `final_outstanding_at_dropout: $student->final_outstanding_amount`.

### 4.2 Enrollment Numbering & Batch Transfer
- **Creation:** `EnrollmentService::generateForBatch($batch)` (or `generateForCourse($course)` when no batch exists) delegates to `UnifiedIdentifierService::generateEnrollmentNumber()`. Format: `{CollegePrefix}-{CourseCode}-{YY}{SEQ}` (3-digit zero-padded sequence).
- **Batch Transfer (`Admin\StudentController@update`):** When `batch_id` changes, a new enrollment number is generated for the new batch and all existing fee components with `status != 'paid'` are **deleted** (no automatic regeneration of new batch fees happens inside `update()`).

### 4.3 Dropout & Reactivation Logic (`DropoutManagementService`)
1. Guard: rejects if `status === 'dropout'`.
2. In `DB::beginTransaction()`:
   - Computes financial summary from `studentFees` and `payments` (`payment_type = 'component'`).
   - Updates `status = 'dropout'`, `dropout_date`, `dropout_reason`, `final_outstanding_amount`, `total_paid_amount`, `dropout_metadata` (academic info, financial snapshot, attendance summary, system info), `processed_by`, `dropout_processed_at`.
   - Appends ` [STUDENT DROPOUT - YYYY-MM-DD]` to `notes` of all `unpaid`/`partial` `student_fees`.
   - Logs activity via `logDropout()` and `logStatusChange()`.
3. Reactivation:
   - Guard: rejects if `status !== 'dropout'`.
   - Moves previous `dropout_date`, `dropout_reason`, `dropout_metadata` into `dropout_metadata.reactivation_history`.
   - Resets `status = 'active'`, clears dropout dates/amounts, strips `[STUDENT DROPOUT...]` substring from `student_fees.notes`.
   - Logs `logReactivation()` and `logStatusChange('dropout', 'active', $reason)`.

### 4.4 Attendance Calculation & "Low Attendance Holiday" Rule
Used identically in `Admin\StudentController::calculateAttendanceStatsForPeriod()` and `StudentPortalController::getAttendanceData()`:
- Days before `admission_date` (or `created_at`) or when the student has never punched in (`firstBiometricUse === null`) are marked `none` (ignored for absent calculation).
- Sundays are marked `weekend`.
- Explicit rows in `holidays` are marked `holiday`.
- **Auto-holiday rule:** Any past non-Sunday, non-explicit-holiday day with **< 10 distinct students punching in** institution-wide is treated as a holiday (`Holiday Declared`).
- If the batch has `is_on_internship = true` and the date is `>= internship_start_date`, missing records count as `internship` (treated as present in percentage numerator).
- Percentage = `(present + late + internship) / (present + late + absent + excused + internship) * 100`.
- Status bands (`Admin\StudentController`): `>= 90` excellent, `>= 75` good, `>= 60` satisfactory, `< 60` needs_improvement. (Note: helper `getAttendanceStatus()` uses `80`/`75` thresholds.)

### 4.5 Mentor Allocation & Group Inheritance
- Any active user with `is_available = true` can be assigned as a mentor (not restricted to `faculty` role).
- `Admin\MentorAllocationController::assign()` rejects unavailable mentors (`! $mentor->is_available`).
- Assigning a student to a `MentorGroup` automatically copies `group.faculty_id` → `students.mentor_id` and `group.counselor_id` → `students.counselor_id`, deactivates prior `mentor_allocations` for that academic year, and inserts a new active `mentor_allocations` history row.
- Updating a `MentorGroup` only propagates faculty/counselor changes to existing members when `apply_to_members` is truthy.
- Deleting a `MentorGroup` sets `students.mentor_group_id = null` (does not clear `mentor_id` or `counselor_id`).

### 4.6 Student Document Approval Workflow
1. Student uploads via API (`POST /api/v1/documents`) → stored on Cloudflare R2 at `students/{student_id}/documents/{uuid}.{ext}` with `status = 'pending'`.
2. Staff/Admin views pending queue (`GET /api/v1/staff/documents/pending`) or student profile (`admin.students.show`).
3. Reviewer approves or rejects (`remarks` required when `rejected`). Updates `status`, `reviewed_by`, `reviewed_at`, `remarks`.
4. `NotificationService::notify()` sends `document_reviewed` notification to the student (channel/category: `account`).
5. File access uses 60-second signed URLs (`SignedFile::url($document->r2_key, 60)`).

### 4.7 Profile Update Request Workflow
- **Allowed field groups:** `address`, `photo`, `personal` (mobile number update for `student` or `father`), `dob`.
- **Submission:**
  - *Web Portal (`StudentPortalController@requestUpdate`):* Compresses photo via GD to < 500 KB JPEG, stores at `private/temp_uploads/temp_{random40}.jpg`, rate-limited to 3+1 requests per session.
  - *Mobile API (`StudentProfileRequestService::submit`):* Stores photo without compression at `private/temp_uploads/temp_{random40}.{ext}`, notifies all users with `manage students` permission (`profile_request_submitted`, category `approvals`).
- **Moderation (`Admin\StudentRequestController@action`):**
  - **Approve:**
    - `address`: updates linked `admissions.address` (tries email lookup if `admission_id` missing); falls back to `students.village`.
    - `photo`: copies `private/temp_uploads/...` to `public/student_photos/student_{enrollment_number}_{time}.{ext}`, deletes temp file, updates `students.photo`.
    - `personal`: updates `student_mobile` or `father_mobile`.
    - `dob`: updates `students.dob`.
  - **Reject:** marks `rejected`, saves `admin_comment`, deletes temp proof file if present.
  - Both outcomes notify the student (`profile_request_reviewed`, category `account`).

### 4.8 Alumni Approval Workflow
- Students with `status = 'graduated'` appear in `/admin/alumni`.
- Admin approves (`alumni_status = 'approved'`, sets `alumni_approved_at`, `alumni_approved_by`) or rejects (`alumni_status = 'rejected'`, nulls approval columns).
- When a student updates career info via `PUT /api/v1/me/career`, if `alumni_status !== 'approved'`, it is set to `'pending'` for admin moderation.
- Only `graduated` + `approved` alumni appear in `GET /api/v1/alumni`.

---

## 5. Options & Configurations

- **Academic Year Context:** Controlled by `AcademicYearService` and `session('selected_academic_year_id')`. Global scope on `Student` was removed for performance; `scopeForCurrentAcademicYear()` is used explicitly where needed.
- **Cache Keys:**
  - `filter_dropdown_courses` (TTL: 1 day)
  - `filter_dropdown_batches_{academicYearId|all}` (TTL: 1 day)
  - `attendance_daily_counts_{Y-m}` (TTL: 300 seconds, in `StudentPortalController`)
- **Settings Keys:** `enrollment_prefix` (defaults to `'UV'` in `StudentsImport`).
- **Student Profile Completeness Weights (`StudentPortalController`):** Name (20%), Student Mobile (25%), Father Mobile (20%), Photo (20%), DOB (10%), Gender (5%). (`address` is handled in the loop but omitted from the `$fields` array.)
- **Pagination Defaults:**
  - Web Student Directory: `50`
  - Web Mentor Allocation: `30`
  - Web Biometric Mapping: `100`
  - Web Student Import Logs: `15`
  - Web Student Requests: `10`
  - Web Dropouts / Age Report: `50`
  - Web Address / Student Reports: `25` (`per_page=all|-1` supported on Student Report)
  - Mobile API Directory / Alumni: default `25`/`20`, clamped `1..50`
- **File Storage Disks:**
  - Student photos: `public` disk (`students/` on create, `student_photos/` on update & request approval)
  - Temp profile request proofs: default local disk (`private/temp_uploads/`)
  - Student documents: `r2` disk (private, 60 s signed URLs)
- **Dropdown Options:**
  - Gender: `Male`, `Female`, `Other`
  - Admission Source (Web Form): `Website`, `Social Media`, `Agent`, `Referrals`, `pro`, `list`, `Student Refer`, `Walk-in`, `Other`
  - Admission Source (Bulk Import `cleanSource`): `Call`, `Referrals`, `Online Ads`, `Social Media`, `School/College`, `Flyers/Brochures`, `Website`, `Whatsapp`, `PRO`, `List`, `Student Referral`, `just dial`
  - Certificate Types: `10th`, `Inter`
  - Payment Terms: `1`, `2`, `3`
  - Document Types: `10th`, `12th`, `aadhaar`, `tc`, `photo`, `other`

---

## 6. User Workflows

1. **Direct Student Onboarding:** Admin fills `/admin/students/create` → selects Batch, Mentor/Group, Source → system generates enrollment number, resizes photo, creates `MentorAllocation`, generates batch fee components, assigns biometric code → redirects to directory.
2. **Bulk Student Import:** Admin downloads template (`/students/import/sample`) → uploads filled Excel/CSV with Batch & `auto_create_fee_components` toggle → `StudentsImport` validates/deduplicates mobiles, creates students, generates fee components + initial payments/concessions → logs every row in `import_log_details` → redirects with summary flash & log ID.
3. **Dropout & Reactivation:** Admin clicks Dropout → reviews financial snapshot on `confirm-dropout` → submits date, reason, and `confirm_preservation` checkbox → fees frozen with dropout tag, status set to `dropout`. Later, admin can reactivate via AJAX (`reactivateStudent`).
4. **Mentor Group & Escalation Loop:** Admin creates `MentorGroup` (Faculty + Counselor) → bulk assigns cross-department students → Mentor opens `/my-mentees` (sorted by risk) → logs parent call `FollowUp` note → toggles Escalation flag → Admin filters escalation queue in `/admin/mentor-allocations?needs_escalation=1` and exports CSV.
5. **Document Verification:** Student uploads Aadhaar/TC/10th/12th in mobile app → R2 upload → Staff sees pending queue → opens signed URL → approves or rejects with remarks → Student receives push notification.
6. **Profile Change Moderation:** Student submits photo/address/mobile/DOB update via web portal or mobile app → Admin previews proof at `/admin/student-requests` → approves (auto-updates DB/moves photo) or rejects (deletes temp file) → Student receives notification.
7. **Alumni Onboarding:** Student status becomes `graduated` → appears in `/admin/alumni` → student updates employer/city/country and adds achievements via mobile app (`alumni_status = 'pending'`) → Admin approves → profile becomes visible in public-to-alumni directory (`GET /api/v1/alumni`).

---

## 7. Input & Output

- **Web Responses:** Blade views for HTML pages; JSON for AJAX endpoints (`suggestions`, `unpaid-fees`, `unassigned-fee-components`, `assign-fee-component`, `attendance-data`, `reactivate`, `activity-logs/count`, biometric bulk/auto-generate, Age Report AJAX, Student Portal AJAX); XLSX (`maatwebsite/excel`), PDF (`Barryvdh\DomPDF`), and streamed CSV downloads for exports.
- **API v1 Responses:** Envelope `{ "success": bool, "data": ..., "error": ..., "meta": ... }` via `App\Http\Responses\ApiResponse`.
- **Digital ID Card Payload (`/api/v1/me/id-card`):** Returns `student_id`, `enrollment_number`, `name`, `batch`, `course`, `photo_url`, and `qr_payload` (JSON string with `sid`, `enr`, and HMAC-SHA256 `sig` using `config('app.key')`).
- **StudentDocumentResource:** Exposes `id`, `student_id`, `type`, `mime`, `size`, `status`, `remarks`, `reviewed_at` (ISO-8601), `created_at` (ISO-8601). Does **not** expose raw `r2_key`.

---

## 8. Validations & Error Handling

| Operation | Key Validation Rules |
|---|---|
| **Create Student (Web)** | `name` required; `student_mobile` & `father_mobile` nullable, unique, regex `/^[6-9]\d{9}$/`, cannot match each other; `admission_date` `Y-m-d` required; `batch_id` required & exists; `source` in fixed enum; `gender` in `Male,Female,Other`; `photo` image `jpeg,png,jpg` max 2048 KB; `certificate_type` in `10th,Inter` required if `is_certificate_received=true`. |
| **Update Student (Web)** | Same as create plus `enrollment_number` required & unique (ignoring self); cross-field check ensuring `student_mobile` isn't another student's `father_mobile` and vice versa; `status` in `active,dropout,graduated`; `payment_terms` in `1,2,3`. |
| **Bulk Actions (Web)** | `action` in 8 allowed enums; `student_ids.*` exist in `students`; conditional `batch_id`, `status`, `mentor_id`, `mentor_group_id`, `counselor_id`. |
| **Bulk Import (`StudentsImport`)** | File max 5 MB, validated by `SecureFileValidator` (`xlsx,xls,csv`); row rules: `full_name` required, `gender` required, `admission_date` required, mobiles regex `/^[6-9]\d{9}$/`, `paid_amount`/`concession_amount`/`uniform_fee` numeric `>= 0`, `payment_method` in `Cash,Online,Cheque,Bank Transfer,UPI`. Duplicate mobiles reject the row without aborting valid rows. |
| **Process Dropout** | `dropout_date` required, `date`, `before_or_equal:today`; `reason` required, max 500; `confirm_preservation` required & `accepted`. |
| **Upload Document (API)** | `type` in `10th,12th,aadhaar,tc,photo,other`; `file` required, `mimes:pdf,jpg,jpeg,png`, max 5120 KB. |
| **Review Document (Web/API)** | `status` in `approved,rejected`; `remarks` max 500, `required_if:status,rejected`. |
| **Profile Update Request (API)** | `field_group` in `address,photo,personal,dob`; `photo` image max 2048 KB; `address` min 10 max 500; `mobile_number` `digits:10` + `mobile_type` in `student,father`; `dob` date `before:today`. |
| **Alumni Career / Achievement** | Career fields nullable strings; achievement `title` required max 255, `description` max 1500, `achieved_on` date, `is_public` boolean. |
| **Staff API Student Create/Update** | `status` in `active,inactive,graduated,dropped,suspended` (⚠️ diverges from web — see §13). |

---

## 9. Roles & Permissions

Exact middleware applied to routes (no invented permissions):

| Route Group | Middleware / Spatie Permission or Role |
|---|---|
| Web `/admin/students*`, `/admin/alumni*`, `/admin/mentor-allocations*`, `/admin/mentor-groups*` | `auth`, `permission:manage students` |
| Web `/admin/reports/students*`, `/admin/reports/address*`, `/admin/reports/age*` | `auth`, `permission:manage reports` (or group wrapper in `web.php`) |
| Web `/admin/analytics/student/*` | `auth`, `role_or_permission:super-admin\|view reports\|view analytics\|manage reports` |
| Web `/my-mentees*`, `/my-availability` | `auth` (record-level access checked in controller: assigned mentor/counselor/group staff, or `super-admin` / `manage students`) |
| Web `/admin/student-requests*`, `/admin/student-portal-logs*` | `auth` only (⚠️ **no Spatie permission/role middleware**) |
| Web `/student/*` (legacy portal) | Custom session key `student_portal_auth` (no Laravel `auth` guard) |
| Web `/student/*` (role-based group, line 1372) | `auth`, `role:student` |
| API `/api/v1/staff/students*`, `/alumni`, `/mentor-allocations*`, `/mentor-groups*`, `/documents/*` | `auth:sanctum`, `abilities:staff`, `permission:manage students` |
| API `/api/v1/staff/my-mentees*` | `auth:sanctum`, `abilities:staff`, `role:faculty\|staff\|super-admin\|admin\|college-admin` |
| API `/api/v1/staff/student-requests*`, `/student-portal-logs*` | `auth:sanctum`, `abilities:staff`, `role:staff\|faculty\|super-admin\|admin\|college-admin` |
| API `/api/v1/me/*`, `/api/v1/documents*` | `auth:sanctum`, `abilities:student` |
| API `/api/v1/alumni`, `/me/career`, `/me/achievements` | `auth:sanctum`, `ability:student,alumni` |
| API `/api/students/*` | `auth:sanctum`, `throttle:60,1` (search `30,1`) |

---

## 10. Dependencies & Integrations

- **Internal Modules:**
  - Admissions (`Admission` model linked via `admission_id`, address updates)
  - Academics (`AcademicYear`, `AcademicYearService`, `Course`, `Batch`, `PracticalGroup`)
  - Fees & Payments (`StudentFee`, `FeeStructure`, `FeeCategory`, `Payment`, `StudentConcession`, `PaymentDefaulter`, `PaymentReminder`, `ComponentPaymentService`)
  - Attendance (`Attendance`, `Holiday`, `AttendanceService`, `BiometricMappingService`)
  - Mentoring & Follow-Ups (`FollowUp` polymorphic relation, `StudentMentoringController`, `StaffMentoringController`)
  - Users & Auth (`User`, Sanctum `PersonalAccessToken`, `DeviceToken`, `ParentContact`, Spatie Permission)
  - Notifications (`NotificationService` for document review, profile request submission & review)
  - Audit Logging (`spatie/laravel-activitylog`, `StudentPortalActivityLog`)
  - Webhooks (`WebhookEnabled` trait on `Student`)
  - Identifier Generation (`UnifiedIdentifierService`)
- **External / Infrastructure Packages:**
  - `maatwebsite/excel` (imports & XLSX exports)
  - `barryvdh/laravel-dompdf` (attendance PDF export)
  - Cloudflare R2 via Laravel `r2` filesystem disk + `App\Support\SignedFile`
  - PHP GD extension (photo resizing/compression)
  - UI Avatars external API (`https://ui-avatars.com/api/...`) fallback for missing student photos

---

## 11. Database & Data Flow

### Core Tables
- **`students`:** Central entity. Key columns added across migrations:
  - Identity & contact: `name`, `email`, `enrollment_number`, `biometric_employee_code`, `gender`, `dob`, `father_name`, `student_mobile`, `father_mobile`, `mother_mobile`, `village`, `photo`.
  - Academic & source: `course_id`, `batch_id`, `admission_id`, `admission_date`, `source`, `referral_name`, `payment_terms`, `is_certificate_received`, `certificate_type`.
  - Status & dropout: `status`, `dropout_date`, `dropout_reason`, `final_outstanding_amount`, `total_paid_amount`, `dropout_metadata` (JSON), `processed_by`, `dropout_processed_at`.
  - Mentoring & escalation: `mentor_id`, `mentor_group_id`, `counselor_id`, `needs_escalation`, `escalated_at`, `escalated_by`.
  - Placement & alumni: `placement_status`, `placed_at`, `placement_designation`, `current_employer`, `job_title`, `alumni_city`, `alumni_country`, `alumni_status`, `alumni_approved_at`, `alumni_approved_by`.
  - Referral commission: `referral_commission_paid_at`, `referral_commission_amount`, `referral_payment_mode`, `referral_payment_remarks`.
- **`student_documents`:** `student_id` (FK cascade), `type`, `r2_key`, `mime`, `size`, `status` (default `pending`), `reviewed_by` (FK nullOnDelete), `reviewed_at`, `remarks`. Index: `(student_id, status)`.
- **`alumni_achievements`:** `student_id` (FK cascade), `title`, `description`, `achieved_on`, `is_public`. Index: `(student_id, is_public)`. Model `App\Models\AlumniAchievement` — `$fillable`: `['student_id', 'title', 'description', 'achieved_on', 'is_public']`; `$casts`: `achieved_on` (`date`), `is_public` (`boolean`); relation: `student(): BelongsTo` (`Student::class`); scopes: none.
- **`mentor_allocations`:** `academic_year_id`, `student_id` (cascade), `mentor_id` (cascade), `assigned_by`, `is_active`, `notes`. Indexes on `(academic_year_id, student_id)`, `(mentor_id, academic_year_id)`, `is_active`.
- **`mentor_groups`:** `name`, `academic_year_id`, `faculty_id`, `counselor_id`, `description`, `is_active`.
- **`student_profile_requests`:** `student_id` (cascade), `field_group` (enum originally `personal,address,photo`, extended with `dob` in `2026_01_20_074033`), `new_data` (JSON), `proof_file`, `status` (`pending,approved,rejected`), `admin_comment`, `processed_by`, `processed_at`.
- **`import_logs`:** `batch_id`, `batch_name`, `course_name`, `user_id`, `user_name`, `import_type`, `status`, `auto_create_invoices`, `total_rows`, `imported_count`, `skipped_count`, `rejected_count`, `invoices_created`, `invoice_errors_count`, `settings` (JSON), `summary` (JSON), `started_at`, `completed_at`.
- **`import_log_details`:** `import_log_id` (cascade), `row_data` (JSON), `student_id` (nullOnDelete), `student_name`, `status` (`imported,skipped,rejected,error`), `message`, `processed_at`.

### High-Level Data Flow
`Enquiry/Admission` OR `Direct Form` OR `Bulk Excel Import` → `Student` row + `EnrollmentService` + `StudentFee` components + `BiometricMappingService` → Operational usage (`Attendance`, `Payment`, `FollowUp`, `MentorAllocation`, `StudentDocument`, `student_profile_requests`) → Terminal transitions (`dropout` with frozen snapshot OR `graduated` + `alumni_status = approved` + `alumni_achievements`).

---

## 12. Edge Cases

1. **Global Scope Removal:** `Student` no longer applies an automatic `academic_year` global scope; queries that forget to filter by year may aggregate across historical years, while `Admin\StudentController@index` explicitly filters by batch's `academic_year_id` unless `show_all` is passed.
2. **Batch Change with Partial Payments:** On `Admin\StudentController@update`, changing `batch_id` deletes all `student_fees` where `status != 'paid'` (including `partial`!) and does not regenerate new batch fee components automatically.
3. **Never-Punched Students:** Attendance percentage calculation ignores all days as `none` if the student has zero `present`/`late` records (`is_null($firstBiometricUse)`), preventing false 0% alerts before onboarding completes.
4. **Low-Attendance Auto-Holiday:** If fewer than 10 distinct students punch in on a past weekday (not an explicit holiday), the entire day is treated as a holiday for both admin and student portal calendars.
5. **Cross-Field Mobile Collisions:** `update()` and `StudentsImport` both prevent a student's mobile from colliding with another student's `father_mobile` (and vice versa). `store()` checks uniqueness within each column and `student_mobile !== father_mobile`, but omits the cross-column DB check.
6. **Duplicate User Accounts for Mentors:** `StudentReportController` explicitly matches mentors by **name** across duplicate `users` records when filtering by `mentor_id`.
7. **Excel Numeric Dates:** `StudentsImport::parseAdmissionDate()` converts Excel serial dates via `Carbon::create(1900, 1, 1)->addDays($dateValue - 2)`.
8. **Missing `admission` on Address Request Approval:** `StudentRequestController@action` falls back to matching `Admission` by `email`, and if still missing, writes the full address into `students.village`.
9. **Dropout Duration:** `Student::getDropoutDuration()` calculates days between `admission_date` and `dropout_date`; `DropoutManagementService::generateDropoutMetadata()` calculates days between `admission_date` and `now()`.
10. **Console Logging Suppression:** `Student::shouldLogEvent()` suppresses Spatie model activity logs when running in CLI (`app()->runningInConsole()`) or unauthenticated.

---

## 13. Existing Functionality Verification

### Feature Checklist
- [x] Student Directory, filtering, stats, pagination, quick filters (`Admin\StudentController@index`)
- [x] Student Create with auto enrollment, fees, biometric code, mentor allocation (`Admin\StudentController@store`)
- [x] Student Show with fees, payments, attendance calendar, activity logs, documents, devices, parents
- [x] Student Update, Destroy, Status Update, Bulk Actions, Reset Device, Export
- [x] Manual unassigned fee component lookup & assignment
- [x] Bulk Student Import with financial columns, mobile dedup, and row-level audit logs
- [x] Biometric mapping UI, import, bulk update, auto-generate
- [x] Dropout confirmation, transactional processing with fee preservation, and reactivation
- [x] Alumni admin listing & approve/reject; mobile directory, career update, achievements (`App\Models\AlumniAchievement`: fillable, casts, `student()` relation, no scopes)
- [x] Mentor allocation & cross-department Mentor Groups with availability & escalation queue
- [x] Staff Mentee Portal (web & API) with attention sorting, notes, escalation, availability toggle
- [x] Student Document upload (R2), 60 s signed URL, staff review with notifications
- [x] Student Portal login, dashboard, payments, attendance calendar, profile update requests & admin moderation
- [x] Digital ID card API with HMAC-SHA256 QR payload
- [x] Student Report, Address Report, Age Report, and Student Analytics (overview/lifecycle/engagement)
- [x] Yearly enrollment reassignment Artisan command

### Discrepancies, Bugs & Gaps Found in Code
1. **Security — Missing Permission Middleware on Admin Routes:** In `routes/web.php` (lines 1567–1579), `/admin/student-requests*` and `/admin/student-portal-logs*` only have `middleware(['auth'])` with **no** Spatie permission or role check. Any authenticated user can access them.
2. **API Contract Violation — Blade/Redirect Returned from V1 API:** `StaffStudentController` (`bulkActions`, `export`, `exportAttendanceData`, `biometricMapping`, `importBiometricMapping`, `downloadBiometricSample`) and `StaffStudentExtrasController` (`processDropout`, `portalLogs*`, `studentRequests*`, `importStudents`) proxy directly to web controllers that return Blade views or redirects instead of `{success, data, error, meta}` JSON.
3. **Status Enum Mismatch (Web vs. Staff API):** Web `Admin\StudentController` and `DropoutManagementService` use `active, graduated, dropout`. Mobile `StaffStudentController` (`store`, `update`, `updateStatus`) validates `in:active,inactive,graduated,dropped,suspended`.
4. **Incomplete Reactivation & Mentor Logic in Staff API:**
   - `StaffStudentController::reactivate()` only runs `$student->update(['status' => 'active'])`, bypassing `DropoutManagementService::reactivateStudent()` (leaves dropout columns and fee notes dirty).
   - `StaffMentorAllocationController` does not check `users.is_available` (R2) and does not write `mentor_allocations` history rows.
5. **Missing / Miswired Controller Methods:**
   - `routes/web.php` line 436 routes `admin.students.biometric-mapping.export` to `exportBiometricMapping()`, but `Admin\StudentController` defines `exportUnmappedStudents()`.
   - `routes/web.php` line 438 routes `admin.students.biometric-mapping.sample` to `downloadBiometricMappingSample()`, which does not exist in `Admin\StudentController`.
   - `routes/web.php` line 484 routes `admin.students.activity-logs` to `getActivityLogs()`, which is `private` in `Admin\StudentController` (and expects `Student $student` rather than HTTP response).
   - `routes/web.php` line 1400 routes `POST /api/v1/staff/students` to `Api\StudentApiController@store`, which does not exist.
6. **Broken `AnalyticsService.php`:** Missing `use App\Models\User;` and `use Illuminate\Support\Facades\DB;` imports, and queries `Attendance::whereDate('date', ...)` instead of `attendance_date`.
7. **Schema vs. Model Drift (`import_logs`):** `ImportLog::$fillable` declares `auto_create_fees`, `fees_created`, `fee_errors_count`, whereas the migration created `auto_create_invoices`, `invoices_created`, `invoice_errors_count`. `StudentsImport::completeImportLog()` works around this by writing the old column names directly.
8. **Authorization Gap in `MenteeController::addNote()`:** Only allows `mentor_id === $user->id` or elevated users, rejecting assigned `counselor_id` and `mentorGroup` faculty/counselor (unlike `show()`, `toggleEscalation()`, and `MenteeService::isAssignedOrElevated()`).
9. **Dropout Views Unrouted:** `Admin\DropoutController::index()` and `show()` exist but have no routes in `routes/web.php`.
10. **Source Enum Mismatch:** `Admin\StudentController` validates `source` against `Website,Social Media,Agent,Referrals,pro,list,Student Refer,Walk-in,Other`, while `StudentsImport::cleanSource()` expects `Call,Referrals,Online Ads,Social Media,School/College,Flyers/Brochures,Website,Whatsapp,PRO,List,Student Referral,just dial`.
11. **Inconsistent Photo Directory:** `Admin\StudentController@store` saves photos to `students/`, whereas `update()` and `StudentRequestController@action` save to `student_photos/`.
12. **Dead/Incomplete Detail:** `StudentPortalController::calculateCompleteness()` checks `if ($field === 'address')` even though `address` is not in `$fields`; `Admin\StudentController@store` lacks the cross-column mobile uniqueness check present in `update()`.
