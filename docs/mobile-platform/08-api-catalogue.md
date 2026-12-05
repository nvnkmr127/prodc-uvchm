# 08. API Catalogue: Every API the Apps Need

The full list of APIs needed to run the Student app and the Staff app on the current ERP. Built from the ERP's real route table (`php artisan route:list`, **752 routes**, 2026-12-05), not from memory.

* **Student app APIs** are specified in [05 §3](./05-api-auth-and-data-model.md#3-endpoint-map-by-module). They are new: the ERP has no student-facing API today.
* **Staff app APIs** are listed below: one API for every web screen action, so the Staff app can do everything the web admin does ([07](./07-staff-app.md)).

---

## 1. Summary

| Group | Count | What happens |
| :--- | ---: | :--- |
| **Staff API from web routes** (modules S1–S13) | **508** | New `/api/v1/staff/` endpoint for each web action (§8). Logic moved into services first ([07 §2](./07-staff-app.md#the-rule-move-logic-out-of-controllers-before-exposing-it)) |
| Web form pages (`create` / `edit`) | 72 | **No API each.** Replaced by one lookups endpoint for dropdown data (§5) |
| Duplicate / alias routes | 22 | Same action under two URLs (e.g. `api/dashboard/*` and `dashboard/*`); one API covers both |
| **New staff APIs not in the ERP** | ~40 | Staff login, devices, lookups, call logs, platform admin (§5) |
| **Student app APIs** | ~60–70 | All new; see [05 §3](./05-api-auth-and-data-model.md#3-endpoint-map-by-module). Replace the 7 web student-portal routes |
| Integrations (biometric, webhooks, public enquiry) | 9 | **Keep as they are** (§6) |
| Web-only admin (backups, API tokens, webhook setup) | 44 | **No API**, on purpose (§7) |
| Login / password pages (Breeze) | 15 | Replaced by staff and student token login |
| Tools (Horizon 22, Log Viewer 15, Livewire 6, Pulse, Sanctum) | 45 | Stay web-only |
| Other inline routes (health checks, debug, small helpers) | ~31 | Helpers converted (§5); debug routes removed (§3) |

**The 508 is a one-to-one list.** When building, merge near-duplicates (for example, the 28 timetable routes or the 31 attendance-settings routes) into fewer resource endpoints. The table in §8 is the checklist that nothing was missed, not a design to copy route by route.

**By module (staff API):**

| Module | Endpoints | Module | Endpoints |
| :--- | ---: | :--- | ---: |
| S1 Dashboard, Search & Notifications | 26 | S8 HR & Payroll | 35 |
| S2 Faculty Daily Work | 9 | S9 Finance & Assets | 25 |
| S3 Admissions & Enquiries | 33 | S10 Certificates & ID Cards | 17 |
| S4 Students | 54 | S11 Reports & Analytics | 9 |
| S5 Academics | 96 | S12 Placement | 7 |
| S6 Attendance Admin | 62 | S13 System Administration | 61 |
| S7 Fees & Payments | 74 | **Total** | **508** |

By type: **217 read**, **244 write**, **30 Excel export**, **17 PDF / file**.

---

## 2. Rules for turning a web route into an API

1. **Path:** `/api/v1/staff/` + the web path without `admin/` or `api/`. Example: `admin/students/{student}` → `/api/v1/staff/students/{student}`.
2. **Permission:** the API uses **exactly the same Spatie permission or role** as the web route (shown in §8). No new access rules.
3. **Auth:** `auth:sanctum` + `abilities:staff` instead of the web session.
4. **Response:** the standard envelope `{success, data, error, meta}` ([05 §2](./05-api-auth-and-data-model.md#2-api-conventions)), using API Resources, never Blade.
5. **Validation:** reuse the web route's validation as a Form Request shared by web and API.
6. **Form pages:** `create` / `edit` routes get no API; the app loads dropdown data from `GET /api/v1/staff/lookups`.
7. **Excel exports:** the API returns the file (or a short-lived signed download URL) and the app opens the phone's share sheet. Column selection is passed as a parameter.
8. **PDFs** (receipts, certificates, ID cards, payslips): returned as a file or signed URL; never cached on the phone for fee or salary documents.
9. **Same service as web:** the API controller calls the same service class as the web controller, so both always give the same result.

---

## 3. Fix before building any API (found while building this list)

| Route | Problem | Fix |
| :--- | :--- | :--- |
| `GET /api/college-admin/academic-metrics`, `/api/college-admin/enrollment-trends`, `/api/dashboard/attendance-data` | **Open without login** (defined in `routes/web.php` inside an `api` prefix group with only `web` middleware). They return college-wide student counts, enrollment by course, batch performance and attendance charts | Add `auth` + the dashboard role, or delete if unused |
| `GET /api/dashboard/my-payment-data`, `/api/dashboard/my-activities` (same group) | Open without login; they call `auth()->user()` and crash with a 500 for anonymous callers | Same group fix |
| `GET /csrf-debug` | Marked "temporary debug route" but **live in production without login**. Returns the caller's session ID, cookie names, `app_env` and `app_debug` | Delete |
| `GET /test-route-conflict` | Debug route, public | Delete |
| `POST /api/attendance`, `POST /api/webhooks/attendance` | Point to `Api\AttendanceController@store`, which does not exist (calls fail) | Delete, or point to `markAttendance` if a device still posts there |
| `GET /api/v1/test`, `/api/v1/profile` (`Api\TestController`), `/api/v1/students/*`, `POST /api/v1/admin/students` | Already occupy `/api/v1/`, the namespace the new APIs use | Delete the test routes; move the student routes under `/api/v1/staff/` |
| `ANY /api/debug-realtime`, `GET /api/test` | Debug helpers (the first is limited to local + super-admin) | Delete before the new API goes live |

---

## 4. APIs that already exist

The ERP has 38 routes on `Api\*` controllers. None can be used by the apps as they are (mixed session/token login, mixed response shapes), but their logic is reused:

| Existing | Auth today | Becomes |
| :--- | :--- | :--- |
| `Api\AttendanceController` (today, realtime, live-feed, student, batch, stats today/weekly/monthly) | Sanctum | S6 staff attendance APIs + student `attendance/*`; logic kept |
| `Api\GlobalSearchController@search`, `Api\StudentController@search/show` | Sanctum | `GET /api/v1/staff/global-search`, `GET /api/v1/staff/students/{id}` |
| `Api\StudentApiController@dashboard/store` | Sanctum | Student `me` / dashboard and staff student create |
| `Api\CollegeAdminDashboardController`, `Api\DashboardController` | Mixed / none (see §3) | S1 dashboard APIs, behind staff auth |
| `Api\BiometricWebhookController`, `Api\InboundWebhookController@handle`, `Api\WebhookController@handleExternalLeads` | Own checks | Kept as integrations (§6) |
| `Api\ApiDocumentationController`, `Api\TestController` | Session / Sanctum | Docs stay web-only; test routes deleted (§3) |

---

## 5. New APIs that don't come from a web route

### Staff login and devices (S-A)
| Method | Endpoint | Purpose |
| :--- | :--- | :--- |
| POST | `/api/v1/staff/auth/login` | Email + password + device id/name → token, or `otp_required` for sensitive roles |
| POST | `/api/v1/staff/auth/verify-otp` | WhatsApp/SMS OTP for finance, HR, user, permission and settings roles |
| POST | `/api/v1/staff/auth/logout` | Revoke this device's token |
| GET | `/api/v1/staff/me` | User, roles, **permissions** (drives which screens the app shows), mentees |
| GET / DELETE | `/api/v1/staff/devices`, `/api/v1/staff/devices/{id}` | My devices; sign one out |
| GET / DELETE | `/api/v1/staff/users/{user}/devices` | Admin: see and sign out a lost phone (`manage users`) |
| POST / DELETE | `/api/v1/staff/devices/fcm-token` | Push notification token |
| GET / POST | `/api/v1/staff/notifications`, `/notifications/{id}/read`, `/notifications/read-all`, `/notifications/unread-count` | In-app inbox (every push is also here) |
| GET / PUT | `/api/v1/staff/notification-preferences` | Mute push categories |
| GET / POST | `/api/v1/staff/announcements` | Batch or college-wide push (`send announcements`); design in [09](./09-push-notifications.md) |
| GET | `/api/v1/staff/push/stats` | Sent / failed / phones with notifications off (`manage settings`) |
| GET | `/api/v1/app-config` | Shared with the student app; adds `latest_staff_version`, `min_staff_version`, APK URL |

### Lookups (replaces 72 form pages)
| Method | Endpoint | Purpose |
| :--- | :--- | :--- |
| GET | `/api/v1/staff/lookups?types=courses,batches,subjects,terms,classrooms,time_slots,fee_categories,leave_types,salary_components,expense_categories,asset_categories,roles,users,academic_years` | Dropdown data for every create/edit screen, filtered by the user's permissions |

Also converts these inline web helpers: `api/courses/{course}/terms`, `api/batches/{batch}/students` (S6), `api/students/{student}/payment-history` (S7), `api/admin/roles/search`, `api/admin/permissions/search` (S13), `students/search`.

### Call logs (S15)
Same shape as Ridhzo's: `calls/numbers`, `calls/caller-directory`, `calls/sync`, `calls`, `calls/stats`, `calls/{id}/note`, `calls/recordings`, `calls/{id}/recording`, `students/{id}/calls`, `enquiries/{id}/calls`. Full list in [05 §3](./05-api-auth-and-data-model.md#3-endpoint-map-by-module) and design in [07 §6](./07-staff-app.md#6-call-logs-students--parents).

### Platform admin (S14)
Admin side of the new student-app features, all in [05 §3](./05-api-auth-and-data-model.md#3-endpoint-map-by-module): course unlock and learner accounts, student device resets, document approvals, daily updates (faculty post), mentoring slots, AI question approval (Phase 7), Telugu script review and track publishing (Phase 8).

---

## 6. Integrations: keep as they are

| Route | Used by |
| :--- | :--- |
| `POST api/etimeoffice/webhook`, `/attendance`, `/punch-data` | eTimeOffice biometric push |
| `POST api/biometric/webhook`, `/realtime` | Biometric devices |
| `POST api/v1/webhooks/{slug}` | Dynamic inbound webhooks (also planned for a cloud calling service) |
| `POST api/webhooks/external-leads` | External lead sources |
| `GET/POST enquire` | Public enquiry form on the website |

---

## 7. Web-only on purpose (no API)

| Area | Routes | Why |
| :--- | ---: | :--- |
| Backups (`BackupController`: download, restore, Google Drive, settings) | 15 | A lost phone must never export or restore the database. The Staff app shows backup status only, via S13 `system-health` |
| API tokens (`ApiTokenController`) | 15 | Creating tokens and secrets stays on desktop |
| Inbound webhook setup (`InboundWebhookController`) | 11 | Secrets and field mapping |
| API docs, test controller | 3 | Developer tools |
| Horizon, Log Viewer, Pulse | 38 | Developer and server tools |

---

## 8. Staff API by module (generated from the route table)

Each row is one web action that needs an API. **Existing web action** is the controller method to call through its new service; **Permission** is copied from the web route (`staff` = any logged-in staff member).

### S1 · Dashboard, Search & Notifications — 26 endpoints

18 read · 8 write · 0 export · 0 PDF/file

| Method | Staff API endpoint | Type | Existing web action | Permission |
| :--- | :--- | :--- | :--- | :--- |
| GET | `/api/v1/staff/calendar` | Read | `UnifiedCalendarController@index` | staff |
| GET | `/api/v1/staff/college-admin/academic-metrics` | Read | `CollegeAdminDashboardController@academicMetrics` | staff |
| GET | `/api/v1/staff/college-admin/enrollment-trends` | Read | `CollegeAdminDashboardController@enrollmentTrends` | staff |
| GET | `/api/v1/staff/dashboard` | Read | `DashboardController@index` | staff |
| GET | `/api/v1/staff/dashboard/attendance-data` | Read | `CollegeAdminDashboardController@getAttendanceData` | staff |
| GET | `/api/v1/staff/dashboard/college-admin` | Read | `CollegeAdminDashboardController@index` | role:college-admin\|super-admin |
| POST | `/api/v1/staff/dashboard/metrics` | Write | `DashboardController@storeMetrics` | staff |
| GET | `/api/v1/staff/dashboard/my-activities` | Read | `CollegeAdminDashboardController@getMyActivitiesApi` | staff |
| GET | `/api/v1/staff/dashboard/my-payment-data` | Read | `CollegeAdminDashboardController@getMyPaymentData` | staff |
| GET | `/api/v1/staff/dashboard/payment-modes` | Read | `DashboardController@getPaymentModes` | role:college-admin\|super-admin |
| GET | `/api/v1/staff/dashboard/stats` | Read | `DashboardController@stats` | staff |
| GET | `/api/v1/staff/faculty/dashboard` | Read | `DashboardController@index` | role:faculty\|staff, role:staff |
| POST | `/api/v1/staff/follow-up-calendar/update` | Write | `UnifiedCalendarController@updateDate` | staff |
| GET | `/api/v1/staff/global-search` | Read | `GlobalSearchController@search` | staff |
| GET | `/api/v1/staff/notifications/dashboard` | Read | `NotificationController@dashboard` | staff |
| POST | `/api/v1/staff/notifications/mark-all-read` | Write | `NotificationController@markAllAsRead` | staff |
| POST | `/api/v1/staff/notifications/mark-read` | Write | `NotificationController@markAsRead` | staff |
| GET | `/api/v1/staff/notifications/preferences` | Read | `NotificationController@preferences` | staff |
| POST | `/api/v1/staff/notifications/preferences` | Write | `NotificationController@updatePreferences` | staff |
| GET | `/api/v1/staff/notifications/recent` | Read | `NotificationController@recent` | staff |
| GET | `/api/v1/staff/notifications/unread-count` | Read | `NotificationController@getUnreadCount` | staff |
| POST | `/api/v1/staff/notifications/{notification}/read` | Write | `NotificationController@markAsRead` | staff |
| DELETE | `/api/v1/staff/profile` | Write | `ProfileController@destroy` | staff |
| PATCH | `/api/v1/staff/profile` | Write | `ProfileController@update` | staff |
| GET | `/api/v1/staff/search` | Read | `GlobalSearchController@search` | staff |
| GET | `/api/v1/staff/server-time` | Read | `CollegeAdminDashboardController@getServerTime` | staff |

### S2 · Faculty Daily Work — 9 endpoints

4 read · 5 write · 0 export · 0 PDF/file

| Method | Staff API endpoint | Type | Existing web action | Permission |
| :--- | :--- | :--- | :--- | :--- |
| GET | `/api/v1/staff/faculty/my-leave` | Read | `LeaveApplicationController@facultyIndex` | role:faculty\|staff |
| POST | `/api/v1/staff/faculty/my-leave` | Write | `LeaveApplicationController@store` | role:faculty\|staff |
| GET | `/api/v1/staff/leave-applications` | Read | `LeaveApplicationController@adminIndex` | manage hr |
| POST | `/api/v1/staff/leave-applications/{application}/update-status` | Write | `LeaveApplicationController@updateStatus` | manage hr |
| POST | `/api/v1/staff/my-availability` | Write | `MenteeController@toggleAvailability` | staff |
| GET | `/api/v1/staff/my-mentees` | Read | `MenteeController@index` | staff |
| GET | `/api/v1/staff/my-mentees/{student}` | Read | `MenteeController@show` | staff |
| POST | `/api/v1/staff/my-mentees/{student}/escalate` | Write | `MenteeController@toggleEscalation` | staff |
| POST | `/api/v1/staff/my-mentees/{student}/notes` | Write | `MenteeController@addNote` | staff |

### S3 · Admissions & Enquiries — 33 endpoints

12 read · 18 write · 2 export · 1 PDF/file

| Method | Staff API endpoint | Type | Existing web action | Permission |
| :--- | :--- | :--- | :--- | :--- |
| GET | `/api/v1/staff/admissions` | Read | `AdmissionController@index` | manage admissions |
| POST | `/api/v1/staff/admissions/finalize` | Write | `AdmissionController@finalizeAndApprove` | manage admissions |
| GET | `/api/v1/staff/admissions/{admission}` | Read | `AdmissionController@show` | manage admissions |
| POST | `/api/v1/staff/admissions/{admission}/approve` | Write | `AdmissionController@approve` | manage admissions |
| POST | `/api/v1/staff/admissions/{admission}/follow-ups` | Write | `AdmissionController@addFollowUp` | manage admissions |
| POST | `/api/v1/staff/admissions/{admission}/reject` | Write | `AdmissionController@reject` | manage admissions |
| GET | `/api/v1/staff/enquiries` | Read | `EnquiryController@index` | manage admissions |
| POST | `/api/v1/staff/enquiries` | Write | `EnquiryController@store` | manage admissions |
| GET | `/api/v1/staff/enquiries/ajax-search` | Read | `EnquiryController@ajaxSearch` | manage admissions |
| POST | `/api/v1/staff/enquiries/bulk-assign` | Write | `EnquiryController@bulkAssign` | manage admissions |
| POST | `/api/v1/staff/enquiries/bulk-delete` | Write | `EnquiryController@bulkDelete` | manage admissions |
| POST | `/api/v1/staff/enquiries/bulk-update` | Write | `EnquiryController@bulkUpdate` | manage admissions |
| GET | `/api/v1/staff/enquiries/check-mobile` | Read | `EnquiryController@checkMobile` | manage admissions |
| GET | `/api/v1/staff/enquiries/export` | Excel export | `EnquiryController@export` | manage admissions |
| GET | `/api/v1/staff/enquiries/export-selected` | Excel export | `EnquiryController@exportSelected` | manage admissions |
| GET | `/api/v1/staff/enquiries/facebook-leads` | Read | `EnquiryController@facebookLeads` | manage admissions |
| POST | `/api/v1/staff/enquiries/import` | Write | `EnquiryController@import` | manage admissions |
| GET | `/api/v1/staff/enquiries/import/sample` | PDF / file | `EnquiryController@downloadSample` | manage admissions |
| DELETE | `/api/v1/staff/enquiries/{enquiry}` | Write | `EnquiryController@destroy` | manage admissions |
| GET | `/api/v1/staff/enquiries/{enquiry}` | Read | `EnquiryController@show` | manage admissions |
| PUT/PATCH | `/api/v1/staff/enquiries/{enquiry}` | Write | `EnquiryController@update` | manage admissions |
| GET | `/api/v1/staff/enquiries/{enquiry}/convert` | Read | `EnquiryController@convertToAdmission` | manage admissions |
| POST | `/api/v1/staff/enquiries/{enquiry}/follow-ups` | Write | `EnquiryController@addFollowUp` | manage admissions |
| POST | `/api/v1/staff/enquiries/{enquiry}/quick-update` | Write | `EnquiryController@quickUpdate` | manage admissions |
| GET | `/api/v1/staff/follow-up-calendar` | Read | `FollowUpCalendarController@index` | staff |
| GET | `/api/v1/staff/reports/referrals` | Read | `ReferralReportController@index` | manage reports |
| POST | `/api/v1/staff/reports/referrals/bulk-pay` | Write | `ReferralReportController@bulkMarkCommissionPaid` | manage reports |
| POST | `/api/v1/staff/reports/referrals/{student}/mark-commission-paid` | Write | `ReferralReportController@markCommissionPaid` | manage reports |
| GET | `/api/v1/staff/visitors` | Read | `VisitorController@index` | manage admissions |
| POST | `/api/v1/staff/visitors` | Write | `VisitorController@store` | manage admissions |
| DELETE | `/api/v1/staff/visitors/{visitor}` | Write | `VisitorController@destroy` | manage admissions |
| GET | `/api/v1/staff/visitors/{visitor}` | Read | `VisitorController@show` | manage admissions |
| PUT/PATCH | `/api/v1/staff/visitors/{visitor}` | Write | `VisitorController@update` | manage admissions |

### S4 · Students — 54 endpoints

25 read · 20 write · 7 export · 2 PDF/file

| Method | Staff API endpoint | Type | Existing web action | Permission |
| :--- | :--- | :--- | :--- | :--- |
| GET | `/api/v1/staff/alumni` | Read | `AlumniController@index` | manage students |
| GET | `/api/v1/staff/get-batches-for-course/{course}` | Read | `StudentController@getBatchesForCourse` | manage students |
| GET | `/api/v1/staff/mentor-allocations` | Read | `MentorAllocationController@index` | manage students |
| POST | `/api/v1/staff/mentor-allocations/assign` | Write | `MentorAllocationController@assign` | manage students |
| POST | `/api/v1/staff/mentor-allocations/assign-group` | Write | `MentorAllocationController@assignGroup` | manage students |
| GET | `/api/v1/staff/mentor-allocations/escalations/export` | Excel export | `MentorAllocationController@exportEscalations` | manage students |
| POST | `/api/v1/staff/mentor-allocations/unassign` | Write | `MentorAllocationController@unassign` | manage students |
| POST | `/api/v1/staff/mentor-groups` | Write | `MentorAllocationController@storeGroup` | manage students |
| DELETE | `/api/v1/staff/mentor-groups/{group}` | Write | `MentorAllocationController@destroyGroup` | manage students |
| PUT | `/api/v1/staff/mentor-groups/{group}` | Write | `MentorAllocationController@updateGroup` | manage students |
| GET | `/api/v1/staff/mentor-groups/{group}/export` | Excel export | `MentorAllocationController@exportGroupCsv` | manage students |
| GET | `/api/v1/staff/student-portal-logs` | Read | `StudentPortalLogsController@index` | staff |
| GET | `/api/v1/staff/student-portal-logs/dashboard` | Read | `StudentPortalLogsController@dashboard` | staff |
| GET | `/api/v1/staff/student-portal-logs/export` | Excel export | `StudentPortalLogsController@export` | staff |
| GET | `/api/v1/staff/student-portal-logs/stats` | Read | `StudentPortalLogsController@getStats` | staff |
| GET | `/api/v1/staff/student-portal-logs/{id}` | Read | `StudentPortalLogsController@show` | staff |
| GET | `/api/v1/staff/student-requests` | Read | `StudentRequestController@index` | staff |
| POST | `/api/v1/staff/student-requests/{id}/action` | Write | `StudentRequestController@action` | staff |
| GET | `/api/v1/staff/student-requests/{id}/preview` | Read | `StudentRequestController@preview` | staff |
| GET | `/api/v1/staff/students` | Read | `StudentController@index` | manage students |
| POST | `/api/v1/staff/students` | Write | `StudentController@store` | manage students |
| GET | `/api/v1/staff/students/biometric-mapping` | Read | `StudentController@biometricMapping` | manage students |
| GET | `/api/v1/staff/students/biometric-mapping-test` | Read | `StudentController@biometricMapping` | staff |
| POST | `/api/v1/staff/students/biometric-mapping/auto-generate` | Write | `StudentController@autoGenerateBiometricMapping` | manage students |
| POST | `/api/v1/staff/students/biometric-mapping/bulk` | Write | `StudentController@bulkUpdateBiometricMapping` | manage students |
| GET | `/api/v1/staff/students/biometric-mapping/export` | Excel export | `StudentController@exportBiometricMapping` | manage students |
| POST | `/api/v1/staff/students/biometric-mapping/import` | Write | `StudentController@importBiometricMapping` | manage students |
| GET | `/api/v1/staff/students/biometric-mapping/sample` | PDF / file | `StudentController@downloadBiometricMappingSample` | manage students |
| POST | `/api/v1/staff/students/bulk-actions` | Write | `StudentController@bulkActions` | manage students |
| GET | `/api/v1/staff/students/export` | Excel export | `StudentController@export` | manage students |
| POST | `/api/v1/staff/students/import` | Write | `StudentImportController@store` | manage students |
| GET | `/api/v1/staff/students/import-logs` | Read | `StudentImportController@importLogs` | manage students |
| GET | `/api/v1/staff/students/import-logs/{importLog}` | Read | `StudentImportController@showImportLog` | manage students |
| GET | `/api/v1/staff/students/import-logs/{importLog}/export` | Excel export | `StudentImportController@exportImportLog` | manage students |
| GET | `/api/v1/staff/students/import/sample` | PDF / file | `StudentImportController@downloadSample` | manage students |
| GET | `/api/v1/staff/students/suggestions` | Read | `StudentController@getSuggestions` | manage students |
| DELETE | `/api/v1/staff/students/{student}` | Write | `StudentController@destroy` | manage students |
| GET | `/api/v1/staff/students/{student}` | Read | `StudentController@show` | manage students |
| PUT/PATCH | `/api/v1/staff/students/{student}` | Write | `StudentController@update` | manage students |
| GET | `/api/v1/staff/students/{student}/activity-logs` | Read | `StudentController@getActivityLogs` | manage students |
| GET | `/api/v1/staff/students/{student}/activity-logs/count` | Read | `StudentController@getActivityLogsCount` | manage students |
| POST | `/api/v1/staff/students/{student}/assign-fee-component` | Write | `StudentController@assignFeeComponent` | manage students |
| GET | `/api/v1/staff/students/{student}/attendance-data` | Read | `StudentController@getAttendanceData` | manage students |
| POST | `/api/v1/staff/students/{student}/attendance-export/{format}` | Excel export | `StudentController@exportAttendanceData` | manage students |
| GET | `/api/v1/staff/students/{student}/confirm-dropout` | Read | `DropoutController@confirmDropout` | manage students |
| POST | `/api/v1/staff/students/{student}/process-dropout` | Write | `DropoutController@processDropout` | manage students |
| POST | `/api/v1/staff/students/{student}/reactivate` | Write | `StudentController@reactivateStudent` | manage students |
| PATCH | `/api/v1/staff/students/{student}/status` | Write | `StudentController@updateStatus` | manage students |
| GET | `/api/v1/staff/students/{student}/unassigned-fee-components` | Read | `StudentController@getUnassignedFeeComponents` | manage students |
| GET | `/api/v1/staff/students/{student}/unpaid-fees` | Read | `StudentController@getUnpaidFees` | staff |
| POST | `/api/v1/staff/v1/admin/students` | Write | `StudentApiController@store` | manage students |
| GET | `/api/v1/staff/v1/students/search` | Read | `StudentController@search` | staff |
| GET | `/api/v1/staff/v1/students/{student}` | Read | `StudentController@show` | staff |
| GET | `/api/v1/staff/v1/students/{student}/dashboard` | Read | `StudentApiController@dashboard` | staff |

### S5 · Academics — 96 endpoints

35 read · 52 write · 4 export · 5 PDF/file

| Method | Staff API endpoint | Type | Existing web action | Permission |
| :--- | :--- | :--- | :--- | :--- |
| POST | `/api/v1/staff/academic-year/switch` | Write | `AcademicYearController@switch` | staff |
| GET | `/api/v1/staff/academic-years` | Read | `AcademicYearController@index` | staff |
| POST | `/api/v1/staff/academic-years` | Write | `AcademicYearController@store` | staff |
| POST | `/api/v1/staff/academic-years/{academicYear}/set-current` | Write | `AcademicYearController@setCurrent` | staff |
| DELETE | `/api/v1/staff/academic-years/{academic_year}` | Write | `AcademicYearController@destroy` | staff |
| GET | `/api/v1/staff/academic-years/{academic_year}` | Read | `AcademicYearController@show` | staff |
| PUT/PATCH | `/api/v1/staff/academic-years/{academic_year}` | Write | `AcademicYearController@update` | staff |
| GET | `/api/v1/staff/batches` | Read | `BatchController@index` | manage courses |
| POST | `/api/v1/staff/batches` | Write | `BatchController@store` | manage courses |
| DELETE | `/api/v1/staff/batches/{batch}` | Write | `BatchController@destroy` | manage courses |
| GET | `/api/v1/staff/batches/{batch}` | Read | `BatchController@show` | manage courses |
| PUT/PATCH | `/api/v1/staff/batches/{batch}` | Write | `BatchController@update` | manage courses |
| POST | `/api/v1/staff/batches/{batch}/graduate` | Write | `BatchController@graduate` | manage courses |
| GET | `/api/v1/staff/batches/{batch}/manage-students` | Read | `BatchController@manageStudents` | manage courses |
| GET | `/api/v1/staff/batches/{batch}/practical-groups` | Read | `TimetableController@getBatchPracticalGroups` | manage courses |
| POST | `/api/v1/staff/batches/{batch}/sync-students` | Write | `BatchController@syncStudents` | manage courses |
| POST | `/api/v1/staff/batches/{batch}/toggle-internship` | Write | `BatchController@toggleInternship` | manage courses |
| GET | `/api/v1/staff/classrooms` | Read | `ClassroomController@index` | manage timetable |
| POST | `/api/v1/staff/classrooms` | Write | `ClassroomController@store` | manage timetable |
| DELETE | `/api/v1/staff/classrooms/{classroom}` | Write | `ClassroomController@destroy` | manage timetable |
| GET | `/api/v1/staff/classrooms/{classroom}` | Read | `ClassroomController@show` | manage timetable |
| PUT/PATCH | `/api/v1/staff/classrooms/{classroom}` | Write | `ClassroomController@update` | manage timetable |
| DELETE | `/api/v1/staff/course-terms/{term}` | Write | `CourseStructureController@destroy` | manage courses |
| GET | `/api/v1/staff/courses` | Read | `CourseController@index` | manage courses |
| POST | `/api/v1/staff/courses` | Write | `CourseController@store` | manage courses |
| DELETE | `/api/v1/staff/courses/{course}` | Write | `CourseController@destroy` | manage courses |
| GET | `/api/v1/staff/courses/{course}` | Read | `CourseController@show` | manage courses |
| PUT/PATCH | `/api/v1/staff/courses/{course}` | Write | `CourseController@update` | manage courses |
| GET | `/api/v1/staff/courses/{course}/lab-prerequisites` | Read | `TimetableController@getLabPrerequisites` | manage courses |
| GET | `/api/v1/staff/courses/{course}/structure` | Read | `CourseStructureController@show` | manage courses |
| POST | `/api/v1/staff/courses/{course}/structure` | Write | `CourseStructureController@store` | manage courses |
| PUT | `/api/v1/staff/courses/{course}/subjects` | Write | `CourseSubjectController@update` | manage courses |
| GET | `/api/v1/staff/courses/{course}/terms` | Read | `TimetableController@getCourseTerms` | manage courses |
| GET | `/api/v1/staff/events` | Read | `EventController@index` | manage timetable |
| POST | `/api/v1/staff/events` | Write | `EventController@store` | manage timetable |
| DELETE | `/api/v1/staff/events/{event}` | Write | `EventController@destroy` | manage timetable |
| GET | `/api/v1/staff/events/{event}` | Read | `EventController@show` | manage timetable |
| PUT/PATCH | `/api/v1/staff/events/{event}` | Write | `EventController@update` | manage timetable |
| PUT | `/api/v1/staff/faculty/{user}/subjects` | Write | `FacultySubjectController@update` | manage hr |
| GET | `/api/v1/staff/holidays` | Read | `HolidayController@index` | manage timetable |
| POST | `/api/v1/staff/holidays` | Write | `HolidayController@store` | manage timetable |
| DELETE | `/api/v1/staff/holidays/{holiday}` | Write | `HolidayController@destroy` | manage timetable |
| GET | `/api/v1/staff/holidays/{holiday}` | Read | `HolidayController@show` | manage timetable |
| PUT/PATCH | `/api/v1/staff/holidays/{holiday}` | Write | `HolidayController@update` | manage timetable |
| GET | `/api/v1/staff/lab-allocation` | Read | `LabAllocationController@index` | role:admin\|super-admin, manage lab allocation |
| POST | `/api/v1/staff/lab-allocation/automate` | Write | `LabAllocationController@automate` | role:admin\|super-admin, manage lab allocation |
| GET | `/api/v1/staff/lab-allocation/excel/{batch}` | Excel export | `LabAllocationController@generateExcel` | role:admin\|super-admin, manage lab allocation |
| POST | `/api/v1/staff/lab-allocation/group/{group}/add` | Write | `LabAllocationController@addStudentToGroup` | role:admin\|super-admin, manage lab allocation |
| GET | `/api/v1/staff/lab-allocation/group/{group}/manage` | Read | `LabAllocationController@manageGroup` | role:admin\|super-admin, manage lab allocation |
| DELETE | `/api/v1/staff/lab-allocation/group/{group}/remove/{student}` | Write | `LabAllocationController@removeStudentFromGroup` | role:admin\|super-admin, manage lab allocation |
| GET | `/api/v1/staff/lab-allocation/pdf/all` | PDF / file | `LabAllocationController@generateAllBatchesPDF` | role:admin\|super-admin, manage lab allocation |
| GET | `/api/v1/staff/lab-allocation/pdf/students/all` | PDF / file | `LabAllocationController@generateAllBatchesStudentsPDF` | role:admin\|super-admin, manage lab allocation |
| GET | `/api/v1/staff/lab-allocation/pdf/students/{batch}` | PDF / file | `LabAllocationController@generateStudentsPDF` | role:admin\|super-admin, manage lab allocation |
| GET | `/api/v1/staff/lab-allocation/pdf/{batch}` | PDF / file | `LabAllocationController@generatePDF` | role:admin\|super-admin, manage lab allocation |
| GET | `/api/v1/staff/subjects` | Read | `SubjectController@index` | manage courses |
| POST | `/api/v1/staff/subjects` | Write | `SubjectController@store` | manage courses |
| DELETE | `/api/v1/staff/subjects/{subject}` | Write | `SubjectController@destroy` | manage courses |
| GET | `/api/v1/staff/subjects/{subject}` | Read | `SubjectController@show` | manage courses |
| PUT/PATCH | `/api/v1/staff/subjects/{subject}` | Write | `SubjectController@update` | manage courses |
| POST | `/api/v1/staff/subjects/{subject}/assign-faculty` | Write | `SubjectController@assignFaculty` | manage courses |
| GET | `/api/v1/staff/subjects/{subject}/faculty-data` | Read | `SubjectController@getFacultyData` | manage courses |
| POST | `/api/v1/staff/subjects/{subject}/remove-faculty` | Write | `SubjectController@removeFaculty` | manage courses |
| GET | `/api/v1/staff/test-lab-generation` | Read | `TimetableController@testLabGeneration` | staff |
| GET | `/api/v1/staff/time-slots` | Read | `TimeSlotController@index` | manage timetable |
| POST | `/api/v1/staff/time-slots` | Write | `TimeSlotController@store` | manage timetable |
| GET | `/api/v1/staff/time-slots/api/dropdown` | Read | `TimeSlotController@getForDropdown` | manage timetable |
| POST | `/api/v1/staff/time-slots/bulk-action` | Write | `TimeSlotController@bulkAction` | manage timetable |
| GET | `/api/v1/staff/time-slots/export/csv` | Excel export | `TimeSlotController@export` | manage timetable |
| POST | `/api/v1/staff/time-slots/generate/bulk` | Write | `TimeSlotController@generateSlots` | manage timetable |
| GET | `/api/v1/staff/time-slots/generate/form` | Read | `TimeSlotController@showGenerateForm` | manage timetable |
| DELETE | `/api/v1/staff/time-slots/{time_slot}` | Write | `TimeSlotController@destroy` | manage timetable |
| GET | `/api/v1/staff/time-slots/{time_slot}` | Read | `TimeSlotController@show` | manage timetable |
| PUT/PATCH | `/api/v1/staff/time-slots/{time_slot}` | Write | `TimeSlotController@update` | manage timetable |
| POST | `/api/v1/staff/timetable` | Write | `TimetableController@store` | manage timetable |
| POST | `/api/v1/staff/timetable/bulk-delete` | Write | `TimetableController@bulkDelete` | manage timetable |
| POST | `/api/v1/staff/timetable/bulk-move` | Write | `TimetableController@bulkMove` | manage timetable |
| DELETE | `/api/v1/staff/timetable/class/{id}` | Write | `TimetableController@deleteClass` | manage timetable |
| GET | `/api/v1/staff/timetable/conflicts` | Read | `TimetableController@conflicts` | manage timetable |
| GET | `/api/v1/staff/timetable/events` | Read | `TimetableController@events` | manage timetable |
| GET | `/api/v1/staff/timetable/export/{format}` | Excel export | `TimetableController@export` | manage timetable |
| POST | `/api/v1/staff/timetable/generate` | Write | `TimetableController@generate` | manage timetable |
| POST | `/api/v1/staff/timetable/generate-lab` | Write | `TimetableController@generateLab` | manage timetable |
| GET | `/api/v1/staff/timetable/hub` | Read | `TimetableController@hub` | manage timetable |
| GET | `/api/v1/staff/timetable/hub/pdf` | Excel export | `TimetableController@exportPdf` | manage timetable |
| POST | `/api/v1/staff/timetable/manual-update` | Write | `TimetableController@manualUpdate` | manage timetable |
| POST | `/api/v1/staff/timetable/move` | Write | `TimetableController@move` | manage timetable |
| GET | `/api/v1/staff/timetable/pdf` | PDF / file | `TimetableController@generatePdf` | manage timetable |
| POST | `/api/v1/staff/timetable/quick-schedule` | Write | `TimetableController@quickSchedule` | manage timetable |
| GET | `/api/v1/staff/timetable/reports/conflicts` | Read | `TimetableController@conflictReport` | manage timetable |
| GET | `/api/v1/staff/timetable/reports/utilization` | Read | `TimetableController@utilizationReport` | manage timetable |
| GET | `/api/v1/staff/timetable/today` | Read | `TimetableController@today` | manage timetable |
| DELETE | `/api/v1/staff/timetable/{id}` | Write | `TimetableController@deleteClass` | manage timetable |
| DELETE | `/api/v1/staff/timetable/{timetable}` | Write | `TimetableController@destroy` | manage timetable |
| GET | `/api/v1/staff/timetable/{timetable}` | Read | `TimetableController@show` | manage timetable |
| PUT | `/api/v1/staff/timetable/{timetable}` | Write | `TimetableController@update` | manage timetable |
| GET | `/api/v1/staff/v1/admin/batches` | Read | `BatchController@apiGetStudents` | manage students |

### S6 · Attendance Admin — 62 endpoints

35 read · 20 write · 6 export · 1 PDF/file

| Method | Staff API endpoint | Type | Existing web action | Permission |
| :--- | :--- | :--- | :--- | :--- |
| POST | `/api/v1/staff/attendance` | Write | `AttendanceController@store` | staff |
| GET | `/api/v1/staff/attendance/batch/{batch}` | Read | `AttendanceController@getBatchAttendance` | staff |
| GET | `/api/v1/staff/attendance/dashboard` | Read | `AttendanceSettingsController@dashboard` | role:super-admin\|admin\|college-admin\|staff |
| GET | `/api/v1/staff/attendance/dashboard/absent-students` | Read | `AttendanceSettingsController@getAbsentStudentsAjax` | role:super-admin\|college-admin\|staff |
| POST | `/api/v1/staff/attendance/dashboard/bulk-mark-present` | Write | `AttendanceSettingsController@bulkMarkPresent` | role:super-admin\|college-admin\|staff |
| POST | `/api/v1/staff/attendance/dashboard/mark-present` | Write | `AttendanceSettingsController@markStudentPresent` | role:super-admin\|college-admin\|staff |
| GET | `/api/v1/staff/attendance/dashboard/recent-activity` | Read | `AttendanceSettingsController@getRecentActivityAjax` | role:super-admin\|college-admin\|staff |
| GET | `/api/v1/staff/attendance/dashboard/stats` | Read | `AttendanceSettingsController@getTodayStatsAjax` | role:super-admin\|college-admin\|staff |
| GET | `/api/v1/staff/attendance/dashboard/today` | Read | `AttendanceSettingsController@getTodayDashboard` | role:super-admin\|admin\|college-admin\|staff |
| GET | `/api/v1/staff/attendance/dashboard/weekly` | Read | `AttendanceSettingsController@getWeeklyStats` | role:super-admin\|admin\|college-admin\|staff |
| POST | `/api/v1/staff/attendance/export/custom` | Excel export | `AttendanceSettingsController@exportAttendanceData` | role:super-admin\|admin\|college-admin\|staff |
| GET | `/api/v1/staff/attendance/export/sync-logs` | Excel export | `AttendanceSettingsController@exportSyncLogs` | role:super-admin\|admin\|college-admin\|staff |
| GET | `/api/v1/staff/attendance/export/today` | Excel export | `AttendanceSettingsController@exportTodayAttendance` | role:super-admin\|admin\|college-admin\|staff |
| GET | `/api/v1/staff/attendance/import` | Read | `AttendanceImportController@show` | role:admin\|super-admin, manage attendance |
| POST | `/api/v1/staff/attendance/import` | Write | `AttendanceImportController@store` | role:admin\|super-admin, manage attendance |
| GET | `/api/v1/staff/attendance/import/sample` | PDF / file | `AttendanceImportController@downloadSample` | role:admin\|super-admin, manage attendance |
| GET | `/api/v1/staff/attendance/leaderboard` | Read | `AttendanceSettingsController@getAttendanceLeaderboard` | view attendance\|manage attendance |
| GET | `/api/v1/staff/attendance/live-feed` | Read | `AttendanceController@getLiveFeed` | staff |
| GET | `/api/v1/staff/attendance/realtime` | Read | `AttendanceController@getRealTimeData` | staff |
| GET | `/api/v1/staff/attendance/settings` | Read | `AttendanceSettingsController@index` | role:super-admin\|admin\|college-admin\|staff |
| GET | `/api/v1/staff/attendance/settings/etimeoffice` | Read | `AttendanceSettingsController@getETimeOfficeSettings` | role:super-admin\|admin\|college-admin\|staff |
| POST | `/api/v1/staff/attendance/settings/etimeoffice` | Write | `AttendanceSettingsController@updateETimeOfficeSettings` | role:super-admin\|admin\|college-admin\|staff |
| POST | `/api/v1/staff/attendance/settings/etimeoffice/pull-data` | Write | `AttendanceSettingsController@pullETimeOfficeData` | role:super-admin\|admin\|college-admin\|staff |
| GET | `/api/v1/staff/attendance/settings/etimeoffice/setup-recommendations` | Read | `AttendanceSettingsController@getSetupRecommendations` | role:super-admin\|admin\|college-admin\|staff |
| GET | `/api/v1/staff/attendance/settings/etimeoffice/stats` | Read | `AttendanceSettingsController@getBiometricStats` | role:super-admin\|admin\|college-admin\|staff |
| POST | `/api/v1/staff/attendance/settings/etimeoffice/sync` | Write | `AttendanceSettingsController@triggerManualSync` | role:super-admin\|admin\|college-admin\|staff |
| GET | `/api/v1/staff/attendance/settings/etimeoffice/sync-history` | Read | `AttendanceSettingsController@getSyncHistory` | role:super-admin\|admin\|college-admin\|staff |
| GET | `/api/v1/staff/attendance/settings/etimeoffice/sync-status` | Read | `AttendanceSettingsController@getSyncStatus` | role:super-admin\|admin\|college-admin\|staff |
| POST | `/api/v1/staff/attendance/settings/etimeoffice/test-auth-formats` | Write | `AttendanceSettingsController@testAuthFormats` | role:super-admin\|admin\|college-admin\|staff |
| POST | `/api/v1/staff/attendance/settings/etimeoffice/test-connection` | Write | `AttendanceSettingsController@testETimeOfficeConnection` | role:super-admin\|admin\|college-admin\|staff |
| GET | `/api/v1/staff/attendance/settings/etimeoffice/test-data-format` | Read | `AttendanceSettingsController@testETimeOfficeDataFormat` | role:super-admin\|admin\|college-admin\|staff |
| GET | `/api/v1/staff/attendance/settings/etimeoffice/validate-config` | Read | `AttendanceSettingsController@validateConfiguration` | role:super-admin\|admin\|college-admin\|staff |
| POST | `/api/v1/staff/attendance/settings/test-sync` | Write | `AttendanceSettingsController@testSync` | role:admin\|super-admin, manage attendance |
| POST | `/api/v1/staff/attendance/settings/trigger-sync` | Write | `AttendanceSettingsController@triggerManualSync` | role:admin\|super-admin, manage attendance |
| POST | `/api/v1/staff/attendance/settings/update` | Write | `AttendanceSettingsController@update` | role:super-admin\|admin\|college-admin\|staff |
| GET | `/api/v1/staff/attendance/single` | Read | `SingleAttendanceController@index` | view attendance |
| GET | `/api/v1/staff/attendance/single/calendar` | Read | `SingleAttendanceController@getCalendar` | view attendance |
| POST | `/api/v1/staff/attendance/single/store` | Write | `SingleAttendanceController@store` | view attendance |
| GET | `/api/v1/staff/attendance/single/students` | Read | `SingleAttendanceController@getStudents` | view attendance |
| GET | `/api/v1/staff/attendance/stats/monthly` | Read | `AttendanceController@getMonthlyStats` | staff |
| GET | `/api/v1/staff/attendance/stats/today` | Read | `AttendanceController@getTodayStats` | staff |
| GET | `/api/v1/staff/attendance/stats/weekly` | Read | `AttendanceController@getWeeklyStats` | staff |
| GET | `/api/v1/staff/attendance/student/{student}` | Read | `AttendanceController@getStudentAttendance` | staff |
| POST | `/api/v1/staff/attendance/test-rules` | Write | `AttendanceSettingsController@testRules` | role:super-admin\|admin\|college-admin\|staff |
| GET | `/api/v1/staff/attendance/today` | Read | `AttendanceController@getTodayAttendance` | staff |
| GET | `/api/v1/staff/daily-attendance` | Read | `DailyAttendanceController@index` | role:admin\|super-admin, manage attendance |
| POST | `/api/v1/staff/daily-attendance` | Write | `DailyAttendanceController@store` | role:admin\|super-admin, manage attendance |
| GET | `/api/v1/staff/daily-attendance/batches/{batch}/students` | Read | `DailyAttendanceController@getBatchStudents` | role:admin\|super-admin, manage attendance |
| GET | `/api/v1/staff/daily-attendance/show` | Read | `DailyAttendanceController@show` | role:admin\|super-admin, manage attendance |
| POST | `/api/v1/staff/daily-attendance/student-bulk-store` | Write | `DailyAttendanceController@storeStudentBulkAttendance` | role:admin\|super-admin, manage attendance |
| GET | `/api/v1/staff/daily-attendance/student-month/{student}` | Read | `DailyAttendanceController@getStudentMonthAttendance` | role:admin\|super-admin, manage attendance |
| DELETE | `/api/v1/staff/daily-attendance/{id}` | Write | `DailyAttendanceController@destroy` | role:admin\|super-admin, manage attendance |
| PUT | `/api/v1/staff/daily-attendance/{id}` | Write | `DailyAttendanceController@update` | role:admin\|super-admin, manage attendance |
| GET | `/api/v1/staff/faculty-attendance` | Read | `FacultyAttendanceController@index` | role:super-admin\|college-admin\|staff |
| GET | `/api/v1/staff/faculty-attendance/export/{format}` | Excel export | `FacultyAttendanceController@export` | role:super-admin\|college-admin\|staff |
| POST | `/api/v1/staff/notifications/attendance/settings/test-auth-formats` | Write | `AttendanceSettingsController@testAuthFormats` | staff |
| GET | `/api/v1/staff/reports/attendance` | Read | `AttendanceReportController@index` | manage reports |
| GET | `/api/v1/staff/reports/attendance/export` | Excel export | `AttendanceReportController@export` | manage reports |
| GET | `/api/v1/staff/reports/faculty-attendance` | Read | `FacultyAttendanceReportController@index` | manage reports |
| GET | `/api/v1/staff/reports/faculty-attendance/export` | Excel export | `FacultyAttendanceReportController@export` | manage reports |
| GET | `/api/v1/staff/test-direct-sync` | Read | `AttendanceSettingsController@testDirectSync` | staff |
| POST | `/api/v1/staff/webhooks/attendance` | Write | `AttendanceController@store` | staff |

### S7 · Fees & Payments — 74 endpoints

26 read · 38 write · 4 export · 6 PDF/file

| Method | Staff API endpoint | Type | Existing web action | Permission |
| :--- | :--- | :--- | :--- | :--- |
| GET | `/api/v1/staff/component-payments` | Read | `ComponentPaymentController@index` | manage financials |
| POST | `/api/v1/staff/component-payments` | Write | `ComponentPaymentController@store` | manage financials |
| POST | `/api/v1/staff/component-payments/bulk-action` | Write | `ComponentPaymentController@bulkAction` | manage financials |
| GET | `/api/v1/staff/component-payments/bulk/create` | Read | `ComponentPaymentController@bulkCreate` | manage financials |
| POST | `/api/v1/staff/component-payments/bulk/store` | Write | `ComponentPaymentController@bulkStore` | manage financials |
| GET | `/api/v1/staff/component-payments/component-data` | Read | `ComponentPaymentController@getComponentData` | manage financials |
| GET | `/api/v1/staff/component-payments/export` | Excel export | `ComponentPaymentController@export` | manage financials |
| POST | `/api/v1/staff/component-payments/store-quick` | Write | `ComponentPaymentController@storeQuickPayment` | manage financials |
| DELETE | `/api/v1/staff/component-payments/{component_payment}` | Write | `ComponentPaymentController@destroy` | manage financials |
| GET | `/api/v1/staff/component-payments/{component_payment}` | Read | `ComponentPaymentController@show` | manage financials |
| PUT/PATCH | `/api/v1/staff/component-payments/{component_payment}` | Write | `ComponentPaymentController@update` | manage financials |
| GET | `/api/v1/staff/component-payments/{student}/form` | Read | `ComponentPaymentController@componentPaymentForm` | manage financials |
| POST | `/api/v1/staff/component-payments/{student}/record` | Write | `ComponentPaymentController@recordComponentPayment` | manage financials |
| GET | `/api/v1/staff/fee-categories` | Read | `FeeCategoryController@index` | manage financials |
| POST | `/api/v1/staff/fee-categories` | Write | `FeeCategoryController@store` | manage financials |
| DELETE | `/api/v1/staff/fee-categories/{fee_category}` | Write | `FeeCategoryController@destroy` | manage financials |
| GET | `/api/v1/staff/fee-categories/{fee_category}` | Read | `FeeCategoryController@show` | manage financials |
| PUT/PATCH | `/api/v1/staff/fee-categories/{fee_category}` | Write | `FeeCategoryController@update` | manage financials |
| GET | `/api/v1/staff/fee-category-analysis` | Read | `FeeCategoryAnalysisController@index` | staff |
| GET | `/api/v1/staff/fee-category-analysis/critical-defaulters` | Read | `FeeCategoryAnalysisController@criticalDefaulters` | staff |
| GET | `/api/v1/staff/fee-category-analysis/export/{type}` | Excel export | `FeeCategoryAnalysisController@export` | staff |
| GET | `/api/v1/staff/fee-category-analysis/recovery-tracking` | Read | `FeeCategoryAnalysisController@recoveryTracking` | staff |
| GET | `/api/v1/staff/fee-category-analysis/{feeCategory}` | Read | `FeeCategoryAnalysisController@show` | staff |
| GET | `/api/v1/staff/fee-category-analysis/{feeCategory}/pending-students` | Read | `FeeCategoryAnalysisController@pendingStudents` | staff |
| GET | `/api/v1/staff/fee-structures` | Read | `FeeStructureController@index` | manage financials |
| POST | `/api/v1/staff/fee-structures` | Write | `FeeStructureController@store` | manage financials |
| DELETE | `/api/v1/staff/fee-structures/{fee_structure}` | Write | `FeeStructureController@destroy` | manage financials |
| GET | `/api/v1/staff/fee-structures/{fee_structure}` | Read | `FeeStructureController@show` | manage financials |
| PUT/PATCH | `/api/v1/staff/fee-structures/{fee_structure}` | Write | `FeeStructureController@update` | manage financials |
| GET | `/api/v1/staff/payment-defaulters` | Read | `FeeCategoryAnalysisController@criticalDefaulters` | staff |
| GET | `/api/v1/staff/payment-reminders` | Read | `PaymentReminderController@index` | staff |
| POST | `/api/v1/staff/payment-reminders` | Write | `PaymentReminderController@store` | staff |
| POST | `/api/v1/staff/payment-reminders/bulk/action` | Write | `PaymentReminderController@bulkAction` | staff |
| POST | `/api/v1/staff/payment-reminders/bulk/cancel` | Write | `PaymentReminderController@bulkCancel` | staff |
| POST | `/api/v1/staff/payment-reminders/bulk/reschedule` | Write | `PaymentReminderController@bulkReschedule` | staff |
| POST | `/api/v1/staff/payment-reminders/bulk/send` | Write | `PaymentReminderController@bulkSend` | staff |
| GET | `/api/v1/staff/payment-reminders/dashboard` | Read | `PaymentReminderController@dashboard` | staff |
| GET | `/api/v1/staff/payment-reminders/export/reminders` | Excel export | `PaymentReminderController@export` | staff |
| GET | `/api/v1/staff/payment-reminders/health-check` | Read | `PaymentReminderController@healthCheck` | staff |
| POST | `/api/v1/staff/payment-reminders/process-pending` | Write | `PaymentReminderController@processPending` | staff |
| GET | `/api/v1/staff/payment-reminders/reports/analytics` | Read | `PaymentReminderController@analytics` | staff |
| GET | `/api/v1/staff/payment-reminders/reports/summary` | Read | `PaymentReminderController@summaryReport` | staff |
| POST | `/api/v1/staff/payment-reminders/send-category-reminders/{feeCategory}` | Write | `PaymentReminderController@sendCategoryReminders` | staff |
| POST | `/api/v1/staff/payment-reminders/send-student-reminder/{student}` | Write | `PaymentReminderController@sendStudentReminder` | staff |
| GET | `/api/v1/staff/payment-reminders/settings` | Read | `PaymentReminderSettingsController@index` | staff |
| PUT | `/api/v1/staff/payment-reminders/settings` | Write | `PaymentReminderSettingsController@update` | staff |
| POST | `/api/v1/staff/payment-reminders/test` | Write | `PaymentReminderController@sendTestReminder` | staff |
| POST | `/api/v1/staff/payment-reminders/{paymentReminder}/cancel` | Write | `PaymentReminderController@cancel` | staff |
| POST | `/api/v1/staff/payment-reminders/{paymentReminder}/queue` | Write | `PaymentReminderController@queueReminder` | staff |
| POST | `/api/v1/staff/payment-reminders/{paymentReminder}/reschedule` | Write | `PaymentReminderController@reschedule` | staff |
| POST | `/api/v1/staff/payment-reminders/{paymentReminder}/send` | Write | `PaymentReminderController@send` | staff |
| DELETE | `/api/v1/staff/payment-reminders/{reminder}` | Write | `PaymentReminderController@destroy` | staff |
| GET | `/api/v1/staff/payment-reminders/{reminder}` | Read | `PaymentReminderController@show` | staff |
| PUT | `/api/v1/staff/payment-reminders/{reminder}` | Write | `PaymentReminderController@update` | staff |
| GET | `/api/v1/staff/payments/component-dashboard/{student}` | Read | `ComponentPaymentController@studentComponentDashboard` | manage financials |
| GET | `/api/v1/staff/payments/{payment}/history` | Read | `PaymentEditController@history` | view payment history |
| GET | `/api/v1/staff/payments/{payment}/receipt` | PDF / file | `ComponentPaymentController@showReceiptById` | manage financials |
| POST | `/api/v1/staff/payments/{payment}/revert` | Write | `PaymentEditController@revert` | revert payments |
| PUT | `/api/v1/staff/payments/{payment}/update` | Write | `PaymentEditController@update` | edit payments |
| POST | `/api/v1/staff/payments/{payment}/webhook` | Write | `PaymentController@resendWebhook` | manage financials |
| GET | `/api/v1/staff/payments/{student}/{payment}/receipt` | PDF / file | `ComponentPaymentController@showReceipt` | manage financials |
| GET | `/api/v1/staff/payments/{student}/{payment}/receipt/pdf` | PDF / file | `ComponentPaymentController@downloadReceipt` | manage financials |
| GET | `/api/v1/staff/payments/{student}/{payment}/receipt/preview` | PDF / file | `ComponentPaymentController@showPdfReceipt` | manage financials |
| GET | `/api/v1/staff/receipts/{receipt_number}` | PDF / file | `ComponentPaymentController@showPublicReceipt` | staff |
| GET | `/api/v1/staff/receipts/{receipt_number}/pdf` | PDF / file | `ComponentPaymentController@downloadPublicReceipt` | staff |
| GET | `/api/v1/staff/reports/my-payments/export` | Excel export | `ComponentPaymentController@exportMyPayments` | staff |
| GET | `/api/v1/staff/student-fees` | Read | `StudentFeeController@index` | manage financials |
| POST | `/api/v1/staff/student-fees` | Write | `StudentFeeController@store` | manage financials |
| POST | `/api/v1/staff/student-fees/generate-for-batch` | Write | `StudentFeeController@generateForBatch` | manage financials |
| DELETE | `/api/v1/staff/student-fees/{student_fee}` | Write | `StudentFeeController@destroy` | manage financials |
| GET | `/api/v1/staff/student-fees/{student_fee}` | Read | `StudentFeeController@show` | manage financials |
| PUT/PATCH | `/api/v1/staff/student-fees/{student_fee}` | Write | `StudentFeeController@update` | manage financials |
| POST | `/api/v1/staff/students/{student}/apply-auto-gender-concession` | Write | `ComponentPaymentController@applyGenderBasedConcession` | manage financials |
| POST | `/api/v1/staff/students/{student}/apply-concession` | Write | `ComponentPaymentController@applyConcession` | manage financials |

### S8 · HR & Payroll — 35 endpoints

13 read · 19 write · 2 export · 1 PDF/file

| Method | Staff API endpoint | Type | Existing web action | Permission |
| :--- | :--- | :--- | :--- | :--- |
| GET | `/api/v1/staff/faculty` | Read | `FacultyController@index` | manage hr |
| POST | `/api/v1/staff/faculty` | Write | `FacultyController@store` | manage hr |
| GET | `/api/v1/staff/faculty/biometric-mapping` | Read | `FacultyController@biometricMapping` | manage hr |
| POST | `/api/v1/staff/faculty/biometric-mapping/auto-generate` | Write | `FacultyController@autoGenerateBiometricMapping` | manage hr |
| POST | `/api/v1/staff/faculty/biometric-mapping/bulk` | Write | `FacultyController@bulkUpdateBiometricMapping` | manage hr |
| GET | `/api/v1/staff/faculty/biometric-mapping/export` | Excel export | `FacultyController@exportBiometricMapping` | manage hr |
| POST | `/api/v1/staff/faculty/biometric-mapping/import` | Write | `FacultyController@importBiometricMapping` | manage hr |
| GET | `/api/v1/staff/faculty/biometric-mapping/sample` | PDF / file | `FacultyController@downloadBiometricMappingSample` | manage hr |
| DELETE | `/api/v1/staff/faculty/salary-override/{structure}` | Write | `UserSalaryController@destroy` | manage hr |
| DELETE | `/api/v1/staff/faculty/{faculty}` | Write | `FacultyController@destroy` | manage hr |
| PUT/PATCH | `/api/v1/staff/faculty/{faculty}` | Write | `FacultyController@update` | manage hr |
| GET | `/api/v1/staff/faculty/{user}/salary` | Read | `UserSalaryController@show` | manage hr |
| POST | `/api/v1/staff/faculty/{user}/salary` | Write | `UserSalaryController@store` | manage hr |
| POST | `/api/v1/staff/faculty/{user}/salary/assign-template` | Write | `UserSalaryController@assignTemplate` | manage hr |
| GET | `/api/v1/staff/leave-types` | Read | `LeaveTypeController@index` | manage hr |
| POST | `/api/v1/staff/leave-types` | Write | `LeaveTypeController@store` | manage hr |
| DELETE | `/api/v1/staff/leave-types/{leave_type}` | Write | `LeaveTypeController@destroy` | manage hr |
| GET | `/api/v1/staff/leave-types/{leave_type}` | Read | `LeaveTypeController@show` | manage hr |
| PUT/PATCH | `/api/v1/staff/leave-types/{leave_type}` | Write | `LeaveTypeController@update` | manage hr |
| GET | `/api/v1/staff/payslips` | Read | `PayslipController@index` | manage hr |
| POST | `/api/v1/staff/payslips` | Write | `PayslipController@store` | manage hr |
| GET | `/api/v1/staff/payslips/{payslip}` | Read | `PayslipController@show` | manage hr |
| GET | `/api/v1/staff/salary-components` | Read | `SalaryComponentController@index` | manage hr |
| POST | `/api/v1/staff/salary-components` | Write | `SalaryComponentController@store` | manage hr |
| DELETE | `/api/v1/staff/salary-components/{salary_component}` | Write | `SalaryComponentController@destroy` | manage hr |
| GET | `/api/v1/staff/salary-components/{salary_component}` | Read | `SalaryComponentController@show` | manage hr |
| PUT/PATCH | `/api/v1/staff/salary-components/{salary_component}` | Write | `SalaryComponentController@update` | manage hr |
| GET | `/api/v1/staff/salary-templates` | Read | `SalaryTemplateController@index` | manage hr |
| POST | `/api/v1/staff/salary-templates` | Write | `SalaryTemplateController@store` | manage hr |
| DELETE | `/api/v1/staff/salary-templates/{salary_template}` | Write | `SalaryTemplateController@destroy` | manage hr |
| GET | `/api/v1/staff/salary-templates/{salary_template}` | Read | `SalaryTemplateController@show` | manage hr |
| PUT/PATCH | `/api/v1/staff/salary-templates/{salary_template}` | Write | `SalaryTemplateController@update` | manage hr |
| GET | `/api/v1/staff/staff-activity` | Read | `StaffActivityController@index` | role:super-admin |
| GET | `/api/v1/staff/staff-activity/export` | Excel export | `StaffActivityController@export` | role:super-admin |
| GET | `/api/v1/staff/staff-activity/{user}` | Read | `StaffActivityController@show` | role:super-admin |

### S9 · Finance & Assets — 25 endpoints

10 read · 14 write · 0 export · 1 PDF/file

| Method | Staff API endpoint | Type | Existing web action | Permission |
| :--- | :--- | :--- | :--- | :--- |
| GET | `/api/v1/staff/asset-categories` | Read | `AssetCategoryController@index` | manage inventory |
| POST | `/api/v1/staff/asset-categories` | Write | `AssetCategoryController@store` | manage inventory |
| DELETE | `/api/v1/staff/asset-categories/{asset_category}` | Write | `AssetCategoryController@destroy` | manage inventory |
| GET | `/api/v1/staff/asset-categories/{asset_category}` | Read | `AssetCategoryController@show` | manage inventory |
| PUT/PATCH | `/api/v1/staff/asset-categories/{asset_category}` | Write | `AssetCategoryController@update` | manage inventory |
| GET | `/api/v1/staff/assets` | Read | `AssetController@index` | manage inventory |
| POST | `/api/v1/staff/assets` | Write | `AssetController@store` | manage inventory |
| POST | `/api/v1/staff/assets/bulk-destroy` | Write | `AssetController@bulkDestroy` | manage inventory |
| POST | `/api/v1/staff/assets/import` | Write | `AssetController@import` | manage inventory |
| GET | `/api/v1/staff/assets/import/sample` | PDF / file | `AssetController@downloadSample` | manage inventory |
| DELETE | `/api/v1/staff/assets/{asset}` | Write | `AssetController@destroy` | manage inventory |
| GET | `/api/v1/staff/assets/{asset}` | Read | `AssetController@show` | manage inventory |
| PUT/PATCH | `/api/v1/staff/assets/{asset}` | Write | `AssetController@update` | manage inventory |
| GET | `/api/v1/staff/expense-categories` | Read | `ExpenseCategoryController@index` | manage financials |
| POST | `/api/v1/staff/expense-categories` | Write | `ExpenseCategoryController@store` | manage financials |
| DELETE | `/api/v1/staff/expense-categories/{expense_category}` | Write | `ExpenseCategoryController@destroy` | manage financials |
| GET | `/api/v1/staff/expense-categories/{expense_category}` | Read | `ExpenseCategoryController@show` | manage financials |
| PUT/PATCH | `/api/v1/staff/expense-categories/{expense_category}` | Write | `ExpenseCategoryController@update` | manage financials |
| GET | `/api/v1/staff/expenses` | Read | `ExpenseController@index` | manage financials |
| POST | `/api/v1/staff/expenses` | Write | `ExpenseController@store` | manage financials |
| DELETE | `/api/v1/staff/expenses/{expense}` | Write | `ExpenseController@destroy` | manage financials |
| GET | `/api/v1/staff/expenses/{expense}` | Read | `ExpenseController@show` | manage financials |
| PUT/PATCH | `/api/v1/staff/expenses/{expense}` | Write | `ExpenseController@update` | manage financials |
| GET | `/api/v1/staff/reports/assets` | Read | `AssetReportController@index` | manage reports |
| GET | `/api/v1/staff/reports/financial` | Read | `FinancialReportController@show` | manage reports |

### S10 · Certificates & ID Cards — 17 endpoints

8 read · 9 write · 0 export · 0 PDF/file

| Method | Staff API endpoint | Type | Existing web action | Permission |
| :--- | :--- | :--- | :--- | :--- |
| GET | `/api/v1/staff/certificate-generator` | Read | `CertificateGeneratorController@showForm` | manage documents |
| GET | `/api/v1/staff/certificate-generator/bulk` | Read | `CertificateGeneratorController@showBulkForm` | manage documents |
| POST | `/api/v1/staff/certificate-generator/bulk` | Write | `CertificateGeneratorController@bulkGenerate` | manage documents |
| POST | `/api/v1/staff/certificate-generator/generate` | Write | `CertificateGeneratorController@generate` | manage documents |
| GET | `/api/v1/staff/certificate-templates` | Read | `CertificateTemplateController@index` | manage documents |
| POST | `/api/v1/staff/certificate-templates` | Write | `CertificateTemplateController@store` | manage documents |
| DELETE | `/api/v1/staff/certificate-templates/{certificate_template}` | Write | `CertificateTemplateController@destroy` | manage documents |
| GET | `/api/v1/staff/certificate-templates/{certificate_template}` | Read | `CertificateTemplateController@show` | manage documents |
| PUT/PATCH | `/api/v1/staff/certificate-templates/{certificate_template}` | Write | `CertificateTemplateController@update` | manage documents |
| GET | `/api/v1/staff/id-card-generator` | Read | `IdCardController@show` | manage documents |
| GET | `/api/v1/staff/id-card-templates` | Read | `IdCardTemplateController@index` | manage documents |
| POST | `/api/v1/staff/id-card-templates` | Write | `IdCardTemplateController@store` | manage documents |
| DELETE | `/api/v1/staff/id-card-templates/{id_card_template}` | Write | `IdCardTemplateController@destroy` | manage documents |
| GET | `/api/v1/staff/id-card-templates/{id_card_template}` | Read | `IdCardTemplateController@show` | manage documents |
| PUT/PATCH | `/api/v1/staff/id-card-templates/{id_card_template}` | Write | `IdCardTemplateController@update` | manage documents |
| GET | `/api/v1/staff/reports/certificates` | Read | `CertificateReportController@index` | manage reports |
| POST | `/api/v1/staff/reports/certificates/{student}/update-status` | Write | `CertificateReportController@updateStatus` | manage reports |

### S11 · Reports & Analytics — 9 endpoints

7 read · 0 write · 2 export · 0 PDF/file

| Method | Staff API endpoint | Type | Existing web action | Permission |
| :--- | :--- | :--- | :--- | :--- |
| GET | `/api/v1/staff/analytics/student` | Read | `StudentAnalyticsController@index` | super-admin\|view reports\|view analytics\|manage reports |
| GET | `/api/v1/staff/analytics/student/engagement` | Read | `StudentAnalyticsController@engagement` | super-admin\|view reports\|view analytics\|manage reports |
| GET | `/api/v1/staff/analytics/student/lifecycle` | Read | `StudentAnalyticsController@lifecycle` | super-admin\|view reports\|view analytics\|manage reports |
| GET | `/api/v1/staff/reports/address` | Read | `AddressReportController@index` | manage reports |
| GET | `/api/v1/staff/reports/address/export` | Excel export | `AddressReportController@export` | manage reports |
| GET | `/api/v1/staff/reports/admissions` | Read | `AdmissionReportController@index` | manage reports |
| GET | `/api/v1/staff/reports/age` | Read | `AgeReportController@index` | manage reports |
| GET | `/api/v1/staff/reports/students` | Read | `StudentReportController@index` | manage reports |
| GET | `/api/v1/staff/reports/students/export` | Excel export | `StudentReportController@export` | manage reports |

### S12 · Placement — 7 endpoints

2 read · 4 write · 1 export · 0 PDF/file

| Method | Staff API endpoint | Type | Existing web action | Permission |
| :--- | :--- | :--- | :--- | :--- |
| GET | `/api/v1/staff/placement-login` | Read | `PlacementAuthController@showLoginForm` | staff |
| POST | `/api/v1/staff/placement-login` | Write | `PlacementAuthController@login` | staff |
| POST | `/api/v1/staff/placement-logout` | Write | `PlacementAuthController@logout` | staff |
| GET | `/api/v1/staff/placement-portal` | Read | `PlacementController@index` | staff |
| POST | `/api/v1/staff/placement-portal/bulk-update` | Write | `PlacementController@bulkUpdate` | staff |
| GET | `/api/v1/staff/placement-portal/export` | Excel export | `PlacementController@export` | staff |
| PUT | `/api/v1/staff/placement-portal/update/{student}` | Write | `PlacementController@update` | staff |

### S13 · System Administration — 61 endpoints

22 read · 37 write · 2 export · 0 PDF/file

| Method | Staff API endpoint | Type | Existing web action | Permission |
| :--- | :--- | :--- | :--- | :--- |
| GET | `/api/v1/staff/activity-log` | Read | `ActivityLogController@index` | manage settings |
| DELETE | `/api/v1/staff/activity-log/cleanup` | Write | `ActivityLogController@destroy` | manage settings |
| GET | `/api/v1/staff/audits` | Read | `AuditController@index` | manage inventory |
| POST | `/api/v1/staff/audits` | Write | `AuditController@store` | manage inventory |
| GET | `/api/v1/staff/audits/{audit}` | Read | `AuditController@show` | manage inventory |
| GET | `/api/v1/staff/notifications` | Read | `NotificationManagementController@dashboard` | staff |
| GET | `/api/v1/staff/notifications/list` | Read | `NotificationManagementController@index` | staff |
| POST | `/api/v1/staff/notifications/notifications/settings/update` | Write | `NotificationSettingsController@update` | manage settings |
| GET | `/api/v1/staff/notifications/settings` | Read | `NotificationSettingsController@index` | manage settings |
| POST | `/api/v1/staff/notifications/settings` | Write | `NotificationSettingsController@update` | manage settings |
| POST | `/api/v1/staff/notifications/settings/preferences` | Write | `NotificationSettingsController@updateUserPreferences` | manage settings |
| POST | `/api/v1/staff/notifications/settings/reset` | Write | `NotificationSettingsController@resetPreferences` | manage settings |
| POST | `/api/v1/staff/notifications/test` | Write | `NotificationManagementController@sendTestNotification` | manage settings |
| GET | `/api/v1/staff/notifications/{notification}` | Read | `NotificationManagementController@show` | staff |
| GET | `/api/v1/staff/permission-management` | Read | `PermissionManagementController@index` | manage settings, manage permissions |
| GET | `/api/v1/staff/permissions` | Read | `PermissionController@index` | manage settings, manage permissions |
| POST | `/api/v1/staff/permissions` | Write | `PermissionController@store` | manage settings, manage permissions |
| GET | `/api/v1/staff/permissions/analytics` | Read | `PermissionController@analytics` | manage settings |
| POST | `/api/v1/staff/permissions/sync` | Write | `PermissionController@sync` | manage settings |
| DELETE | `/api/v1/staff/permissions/{permission}` | Write | `PermissionController@destroy` | manage settings, manage permissions |
| GET | `/api/v1/staff/permissions/{permission}` | Read | `PermissionController@show` | manage settings, manage permissions |
| PUT/PATCH | `/api/v1/staff/permissions/{permission}` | Write | `PermissionController@update` | manage settings, manage permissions |
| GET | `/api/v1/staff/roles` | Read | `RoleController@index` | manage settings, manage roles |
| POST | `/api/v1/staff/roles` | Write | `RoleController@store` | manage settings, manage roles |
| DELETE | `/api/v1/staff/roles/{role}` | Write | `RoleController@destroy` | manage settings, manage roles |
| GET | `/api/v1/staff/roles/{role}` | Read | `RoleController@show` | manage settings, manage roles |
| PUT/PATCH | `/api/v1/staff/roles/{role}` | Write | `RoleController@update` | manage settings, manage roles |
| GET | `/api/v1/staff/settings` | Read | `SettingController@index` | manage settings |
| POST | `/api/v1/staff/settings/clear-cache` | Write | `SettingController@clearCache` | manage settings |
| POST | `/api/v1/staff/settings/create-backup` | Write | `SettingController@createBackup` | manage settings |
| GET | `/api/v1/staff/settings/export` | Excel export | `SettingController@export` | manage settings |
| GET/POST | `/api/v1/staff/settings/health-check` | Read | `SettingController@healthCheck` | manage settings |
| POST | `/api/v1/staff/settings/import` | Write | `SettingController@import` | manage settings |
| POST | `/api/v1/staff/settings/optimize` | Write | `SettingController@optimizeDatabase` | manage settings |
| POST | `/api/v1/staff/settings/reset-defaults` | Write | `SettingController@resetDefaults` | manage settings |
| POST | `/api/v1/staff/settings/seed-defaults` | Write | `SettingController@seedDefaults` | manage settings |
| GET | `/api/v1/staff/settings/system-info` | Read | `SettingController@systemInfo` | manage settings |
| POST | `/api/v1/staff/settings/test-email` | Write | `SettingController@testEmail` | manage settings |
| POST | `/api/v1/staff/settings/toggle-maintenance` | Write | `SettingController@toggleMaintenance` | manage settings |
| POST | `/api/v1/staff/settings/update` | Write | `SettingController@update` | manage settings |
| GET | `/api/v1/staff/system/health` | Read | `SystemHealthController@performHealthCheck` | manage settings |
| GET | `/api/v1/staff/users` | Read | `UserController@index` | manage settings, manage users |
| POST | `/api/v1/staff/users` | Write | `UserController@store` | manage settings, manage users |
| POST | `/api/v1/staff/users/bulk-actions` | Write | `UserController@bulkActions` | manage settings, manage users |
| POST | `/api/v1/staff/users/bulk-destroy` | Write | `UserController@bulkDestroy` | manage settings, manage users |
| GET | `/api/v1/staff/users/export` | Excel export | `UserController@export` | manage settings, manage users |
| DELETE | `/api/v1/staff/users/{user}` | Write | `UserController@destroy` | manage settings, manage users |
| GET | `/api/v1/staff/users/{user}` | Read | `UserController@show` | manage settings, manage users |
| PUT/PATCH | `/api/v1/staff/users/{user}` | Write | `UserController@update` | manage settings, manage users |
| PATCH | `/api/v1/staff/users/{user}/status` | Write | `UserController@updateStatus` | manage settings, manage users |
| GET | `/api/v1/staff/webhooks` | Read | `WebhookController@index` | manage settings |
| POST | `/api/v1/staff/webhooks` | Write | `WebhookController@store` | manage settings |
| POST | `/api/v1/staff/webhooks/admin/webhooks/send-daily-summary` | Write | `WebhookController@sendDailySummary` | manage settings |
| POST | `/api/v1/staff/webhooks/admin/webhooks/test-daily-summary` | Write | `WebhookController@testDailySummary` | manage settings |
| POST | `/api/v1/staff/webhooks/logs/{call}/replay` | Write | `WebhookController@replay` | manage settings |
| DELETE | `/api/v1/staff/webhooks/{webhook}` | Write | `WebhookController@destroy` | manage settings |
| GET | `/api/v1/staff/webhooks/{webhook}` | Read | `WebhookController@show` | manage settings |
| PUT | `/api/v1/staff/webhooks/{webhook}` | Write | `WebhookController@update` | manage settings |
| GET | `/api/v1/staff/webhooks/{webhook}/logs` | Read | `WebhookController@showLogs` | manage settings |
| POST | `/api/v1/staff/webhooks/{webhook}/test` | Write | `WebhookController@test` | manage settings |
| POST | `/api/v1/staff/webhooks/{webhook}/toggle` | Write | `WebhookController@toggle` | manage settings |
