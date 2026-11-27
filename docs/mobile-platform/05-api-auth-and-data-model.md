# 05. API Contract, Authentication & Data Model

Developer-facing spec for the Laravel `/api/v1/` layer consumed by the React web portal and the Capacitor Android app. Reuses existing ERP code wherever possible (see [01](./01-erp-audit-what-we-have.md)).

---

## 1. Authentication Design

### Who logs in, and as what
| Actor | Identity source today | Token holder (Sanctum `tokenable`) | Login method |
| :--- | :--- | :--- | :--- |
| **Staff** (admin, faculty, accountant, principal, HOD, placement officer) | `users` table + Spatie roles | `User` (already has `HasApiTokens`) | Email + password (existing) |
| **Student** | `students` table — **no `User` row**; portal uses session key `student_portal_auth` | `Student` (add `HasApiTokens` trait — Sanctum supports any model via polymorphic `tokenable`) | Enrollment Number + registered mobile → **OTP** (Management Decision #1) |
| **Parent** | `parent_contacts` (phone encrypted) + `students.father_mobile` | `ParentContact` (add `HasApiTokens`) | Mobile number → **OTP** → sibling switcher |
| **Alumni** | `students` with graduated status | `Student` (same token, `alumni` ability) | Same as student |
| **Online learner** (Option A) | New `learners` table — **never** the ERP `students` table | `Learner` (`HasApiTokens`) | Mobile → OTP; account created by admin after offline payment |

**Why tokens on `Student`/`ParentContact` instead of creating `User` rows:** creating a `User` for every student and parent means a second identity table that has to be kept in sync with the ERP. Polymorphic Sanctum tokens avoid that.

### Login flows
```text
Student:  POST /api/v1/auth/student/request-otp {enrollment_number, mobile}
            → reuse StudentPortalController lookup (student_mobile only — NOT father_mobile)
            → send 6-digit OTP via WhatsApp (fallback SMS), store hashed, 5-min TTL, max 5 attempts
          POST /api/v1/auth/student/verify-otp {enrollment_number, otp, device_id, device_name}
            → revoke other tokens with ability "device:mobile" (1-device lock, see 02 §3)
            → issue token: abilities ["student", "device:mobile"], expires 90 days

Parent:   POST /api/v1/auth/parent/request-otp {mobile}
            → lookup by parent_contacts.primary_phone_hash (HMAC-SHA256 of last 10 digits, keyed by APP_KEY)
              OR students.father_mobile
          POST /api/v1/auth/parent/verify-otp {mobile, otp}
            → token abilities ["parent"]; response lists linked students for the switcher
          Every parent request sends X-Student-Id; server checks it is linked to that phone.
```

> **Fix the existing portal too:** `StudentPortalController::authenticate` accepts `father_mobile`, so a parent can log in **as** the student today. The new API must not copy this. Parents get their own read-only parent token.

### Schema changes for auth
| Table | Change |
| :--- | :--- |
| `parent_contacts` | add `primary_phone_hash` (string 64, indexed); backfill from decrypted `primary_phone` |
| `otp_codes` (new) | `id`, `identifier_hash`, `code_hash`, `purpose` (`student_login`/`parent_login`), `attempts`, `expires_at`, `consumed_at` |
| `device_tokens` (new) | `id`, `tokenable_type`, `tokenable_id`, `device_id`, `device_name`, `fcm_token`, `platform`, `app_version`, `last_seen_at`, `revoked_at`; one active `device:mobile` row per student |
| `personal_access_tokens` | already exists (migration `2025_06_25`) — no change |
| `learners` (new) | `id`, `name`, `mobile` (unique, normalised), `email`, `created_by`, `is_active`, `timestamps`. Kept apart from `students` so learners never reach attendance, fees, defaulter or college reports |

---

## 2. API Conventions

* **Base path:** `/api/v1/` in a new `routes/api_v1.php` (keeps the existing `routes/api.php` untouched).
* **Auth:** `Authorization: Bearer <token>`; middleware `auth:sanctum` + `abilities:student|parent|...`.
* **Response envelope:** existing endpoints mix `{data}` and `{success, data}`. All v1 endpoints use one shape:
  ```json
  { "success": true, "data": { }, "error": null, "meta": { "page": 1, "per_page": 20, "total": 134 } }
  ```
  Errors: `{ "success": false, "data": null, "error": { "code": "OTP_EXPIRED", "message": "..." } }` using HTTP 401/403/404/422/429. Use Laravel API Resources for formatting.
* **Validation:** Form Requests on every write endpoint, with the same rules mirrored in the client's Zod schemas.
* **Rate limits:** OTP request `3/10min` per identifier + `10/hour` per IP; OTP verify `5` attempts per code; authenticated reads `60/min`; content key endpoints `30/min`.
* **Pagination:** `?page=&per_page=` (max 50) on every list endpoint.
* **Docs:** annotate with `zircote/swagger-php` (already installed); publish at `/api/documentation` for staff only.
* **Versioning & force update:** `GET /api/v1/app-config` (public) → `{min_version, latest_version, maintenance_mode, attendance_threshold}`. The app blocks use below `min_version`.
* **Settings:** read the attendance threshold with the existing `Setting::get('attendance_threshold', 75)` instead of adding a new config table.

---

## 3. Endpoint Map (by module)

| Module | Endpoints | Reuses |
| :--- | :--- | :--- |
| **Auth** | `POST auth/student/request-otp`, `auth/student/verify-otp`, `auth/parent/request-otp`, `auth/parent/verify-otp`, `POST auth/logout`, `POST auth/device/fcm-token`, `DELETE account` (Play Store deletion request) | `StudentPortalController` lookup |
| **Profile & ID** | `GET me`, `GET me/id-card` (QR payload), `POST me/update-request` | `StudentApiController::profile`, `IdCardTemplate`, portal `requestUpdate` |
| **Documents** | `GET documents`, `POST documents` (multipart → R2), `GET documents/{id}/url` (signed, 60 s) | — |
| **Attendance** | `GET attendance/summary`, `GET attendance?month=`, `GET leaves`, `POST leaves` | `StudentApiController::attendance`, `AttendanceController`, `LeaveApplication` |
| **Fees** | `GET fees/summary`, `GET fees/installments`, `GET payments`, `GET payments/{id}/receipt` (PDF) | portal `getPaymentData`, `StudentFee`, `Payment`, dompdf |
| **Timetable** | `GET timetable?week=` | `Timetable`, `TimeSlot` |
| **Daily Updates** | `GET daily-updates`, `POST daily-updates/{id}/read`; faculty: `POST daily-updates` | — |
| **Mentoring** | `GET mentors`, `GET mentors/{id}/slots`, `POST bookings`, `POST bookings/{id}/feedback` | `MentorGroup`, `MentorAllocation` |
| **Learning** | `GET courses`, `GET courses/{id}`, `POST courses/{id}/request`, `GET lessons/{id}/playback` (signed HLS URL), `GET lessons/{id}/key` (AES key), `POST lessons/{id}/progress` | `CertificateTemplate` |
| **Certificates** | `GET certificates`, `GET verify/{code}` (public, web) | `CertificateTemplate` |
| **Placement** | `GET opportunities`, `POST opportunities/{id}/apply`, `GET applications`, `GET readiness-score`, `GET/PUT resume`, `POST resume/polish` (AI), `POST resume/render?template=` | `students.placement_*`, `PlacementController` |
| **OJT** | `GET ojt/logs`, `POST ojt/logs`, `POST ojt/logs/{id}/signoff-photo` | — |
| **Alumni** | `GET alumni?batch=&country=`, `PUT me/career` | `AlumniController`, `students.current_employer` |
| **Notifications** | `GET notifications`, `POST notifications/{id}/read` | existing `NotificationController` logic |
| **Config** | `GET app-config` (public) | `Setting` |

Parent tokens can call only these, read-only, scoped by `X-Student-Id`: **Profile, Attendance, Fees, Timetable, Daily Updates, Notifications**.

Learner tokens (ability `learner`) can call only **Auth, `me`, Learning, Certificates, Notifications, Config**. New endpoints: `POST auth/learner/request-otp`, `auth/learner/verify-otp`; public `GET catalog` and `GET catalog/{course}` (no login) for the web catalog. Admin (web): create learner + unlock course, with a payment reference required.

---

## 4. New Tables — Key Columns

| Table | Key columns |
| :--- | :--- |
| `student_documents` | `student_id`, `type` (10th/12th/aadhaar/…), `r2_key`, `mime`, `size`, `status` (pending/approved/rejected), `reviewed_by`, `reviewed_at`, `remarks` |
| `daily_updates` / `daily_update_reads` | `batch_id`, `subject_id`, `faculty_id`, `title`, `body`, `attachments` (json R2 keys), `published_at` / `daily_update_id`, `student_id`, `read_at` |
| `mentoring_slots` / `mentoring_bookings` / `mentoring_feedback` | `mentor_id`, `starts_at`, `ends_at`, `capacity`, `mode` / `slot_id`, `student_id`, `status` / `booking_id`, `rating` (1–5), `comment` |
| `learning_courses` / `learning_modules` / `learning_lessons` | `title`, `price`, `validity_days`, `is_published` / `course_id`, `position` / `module_id`, `type` (video/audio/textbook), `r2_prefix`, `duration_seconds`, `is_free_preview`, `encryption_key` (encrypted cast) |
| `learning_enrollments` | `student_id`, `course_id`, `unlocked_by`, `payment_reference`, `starts_at`, `expires_at` |
| `learning_progress` | `student_id`, `lesson_id`, `watched_seconds`, `completed_at` (unique `student_id`+`lesson_id`) |
| `student_certificates` | `student_id`, `course_id`, `verify_code` (unique), `r2_key`, `issued_at` |
| `student_resumes` | `student_id`, `profile` (json), `ai_summary`, `ai_generated_at`, `template_no`, `r2_key` |
| `placement_opportunities` / `placement_applications` | `title`, `employer`, `country`, `type` (job/internship), `eligibility` (json: min attendance, zero dues, course ids), `deadline` / `opportunity_id`, `student_id`, `status`, `offer_r2_key` |
| `ojt_logbooks` | `student_id`, `hotel`, `department`, `log_date`, `activities`, `supervisor_photo_r2_key`, `approved_by` |
| `alumni_achievements` | `student_id`, `title`, `description`, `achieved_on`, `is_public` |

**Learners in learning tables:** `learning_enrollments`, `learning_progress` and `student_certificates` use a polymorphic owner (`owner_type` + `owner_id` → `Student` or `Learner`) instead of a bare `student_id`. Certificates also store a `kind` (`student` / `online`) to pick the template wording.

All tables: `timestamps`, foreign keys with `cascadeOnDelete` only where the child is meaningless without the parent (e.g., `learning_progress`). Use `restrictOnDelete` for anything financial or certificate-related.
