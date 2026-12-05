# 01. ERP Audit — What We Have vs. What We Don't Have

This audit is based on the existing `uvchm-college-app` Laravel 11 codebase (`composer.json`, `composer.lock`, `.env.example`, `app/Models/`, `database/seeders/`, `routes/api.php`, and `routes/web.php`).

---

## 1. What We Already Have (Reuse — Do Not Rebuild)

### Installed Packages (`composer.json`)
| Package | Purpose | How the Mobile Platform Reuses It |
| :--- | :--- | :--- |
| `laravel/framework` (`^11.31`, locked `v11.54`, PHP `^8.2`) | Core backend | Expose `/api/v1/` REST APIs |
| `laravel/sanctum` (`^4.1`) | API token auth | Already guards internal `routes/api.php` routes; extend for mobile token issuance + 1-device lock |
| `spatie/laravel-permission` (`^6.4`) | Roles & permissions | Reuse existing roles; add the missing ones (see §1 "Existing Roles") |
| `spatie/laravel-activitylog` (`^4.10`) | Audit logging | Reuse for admin & student portal audit trails |
| `barryvdh/laravel-dompdf` (`^3.1`) | PDF generation | Generate 10–15 ATS Resumes, Fee Receipts, and Course Completion Certificates |
| `spatie/laravel-backup` (`^9.3`) | Automated backups | Configure daily DB backup to a private Cloudflare R2 bucket |
| `laravel/horizon` (`^5.45`) + `predis/predis` (`^3.1`) | Redis queue + dashboard | **Current queue setup** — `.env.example` has `QUEUE_CONNECTION=redis`. Reuse for WhatsApp/FCM/alert jobs if production has Redis |
| `laravel/pulse` (`^1.7`), `spatie/laravel-health` (`^1.39`) | Monitoring | Monitor new `/api/v1/` load and queue health |
| `zircote/swagger-php` (`^5.1`) | OpenAPI/Swagger docs | Auto-document `/api/v1/` endpoints for frontend devs |
| `pusher/pusher-php-server` (`^7.2`) | Realtime events | Optional live notifications on web dashboard |
| `maatwebsite/excel` (`^3.1`) | Excel import/export | Management reports & bulk exports |

> **Not installed yet:** `league/flysystem-aws-s3-v3` (required for the Cloudflare R2 disk). `FILESYSTEM_DISK` is currently `local`.

### Existing Database Models (`app/Models/`)
* **Students & Admissions:** `Student.php`, `Admission.php`, `Enquiry.php`, `FollowUp.php`, `StudentPortalActivityLog.php`
* **Academics:** `AcademicYear.php`, `Course.php`, `CourseTerm.php`, `Batch.php`, `Subject.php`, `Timetable.php`, `TimeSlot.php`, `Classroom.php`, `PracticalGroup.php`
* **Attendance & Leave:** `Attendance.php`, `ETimeOfficeSyncLog.php`, `Holiday.php`, `LeaveApplication.php`, `LeaveBalance.php`, `LeaveType.php`, plus `Attendance/` sub-namespace: `ParentContact.php`, `NotificationLog.php`, `AttendanceCache.php`, `BiometricLog.php`, `FacultyAttendance.php`
* **Fees & Payments:** `FeeCategory.php`, `FeeStructure.php`, `StudentFee.php`, `StudentConcession.php`, `Payment.php`, `ComponentPaymentItem.php`, `PaymentDefaulter.php`, `PaymentReminder.php`, `PaymentReminderLog.php`, `PaymentReminderTemplate.php`
* **Mentoring & Events:** `MentorGroup.php`, `MentorAllocation.php`, `Event.php`
* **Templates & Notifications:** `CertificateTemplate.php`, `IdCardTemplate.php`, `SystemNotification.php`, `NotificationPreference.php`, `Webhook.php`, `InboundWebhook.php`

### Existing Roles (`database/seeders/RolesAndPermissionsSeeder.php`)
`super-admin`, `admin`, `staff`, `office-staff`, `academic-coordinator`, `counselor`, `faculty`, `accountant`, `student`.

**Not present yet:** `principal`, `management`, `hod`, `placement-officer`, `alumni`, `parent`. The placement portal currently authenticates staff via a `placement_pin` on `users`, not a role.

### Existing Student-Facing Features
* **Student Portal (session-based, `routes/web.php` → `/student/*`, `StudentPortalController`):** login by `enrollment_number` + mobile number (matches `student_mobile` **or** `father_mobile`), dashboard, payments data, attendance data, profile update requests, activity logging. Students are **not** `User` rows — the portal stores `student_portal_auth` in the session. Reuse this lookup logic for `/api/v1/` login instead of rewriting it.
* **Placement Portal (`/placement-portal/*`, `PlacementController`):** list/update/bulk-update/export student placement status. `students` already has `placement_status`, `placed_at`, `placement_designation`.
* **Alumni (`AlumniController`):** `students` already has `current_employer`, `job_title`.
* **Parent Contacts (`Attendance/ParentContact`, `parent_contacts` table):** per-student parent phone/WhatsApp numbers, relationship, notification preferences, delivery-failure tracking. Parents have **no `User` account**.
* **WhatsApp (`app/Services/WhatsAppService.php`):** sends payment reminders via the **Meta WhatsApp Cloud API directly** (`graph.facebook.com`, `config/services.php` → `whatsapp`). Watxio is **not** integrated anywhere in the codebase.
* **Attendance threshold:** hard-coded as **75%** in ~8 places (`Traits/Attendance/CalculatesMetrics`, `Attendance/AttendanceCache`, `MenteeController`, `Student/DashboardController`, `AttendanceReportController`, `FacultyAttendanceReportController`, `StudentAnalyticsController`).

### Existing API Routes (`routes/api.php`)
* Health checks (`/ping`, `/test`), ETimeOffice/biometric webhooks (`/etimeoffice/*`, `/biometric/*`), inbound webhooks (`/v1/webhooks/{slug}`), internal dashboard routes.
* `auth:sanctum` routes for staff: `/user`, `/search`, `/students/search`, `/students/{student}`, `/attendance/*` (today, student, batch, realtime, stats), `/notifications/*`.
* `config/auth.php` defines only the `web` guard; there is no student/parent token issuance yet.
* **No student-facing `/api/v1/` mobile endpoints exist yet.**

---

## 2. What We Do NOT Have Yet (Must Build)

### Missing Backend Modules & Tables
| Module | New Tables / Features Needed |
| :--- | :--- |
| **Mobile Auth & Device Lock** | Sanctum token issuance for students (who are not `User` rows today — either create linked `User` accounts or make `Student` tokenable), `device_tokens` (FCM push tokens + 1-active-device enforcement) |
| **Parent Auth** | OTP login against `parent_contacts` phone numbers + sibling switcher (cannot use a Spatie role alone, since parents have no `User` row). `parent_contacts.primary_phone` is stored **encrypted** (non-deterministic `Crypt::encrypt`), so add a `primary_phone_hash` lookup column — see [05](./05-api-auth-and-data-model.md) |
| **Missing Roles** | Seed `principal`, `management`, `hod`, `placement-officer`, `alumni` and map their permissions |
| **Configurable Attendance Threshold** | Replace the 8 hard-coded `75` checks with one setting (existing `Setting` model or `app_configs`) |
| **Student Documents Vault** | `student_documents` (metadata + Cloudflare R2 object keys + admin verification status) |
| **Faculty Daily Updates** | `daily_updates`, `daily_update_reads` (batch/subject-wise posts + R2 attachments) |
| **Faculty Mentoring** | `mentoring_slots`, `mentoring_bookings`, `mentoring_feedback` (extends existing `MentorGroup`/`MentorAllocation`) |
| **Paid Learning Centre** | `learning_courses`, `learning_modules`, `learning_lessons` (video HLS + audio + encrypted textbook PDF), `learning_enrollments` (manual admin unlock), `learning_progress`, `student_certificates` |
| **ATS Resume Builder** | `student_resumes` (JSON profile + OpenRouter AI polished bullets + selected template 1–15 + R2 PDF path) |
| **Placement Cell & OJT** | `placement_opportunities`, `placement_applications`, `ojt_logbooks` (6-month Industrial Training logbook). Keep using existing `students.placement_*` columns for final placement status |
| **AI Interview Coach & Quizzes** (Phase 7) | `lesson_transcripts`, `lesson_questions` (faculty-approved bank), `quiz_attempts`, `quiz_attempt_answers`, `interview_sessions`, `interview_turns` — see [05](./05-api-auth-and-data-model.md#4-new-tables--key-columns) |
| **Telugu Subtitles & Dubbed Audio** (Phase 8) | `lesson_media_tracks` (Telugu audio + subtitle tracks per lesson); `lesson_transcripts` gains a `language` + timed `segments` — see [05](./05-api-auth-and-data-model.md#4-new-tables--key-columns) |
| **Alumni Network** | `alumni_achievements`; extend existing `students.current_employer` / `job_title` rather than a separate `alumni_profiles` copy |
| **App Config** | `app_configs` (`min_version`, `maintenance_mode`, attendance threshold). Reuse `Attendance/NotificationLog` / `PaymentReminderLog` for WhatsApp delivery logging instead of a new `whatsapp_logs` table |

### Missing Frontend
* Complete **React.js + TypeScript + Tailwind** web/PWA portal (Student, Faculty, Admin, Placement, Alumni, Parent views).
* **Capacitor Android wrapper** for Google Play Store distribution with `FLAG_SECURE`, encrypted media players, and offline caching.
* **Staff app** (faculty + administration): an Expo (React Native) app, built like the Ridhzo app, covering every web admin service plus call logs, which needs `/api/v1/staff/` endpoints for all 85 admin controllers. Most admin business logic sits inside controllers today (~33,000 lines), so it must be moved into services first — see [07](./07-staff-app.md#the-rule-move-logic-out-of-controllers-before-exposing-it).

---

## 3. PRD Tables to SKIP (Avoid Duplication)
The external PRD suggested creating `app_users`, `app_roles`, `app_permissions`, and `activity_logs`. **Skip all four** — use the existing `User`, `Student`, `spatie/laravel-permission`, and `spatie/laravel-activitylog` tables directly so there is zero data sync drift. Likewise skip a separate `alumni_profiles` table and `whatsapp_logs` table (see above).
