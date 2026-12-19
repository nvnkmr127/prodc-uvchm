# UVCHM College ERP — Module-Wise Detailed Planning Documentation

Complete, code-verified functional specifications of the existing **UVCHM Laravel 11 ERP** and its companion **`mobile/`** monorepo. Every document was written by inspecting the actual routes, controllers, services, models, jobs, commands, events, imports/exports, middleware, and migrations — not inferred from UI screens.

Total coverage: **16 module specs**, **6,563 lines**, covering **478/478 PHP files (0 missing)** across Controllers, Models, Services, Console Commands, Jobs, Events, Listeners, Exports, Imports, Middleware, Helpers, Mail, Observers, Providers, and Traits — plus all 15 `Schedule::command` jobs and `mobile/`. *(Standard Breeze Blade UI components in `app/View/Components/` are intentionally excluded.)*

---

## Module Index

| # | Module Document | Primary Scope | Lines | Size |
|---|---|---|---|---|
| 01 | [01-auth-users-rbac.md](./01-auth-users-rbac.md) | Web session auth, Sanctum OTP/password APIs (staff, student, parent, learner), public account deletion, Users, Spatie Roles & Permissions, API tokens, Activity & Portal logs | 493 | 54+ KB |
| 02 | [02-academic-structure.md](./02-academic-structure.md) | Academic Years (incl. auto-switch), Courses, Course Terms, Subjects, Batches, Faculty & Subjects, Classrooms, Time Slots, Timetables, Lab Allocations/Practical Groups, Syllabus, Marks, Holidays, Events, Unified Calendar | 393 | 37 KB |
| 03 | [03-admissions-enquiries-crm.md](./03-admissions-enquiries-crm.md) | Public & Admin Enquiries, Lead Distribution, Follow-Ups & Calendar, Visitors, Admissions & Student Conversion, ID Sequences, Referral Reports, Staff Call Logs & Recordings | 478 | 47 KB |
| 04 | [04-student-management.md](./04-student-management.md) | Student Directory, Enrollment Numbering, Bulk Import/Export, Documents (R2), Profile Update Requests, Dropouts, Alumni & Achievements, Mentor Allocation & Mentees, Student Portal, Analytics & Reports | 474 | 52+ KB |
| 05 | [05-attendance-biometric.md](./05-attendance-biometric.md) | Daily/Single Student Attendance, Faculty Attendance, 4 Attendance traits, 2 summary mailables, Imports/Exports, Settings, Cache, eTimeOffice Biometric Sync & Puller, Biometric Webhook, Student/Faculty Mapping, Parent Contacts, Absent/Low Alerts | 386 | 40+ KB |
| 06 | [06-fees-payments-reminders.md](./06-fees-payments-reminders.md) | Fee Categories & Structures, Student Fees, Concessions, Component Payments, `PaymentHelper`, `PaymentObserver`, Payment Edit & Audit Logs, Receipts, Defaulters, Payment Reminders/Templates/Settings, Analysis & Financial Health | 463 | 47+ KB |
| 07 | [07-hr-payroll-leave.md](./07-hr-payroll-leave.md) | Salary Components, Templates, User Salary Structures, Salary Calculation, Payslips & Items, Leave Types, Leave Balances, Staff & Student Leave Applications & Approvals | 400 | 35 KB |
| 08 | [08-finance-expenses-assets-audits.md](./08-finance-expenses-assets-audits.md) | Expense Categories & Expenses, Financial & Component Reports, Asset Categories & Assets, Asset Import/Export, Audits & Audit Items, Accountant Dashboard | 378 | 37 KB |
| 09 | [09-documents-certificates-idcards.md](./09-documents-certificates-idcards.md) | Certificate Templates & Generator, Certificate Receipt Report, ID Card Templates & Generator, Learning Completion Certificates (R2), Public Verification (`/verify/{code}`), `SecureFileValidator` | 443 | 35 KB |
| 10 | [10-lms-learning-ai-practice.md](./10-lms-learning-ai-practice.md) | Learning Courses/Modules/Lessons/Transcripts, AES-GCM Textbook Encryption & Content Keys (R2), Enrollments, Progress, AI Question Generation & Quiz Attempts, AI Practice/Interviews, Readiness Score, Daily Updates | 414 | 40+ KB |
| 11 | [11-placements-mentoring-ojt.md](./11-placements-mentoring-ojt.md) | Placement Auth & Portal, Opportunities & Applications, Placement Export, Mentoring Slots/Bookings/Feedback/Reminders, OJT Logbooks, Student Resumes | 360 | 38 KB |
| 12 | [12-notifications-announcements-comms.md](./12-notifications-announcements-comms.md) | Parallel Web (`SystemNotification` + Pusher) & Mobile (`DatabaseNotification` + FCM v1 `SendPush`) stacks, `NotificationServiceProvider`, `config/push.php`, Preferences, Device Tokens, Announcements & Scheduling, WhatsApp, SMS, Birthday/Daily Summary | 503 | 46+ KB |
| 13 | [13-dashboards-search-reports.md](./13-dashboards-search-reports.md) | Role-Based Dashboards, Dynamic Widgets & Preferences, Dashboard Security/Cache/Throttle Middleware, Global Search, Lookup APIs, Unified Reports Hub | 350 | 35 KB |
| 14 | [14-webhooks-integrations-api.md](./14-webhooks-integrations-api.md) | Outbound Webhooks & Calls, Event Discovery (`events:discover`) & `UniversalWebhookListener`, HMAC Signing, Inbound Webhooks & Logs, Dynamic OpenAPI Docs (`/api-docs`), App Config, Public Catalog, `backup:upload-gdrive` | 359 | 39+ KB |
| 15 | [15-system-settings-backups-health.md](./15-system-settings-backups-health.md) | Dynamic Settings & Providers/Middleware, Multi-Layer Backups & Google Drive OAuth, Horizon/Pulse configs, System/Cron Health, Log Viewer & Pruning, Public Play Store Pages, Staff APK Distribution | 393 | 43+ KB |
| 16 | [16-mobile-apps-api-contracts.md](./16-mobile-apps-api-contracts.md) | `mobile/` Monorepo (`@uvchm/schemas`, `@uvchm/api-client`, Student Vite+React+Capacitor app, Staff Expo+Native Android CallLog app), API v1 contracts vs `docs/mobile-platform/11-build-plan.md` | 276 | 28 KB |

---

## Standard 13-Section Structure

Every module file contains:
1. Module Overview
2. Features & Sub-Features
3. Functional Logic (citing exact routes, controllers, services)
4. Business Logic (rules, conditions, calculations, restrictions)
5. Options & Configurations
6. User Workflows
7. Input & Output
8. Validations & Error Handling
9. Roles & Permissions (exact Spatie roles/permissions & middleware)
10. Dependencies & Integrations
11. Database & Data Flow
12. Edge Cases
13. Existing Functionality Verification (feature checklist + gaps/discrepancies)

---

## Cross-Module Dependency Map

```mermaid
flowchart LR
  M01["01 Auth & RBAC"] --> M02["02 Academics"]
  M01 --> M03["03 Admissions CRM"]
  M01 --> M04["04 Students"]
  M01 --> M07["07 HR & Payroll"]
  M01 --> M15["15 System & Settings"]
  M02 --> M04
  M02 --> M05["05 Attendance"]
  M02 --> M06["06 Fees & Payments"]
  M03 --> M04
  M04 --> M05
  M04 --> M06
  M04 --> M09["09 Certs & ID Cards"]
  M04 --> M10["10 LMS & AI"]
  M04 --> M11["11 Placements & OJT"]
  M05 --> M07
  M05 --> M12["12 Comms & Push"]
  M06 --> M08["08 Finance & Assets"]
  M06 --> M12
  M07 --> M08
  M10 --> M09
  M12 --> M14["14 Webhooks & API"]
  M04 --> M13["13 Dashboards & Search"]
  M06 --> M13
  M05 --> M13
  M14 --> M16["16 Mobile Apps"]
  M01 --> M16
```

---

## High-Priority Cross-Cutting Findings (Do Not Reproduce in Migration)

These systemic issues were verified directly in the source code and documented in detail inside each module's Section 13:

1. **Staff API v1 Proxying Web Controllers:** Across Modules 01, 02, 04, 05, 06, 07, 08, 09, 11, 13, and 14, several `/api/v1/staff/*` endpoints delegate directly to web controllers that return **Blade views or HTTP redirects** instead of the `{success, data, error, meta}` JSON envelope.
2. **Security & Auth Gaps:**
   - Missing Spatie permission middleware on `/admin/student-portal-logs*`, `/admin/student-requests*`, and `roles|permissions/search` (Modules 01, 04).
   - `PlacementAuthController::login()` authenticates by phone only with no PIN/OTP check and auto-assigns `Placement Officer` role (Module 11).
   - Unauthenticated/unredacted biometric webhook (Module 05).
   - Hardcoded fallback webhook token for external/Facebook leads (Modules 14, 15).
   - Potential path traversal on backup filenames & unconfigured `opcodesio/log-viewer` auth (Module 15).
   - `StaffSystemAdminController` leaks `secret_key`/`signing_secret` on webhooks (Module 14).
3. **Broken/Mismatched Schema & Model Drift:**
   - `FollowUp::create()` passes non-fillable `admission_id`/`enquiry_id`/`student_id`/`status` instead of polymorphic `followable_*` (Module 03).
   - `createStudentFromAdmission()` uses mismatched `Student` column names and omits `admission_id` (Module 03).
   - `FeeCategory::$fillable` drops 8 validated fields; `StaffFeesService` references wrong columns (`payment_mode`, `total_amount`) (Module 06).
   - `User::$fillable` omits `salary_template_id`; `StaffHrPayrollController::storePayslip()` writes non-existent columns/enum casing (Module 07).
   - `students.placed_at` is treated as a company name string in web/export and as a timestamp in `PlacementService` (Module 11).
   - Dual `Attendance` models (`App\Models\Attendance` and `App\Models\Attendance\Attendance`) and dual notification stacks (`SystemNotification` vs `DatabaseNotification`) (Modules 05, 12).
   - Missing `Widget`/`DashboardWidget`/`WidgetCategory` models cause `StaffDashboardController::index()` to return `[]` (Module 13).
4. **Dead/Broken/Unwired Routes & Imports:**
   - `StudentPracticeController` and `StudentInterviewController` are imported in `routes/api_v1.php` with zero registered routes (Module 10).
   - Multiple missing controller methods referenced in `routes/web.php` across Academics, Students, Attendance, Fees, Finance, and Comms.
   - Duplicate route groups (`/admin/daily-updates`, `/admin/learning/*`, `/notifications/notifications/settings/update`, duplicate web call routes).
   - Double-validation conflicts in `ClassroomController`, `EventController`, `AssetController`, `ExpenseController`, and `LeaveTypeController`.
5. **Duplicate Alert Dispatch:** `SendDailyAbsentAlerts`, `SendLowAttendanceAlerts`, and `EnhancedPaymentReminders` trigger duplicate `StudentParentAlertService` pushes (Modules 05, 06).

---

## Using These Docs for a Next.js + Postgres Migration

- Treat each module's **Sections 2–12** as the behavioral contract to reproduce.
- Resolve or explicitly accept every item in **Section 13** before porting that module so existing bugs aren't carried over.
- Use the **Module 16** spec alongside `docs/mobile-platform/08-api-catalogue.md` to preserve compatibility with the live Student and Staff mobile apps.
