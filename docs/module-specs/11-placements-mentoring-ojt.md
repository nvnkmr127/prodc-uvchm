# Module 11 — Placements, Mentoring, OJT & Resume Builder

> **Source basis:** Inspected directly against the UVCHM Laravel 11 repository (`routes/web.php`, `routes/api_v1.php`, `routes/api_v1_staff.php`, `routes/console.php`, controllers, Form Requests, services, models, export, console command, migrations, Blade views, and feature tests).

---

## 1. Module Overview

Module 11 covers student career readiness, employer placements, faculty mentoring, On-the-Job Training (OJT) logbooks, and ATS resume generation across three surfaces:

1. **Web Placement Portal** (`/placement-login`, `/placement-portal/*`): Legacy Blade admin portal for Placement Officers and Admins to track student placement statuses, bulk-update records, view per-course placement rates, and export Excel reports with embedded student profile photos.
2. **Staff Mobile API** (`/api/v1/staff/*`): Sanctum-authenticated endpoints for managing placement opportunities and applications, mirroring the Placement Portal (with latest AI interview scores), publishing/managing mentoring slots and booking statuses, and reviewing/approving OJT logbooks.
3. **Student Mobile API** (`/api/v1/*`): Sanctum-authenticated endpoints for browsing eligible placement opportunities, applying, viewing offer letters and readiness scores, discovering mentors and booking/rating mentoring sessions, maintaining OJT logbooks with supervisor sign-off photos, and building/AI-polishing/exporting ATS PDF resumes.

**Scheduled automation:** `mentoring:send-reminders` runs every 15 minutes (`Asia/Kolkata`) to dispatch push notifications 1 hour before confirmed mentoring sessions.

---

## 2. Features & Sub-Features

### 2.1 Placement Opportunities & Applications (API)
- Staff creation of job/internship opportunities with optional JSON eligibility rules (`course_ids`, `min_attendance`, `zero_dues`) and deadline.
- Automatic push notification fan-out to all active eligible students when an active opportunity is created.
- Student browsing of active, non-expired opportunities annotated with per-student eligibility status, failure reasons, and existing application status.
- Student application submission with eligibility enforcement.
- Staff application status transitions (`applied`, `shortlisted`, `interview`, `offered`, `placed`, `rejected`), optional remarks, and offer letter upload to Cloudflare R2.
- Automatic sync back to `students.placement_status`, `students.placed_at`, and `students.placement_designation` when status becomes `offered` or `placed`.
- Student signed R2 URL retrieval for offer letters (60-second expiry).
- Student Placement Readiness Score calculation (0–100 across 5 equally weighted 20-point pillars via `ReadinessScoreService`).

### 2.2 Placement Portal (Web + Staff API Mirror)
- Dedicated phone-based Placement Officer login/logout (`/placement-login`, `/placement-logout`).
- Student placement directory with search, course, batch, and placement status filters (excluding dropped/inactive statuses on web; `status = 'active'` only on API).
- Summary KPI cards (total, Job, Internship, Training, Not Placed, placement rate %) and per-course placement rate breakdown (web).
- Latest finished AI mock interview attachment per student (Staff API only).
- Single-student placement record update and bulk multi-student update.
- Excel (`.xlsx`) export via `StudentPlacementExport` with embedded student profile photos.

### 2.3 Faculty Mentoring
- Mentor directory listing active `staff` role users with optional department filter, availability flag, and count of upcoming slots.
- Student view of future slots for a mentor with dynamically calculated `spots_remaining`.
- Concurrency-safe slot booking using `DB::transaction` + `lockForUpdate()`, supporting re-booking of a previously cancelled booking by the same student.
- Staff notification on new booking.
- Student session feedback submission (1–5 star rating + optional comment, upsert per booking).
- Staff slot CRUD (list own slots with bookings, create, delete) and booking status update (`confirmed`, `completed`, `cancelled`).
- Automated 1-hour reminder command (`mentoring:send-reminders`) notifying both student and mentor.

### 2.4 OJT (On-the-Job Training) Logbooks
- Student CRUD (list own logs, create daily log entry with hotel, department, date, and activities).
- Student upload/replacement of supervisor sign-off photo/PDF stored in Cloudflare R2 (`ojt-signoffs/{student_id}/{uuid}.{ext}`), deleting the previous R2 object on overwrite.
- Staff review list (optional `?pending=1` filter) and approval action stamping `approved_by` and `approved_at`.

### 2.5 ATS Resume Builder
- Get-or-create student resume record with automatic profile pre-fill from student data, attendance percentage, and up to 10 most recent unique `(hotel, department)` OJT entries.
- Profile JSON and template number (1–12) updates.
- One-shot AI career summary and bullet-point polish via OpenRouter Chat Completions API (persisted once; subsequent calls return cached `ai_summary` without re-calling OpenRouter).
- PDF rendering via DomPDF (`resources/views/resumes/ats.blade.php`) with 12 accent colour palettes, uploaded to R2 (`resumes/{student_id}/resume-t{template}.pdf`), returning a 60-second signed URL.

---

## 3. Functional Logic

### 3.1 Web Routes (`routes/web.php`)

| Method | URI | Name | Controller Method | Middleware |
|---|---|---|---|---|
| GET | `/placement-login` | `placement-officer.login` | `Admin\PlacementAuthController@showLoginForm` | web |
| POST | `/placement-login` | `placement-officer.login.submit` | `Admin\PlacementAuthController@login` | web |
| POST | `/placement-logout` | `placement-officer.logout` | `Admin\PlacementAuthController@logout` | web |
| GET | `/placement-portal` | `placement-portal.index` | `Admin\PlacementController@index` | `auth` + constructor closure |
| PUT | `/placement-portal/update/{student}` | `placement-portal.update` | `Admin\PlacementController@update` | `auth` + constructor closure |
| POST | `/placement-portal/bulk-update` | `placement-portal.bulk-update` | `Admin\PlacementController@bulkUpdate` | `auth` + constructor closure |
| GET | `/placement-portal/export` | `placement-portal.export` | `Admin\PlacementController@export` | `auth` + constructor closure |

### 3.2 Student API Routes (`routes/api_v1.php`)

Read group middleware: `auth:sanctum`, `abilities:student`, `throttle:api-v1-read`.  
Write group middleware: `auth:sanctum`, `abilities:student`, `throttle:api-v1-write`.

| Method | URI | Name | Controller Method | Service Method |
|---|---|---|---|---|
| GET | `/api/v1/mentors` | `mentors.index` | `StudentMentoringController@mentors` | `MentoringService::listMentors()` |
| GET | `/api/v1/mentors/{mentor}/slots` | `mentors.slots` | `StudentMentoringController@slots` | `MentoringService::listAvailableSlots()` |
| GET | `/api/v1/bookings` | `bookings.index` | `StudentMentoringController@bookings` | Direct Eloquent query |
| POST | `/api/v1/bookings` | `bookings.store` | `StudentMentoringController@storeBooking` | `MentoringService::bookSlot()` |
| POST | `/api/v1/bookings/{booking}/feedback` | `bookings.feedback` | `StudentMentoringController@storeFeedback` | `MentoringService::submitFeedback()` |
| GET | `/api/v1/ojt/logs` | `ojt.logs.index` | `StudentOjtController@index` | `OjtService::listForStudent()` |
| POST | `/api/v1/ojt/logs` | `ojt.logs.store` | `StudentOjtController@store` | `OjtService::createLog()` |
| POST | `/api/v1/ojt/logs/{log}/signoff-photo` | `ojt.logs.signoff-photo` | `StudentOjtController@uploadSignoffPhoto` | `OjtService::uploadSignoffPhoto()` |
| GET | `/api/v1/opportunities` | `opportunities.index` | `StudentPlacementController@opportunities` | `PlacementService::listOpportunitiesForStudent()` |
| GET | `/api/v1/applications` | `applications.index` | `StudentPlacementController@applications` | Direct Eloquent query |
| GET | `/api/v1/applications/{application}/offer` | `applications.offer` | `StudentPlacementController@offerUrl` | `PlacementService::offerSignedUrl()` |
| POST | `/api/v1/opportunities/{opportunity}/apply` | `opportunities.apply` | `StudentPlacementController@apply` | `PlacementService::apply()` |
| GET | `/api/v1/readiness-score` | `readiness-score` | `StudentPlacementController@readinessScore` | `ReadinessScoreService::calculate()` |
| GET | `/api/v1/resume` | `resume.show` | `StudentResumeController@show` | `ResumeService::getOrCreate()` |
| PUT | `/api/v1/resume` | `resume.update` | `StudentResumeController@update` | `ResumeService::updateProfile()` |
| POST | `/api/v1/resume/polish` | `resume.polish` | `StudentResumeController@polish` | `ResumeService::polishWithAi()` |
| POST | `/api/v1/resume/render` | `resume.render` | `StudentResumeController@render` | `ResumeService::renderPdfToR2()` |

### 3.3 Staff API Routes (`routes/api_v1_staff.php`)

Base middleware (file-level): `auth:sanctum`, `abilities:staff` (registered in `bootstrap/app.php`).

**Group A:** `role:faculty|staff|super-admin|admin|college-admin`

| Method | URI | Name | Controller Method | Service Method |
|---|---|---|---|---|
| GET | `/api/v1/staff/mentoring/slots` | `mentoring.slots.index` | `StaffMentoringController@index` | Direct Eloquent query (`limit(50)`) |
| POST | `/api/v1/staff/mentoring/slots` | `mentoring.slots.store` | `StaffMentoringController@store` | `MentoringService::createSlot()` |
| DELETE | `/api/v1/staff/mentoring/slots/{slot}` | `mentoring.slots.destroy` | `StaffMentoringController@destroy` | Direct `delete()` |
| POST | `/api/v1/staff/mentoring/bookings/{booking}/status` | `mentoring.bookings.status` | `StaffMentoringController@updateBookingStatus` | Direct `update()` |
| GET | `/api/v1/staff/ojt/logs` | `ojt.logs.index` | `StaffOjtController@index` | Direct Eloquent query (`limit(50)`) |
| POST | `/api/v1/staff/ojt/logs/{log}/approve` | `ojt.logs.approve` | `StaffOjtController@approve` | `OjtService::approve()` |
| GET | `/api/v1/staff/placements/opportunities` | `placements.opportunities.index` | `StaffPlacementController@index` | Direct Eloquent query (`limit(50)`) |
| POST | `/api/v1/staff/placements/opportunities` | `placements.opportunities.store` | `StaffPlacementController@store` | `PlacementService::createOpportunity()` |
| POST | `/api/v1/staff/placements/applications/{application}/status` | `placements.applications.status` | `StaffPlacementController@updateApplicationStatus` | `PlacementService::updateApplicationStatus()` |

**Group B:** `role:staff|faculty|super-admin|admin|college-admin`

| Method | URI | Name | Controller Method | Backing Implementation |
|---|---|---|---|---|
| GET | `/api/v1/staff/placement-login` | `placement-login.form` | `StaffPlacementPortalController@showLoginForm` | Returns `['pin_required' => true]` |
| POST | `/api/v1/staff/placement-login` | `placement-login` | `StaffPlacementPortalController@login` | Delegates to `Admin\PlacementAuthController@login` |
| POST | `/api/v1/staff/placement-logout` | `placement-logout` | `StaffPlacementPortalController@logout` | Delegates to `Admin\PlacementAuthController@logout` |
| GET | `/api/v1/staff/placement-portal` | `placement-portal.index` | `StaffPlacementPortalController@index` | Paginated JSON + latest `InterviewSession` |
| PUT | `/api/v1/staff/placement-portal/update/{student}` | `placement-portal.update` | `StaffPlacementPortalController@update` | Direct `Student::update()` |
| POST | `/api/v1/staff/placement-portal/bulk-update` | `placement-portal.bulk-update` | `StaffPlacementPortalController@bulkUpdate` | Delegates to `Admin\PlacementController@bulkUpdate` |
| GET | `/api/v1/staff/placement-portal/export` | `placement-portal.export` | `StaffPlacementPortalController@export` | Delegates to `Admin\PlacementController@export` |

### 3.4 Scheduled Command (`routes/console.php`)

- `mentoring:send-reminders` (`App\Console\Commands\SendMentoringReminders`) → `MentoringService::sendUpcomingReminders()`, scheduled `->everyFifteenMinutes()->timezone('Asia/Kolkata')`.

---

## 4. Business Logic

### 4.1 Placement Eligibility & Application Lifecycle (`PlacementService`)
- **Opportunity visibility:** Active (`is_active = true`) and either `deadline IS NULL` or `deadline >= today (Asia/Kolkata)`. Ordered by `deadline ASC, id DESC`.
- **Eligibility checks (`checkEligibility()`):** Evaluated sequentially; all failing rules append a human-readable string to `reasons`:
  1. `course_ids` (array): Checks `($student->batch?->course_id ?? $student->getAttribute('course_id'))` against integer-cast `course_ids`. Fail reason: `'Course not eligible'`.
  2. `min_attendance` (numeric): Computes attendance percentage across **all** `attendances` rows for the student, counting `['present', 'late', 'half_day']` as present. If student has `0` attendance records, returns `100.0%`. Fail reason: `"Attendance {$pct}% is below {$min}%"`.
  3. `zero_dues` (bool): Checks `StudentFee::where('student_id', $student->id)->whereIn('status', ['unpaid', 'partial'])->exists()`. Fail reason: `'Pending fee dues'`.
- **Application submission (`apply()`):** Rejects closed opportunities, past deadlines (`deadline < startOfDay('Asia/Kolkata')`), or ineligible students with `InvalidArgumentException` (HTTP `422`). Uses `PlacementApplication::firstOrCreate(['opportunity_id', 'student_id'], ['status' => 'applied'])`.
- **Opportunity broadcast (`createOpportunity()`):** When `is_active = true`, loads all `Student::where('status', 'active')`, filters by `checkEligibility()`, and calls `NotificationService::notify()` with type `'placement_opportunity'` and channel `'placements'`.
- **Status update (`updateApplicationStatus()`):** Allowed statuses: `applied`, `shortlisted`, `interview`, `offered`, `placed`, `rejected`. If an offer file is supplied, uploads to R2 at `placement-offers/{student_id}/{uuid}.{ext}` (does not delete old offer object). When status is `offered` or `placed`, updates the `students` table:
  - `placement_status`: `'Placed'` if `placed`, else `'Offered'`.
  - `placed_at`: `now()` if `placed`, else preserves existing value. *(See §13 discrepancy: `students.placed_at` is a string company-name column in the web portal and Excel export.)*
  - `placement_designation`: `$application->opportunity?->title`.

### 4.2 Separate Placement Portal Authentication (`PlacementAuthController`)
- Strips non-digits from submitted `phone` and extracts the last 10 digits (`$last10`).
- Looks up `User` where `phone` matches raw input, digits-only input, or `LIKE %{$last10}`.
- Ensures Spatie role `Placement Officer` exists (creates it on the fly if missing).
- Authorization check: if user lacks `Placement Officer`, `super-admin`, `college-admin`, or `admin`, **auto-assigns `Placement Officer`** if user has role `staff` or permission `view students`; otherwise rejects.
- Logs user in via `Auth::login($user)` and redirects to `placement-portal.index`.
- **No password, OTP, or PIN is verified**, even though `users.placement_pin` exists in the schema and `StaffPlacementPortalController::showLoginForm()` returns `['pin_required' => true]`.

### 4.3 Placement Readiness Score (`ReadinessScoreService`)
Total score is `round(sum)` clamped to `0–100` across five 20-point components:
1. **Attendance (0–20):** Threshold from `Setting::get('attendance_threshold', 75)`. `0` records = 20.0 (100%). Meets/exceeds threshold = 20.0; else proportional `($pct / max(1.0, $threshold)) * 20`.
2. **Fee clearance (0–20):** No fees or no `unpaid`/`partial` fees = 20.0; else proportional `min(1.0, paid / total) * 20`.
3. **Training & OJT (0–20):** `4.0` points per `OjtLogbook` row (capped at 20.0, i.e. 5 logs).
4. **Resume (0–20):** `0.0` if no record; `8.0` base + `4.0` if both `profile.headline` and `profile.skills` non-empty + `4.0` if `ai_summary` non-empty + `4.0` if `r2_key` non-empty.
5. **Practice (0–20):** Average of `avg_quiz_score` (%) and `avg_interview_score / 5 * 100` (%) from `AiPracticeService::summary()`; `0.0` if neither attempted.

### 4.4 Mentoring Slot Booking, Cancellation, Feedback & Reminders (`MentoringService`)
- **Mentor listing:** `User::role('staff')->where('status', 'active')`, optionally filtered by `department`, with count of slots where `starts_at > now()`.
- **Available slots:** Slots with `starts_at > now()`. Active bookings count excludes `status = 'cancelled'`. `spots_remaining = max(0, capacity - active_bookings_count)`.
- **Booking (`bookSlot()`):** Inside `DB::transaction`, acquires row lock (`lockForUpdate()`) on `mentoring_slots`:
  - Rejects if student already has a non-cancelled booking for that slot.
  - Rejects if `active_bookings_count >= capacity`.
  - If student previously had a `cancelled` booking for that slot, **reactivates** it (`status = 'confirmed'`, new `topic`, `reminded_at = null`); otherwise creates a new `confirmed` booking.
  - After transaction commits, notifies mentor (`mentoring_booked`, channel `mentoring`).
- **Feedback (`submitFeedback()`):** Ownership check (`booking.student_id === student.id`), then `MentoringFeedback::updateOrCreate(['booking_id'], ['rating', 'comment'])`.
- **Reminders (`sendUpcomingReminders()`):** Queries `confirmed` bookings with `reminded_at IS NULL` whose slot `starts_at` is within `[now(), now() + 60 minutes]`. Dispatches `mentoring_reminder` push notifications to **both** student and mentor, formatted in `Asia/Kolkata`, then sets `reminded_at = now()`.

### 4.5 OJT Logbook Entries & Verification (`OjtService`)
- Students log `hotel`, `department`, `log_date`, `activities` (ordered by `log_date DESC, id DESC`).
- Uploading a sign-off photo stores the file on disk `r2` at `ojt-signoffs/{student_id}/{uuid}.{ext}`, deletes any previous `supervisor_photo_r2_key` from `r2`, and updates the column.
- Staff approval sets `approved_by = $staff->id` and `approved_at = now()`.

### 4.6 Resume Building, AI Polish & PDF Export (`ResumeService`)
- **Autofill (`autofillProfile()`):** Pulls `name`, `email`, `student_mobile`, `course.name` (fallback `'Hospitality Management'`), `enrollment_number`, attendance percentage (`null` if 0 records), hardcoded headline `'Hospitality & Hotel Management Candidate'`, default 4 skills, up to 10 most recent OJT logs deduplicated by `hotel|department`, and default languages `['English', 'Telugu']`.
- **AI polish (`polishWithAi()`):** One-shot idempotent call. If `ai_generated_at !== null && !empty($resume->ai_summary)`, returns existing record without calling OpenRouter. Otherwise calls `POST {base_url}/chat/completions` (20s timeout) with Bearer token and JSON-encoded `profile`, storing plain-text response in `ai_summary` and timestamp in `ai_generated_at`.
- **PDF rendering (`renderPdfToR2()`):** Clamps `template_no` to `[1, 12]`, renders Blade view `resumes.ats` via DomPDF (`Barryvdh\DomPDF\Facade\Pdf`), stores bytes on `r2` at `resumes/{student_id}/resume-t{template}.pdf`, updates `template_no` and `r2_key`, and returns a 60-second `SignedFile::url()`.

---

## 5. Options & Configurations

| Config / Setting | Location | Default | Purpose |
|---|---|---|---|
| `services.openrouter.key` | `config/services.php` | `''` (throws 503 if empty) | Bearer API key for OpenRouter AI resume polish |
| `services.openrouter.base_url` | `config/services.php` | `https://openrouter.ai/api/v1` | OpenRouter API endpoint base URL |
| `services.openrouter.model` | `config/services.php` | `meta-llama/llama-3.1-8b-instruct:free` | LLM model used for resume career summary |
| `filesystems.disks.r2` | `config/filesystems.php` | Cloudflare R2 disk | Storage for offer letters, OJT sign-off photos, resume PDFs |
| `Setting::get('attendance_threshold', 75)` | `settings` table | `75` | Threshold for full 20 points in Readiness Score |
| `ResumeService::MAX_TEMPLATES` | `app/Services/ResumeService.php` | `12` | Valid accent-colour template range (1–12) |
| Signed URL TTL | `SignedFile::url($key, 60)` | `60` seconds | Expiry for offer letters, OJT photos, resume PDFs |
| Dropped statuses list | `Admin\PlacementController` | `['dropout', 'dropped', 'discontinued', 'inactive', 'left', 'cancelled']` | Excluded from web placement portal stats & export |
| API pagination/limits | Staff controllers | `per_page` 1–50 (default 25) for placement portal; hard `limit(50)` for opportunities, slots, OJT logs | Prevents unbounded result sets |
| Reminder window | `MentoringService::sendUpcomingReminders()` | `60` minutes ahead, cron every `15` min (`Asia/Kolkata`) | Window to send mentoring push reminders |

---

## 6. User Workflows

1. **Placement Opportunity → Offer Letter:**
   Staff creates active opportunity (`POST /api/v1/staff/placements/opportunities`) → eligible active students receive push → student views eligibility (`GET /api/v1/opportunities`) → student applies (`POST /api/v1/opportunities/{id}/apply`) → staff updates status to `offered`/`placed` with optional PDF (`POST /api/v1/staff/placements/applications/{id}/status`) → student's `students.placement_status` updates → student fetches 60s signed offer URL (`GET /api/v1/applications/{id}/offer`).
2. **Legacy Web Placement Tracking:**
   Officer enters phone at `/placement-login` → session authenticated & redirected to `/placement-portal` → filters by course/batch/status/search → edits individual row (`PUT /update/{student}`) or bulk selects (`POST /bulk-update`) → exports `.xlsx` with embedded photos (`GET /export`).
3. **Mentoring Session Lifecycle:**
   Staff creates slot (`POST /api/v1/staff/mentoring/slots`) → student lists mentors (`GET /api/v1/mentors`) and open slots (`GET /api/v1/mentors/{id}/slots`) → student books slot (`POST /api/v1/bookings`) → mentor receives push → 1 hr before start, cron notifies both → staff marks `completed` (`POST /api/v1/staff/mentoring/bookings/{id}/status`) → student posts 1–5 star rating (`POST /api/v1/bookings/{id}/feedback`).
4. **OJT Logbook & Verification:**
   Student creates log (`POST /api/v1/ojt/logs`) → uploads supervisor sign-off photo/PDF (`POST /api/v1/ojt/logs/{id}/signoff-photo`) → staff lists pending (`GET /api/v1/staff/ojt/logs?pending=1`) → staff approves (`POST /api/v1/staff/ojt/logs/{id}/approve`) → student sees `is_approved: true` and `approved_by_name`.
5. **Resume Builder:**
   Student calls `GET /api/v1/resume` (auto-fills from ERP & OJT) → edits profile & template (`PUT /api/v1/resume`) → calls `POST /api/v1/resume/polish` once → calls `POST /api/v1/resume/render?template=N` → downloads PDF via signed R2 URL.

---

## 7. Input & Output

All API endpoints wrap responses in `App\Http\Responses\ApiResponse` envelope `{success, data, error, meta}` (except the delegated Placement Portal actions noted in §13).

- **`POST /api/v1/staff/placements/opportunities`:** In: `title`, `employer`, `country?`, `type?` (`job|internship`), `description?`, `eligibility?` (`min_attendance`, `zero_dues`, `course_ids[]`), `deadline?`, `is_active?`. Out (`201`): Created `PlacementOpportunity`.
- **`POST /api/v1/staff/placements/applications/{application}/status`:** In (multipart): `status`, `remarks?`, `offer?` (pdf/jpg/jpeg/png, max 5 MB). Out (`200`): Updated `PlacementApplication` with `opportunity` & `student`.
- **`GET /api/v1/opportunities`:** Out (`200`): Array of `{id, title, employer, country, type, description, deadline, eligible, ineligible_reasons[], application_status}`.
- **`GET /api/v1/applications`:** Out (`200`): Array of `{id, opportunity_id, title, employer, country, type, status, remarks, has_offer, applied_at}`.
- **`GET /api/v1/applications/{application}/offer`:** Out (`200`): `{url, expires_in: 60}`.
- **`GET /api/v1/readiness-score`:** Out (`200`): `{score, breakdown: {attendance, fee_clearance, training_and_courses, resume, practice}}`.
- **`GET /api/v1/staff/placement-portal`:** In: `placement_status?`, `search?`, `per_page?`. Out (`200`): Paginated students including `latest_interview: {id, role, scores, summary, finished_at}|null` + `meta: {current_page, last_page, total}`.
- **`PUT /api/v1/staff/placement-portal/update/{student}`:** In: `placement_status`, `placement_designation?`, `current_employer?`, `placed_at?` (date). Out (`200`): Fresh `Student`.
- **`POST /api/v1/staff/mentoring/slots`:** In: `starts_at`, `ends_at` (`after:starts_at`), `capacity?` (1–20), `mode?` (`in_person|online|phone`), `notes?`. Out (`201`): Created `MentoringSlot`.
- **`POST /api/v1/bookings`:** In: `slot_id`, `topic?`. Out (`201`): `MentoringBooking`.
- **`POST /api/v1/bookings/{booking}/feedback`:** In: `rating` (1–5), `comment?`. Out (`201`): `MentoringFeedback`.
- **`POST /api/v1/ojt/logs`:** In: `hotel`, `department`, `log_date`, `activities`. Out (`201`): Formatted log object.
- **`POST /api/v1/ojt/logs/{log}/signoff-photo`:** In (multipart): `photo` (jpg/jpeg/png/webp/pdf, max 5 MB). Out (`200`): Formatted log object (`has_signoff_photo: true`).
- **`PUT /api/v1/resume`:** In: `profile` (array), `profile.full_name?`, `profile.headline?`, `profile.email?`, `profile.phone?`, `profile.skills?`, `profile.languages?`, `template_no?` (1–12). Out (`200`): `StudentResume`.
- **`POST /api/v1/resume/render`:** In: `template?` (1–12). Out (`200`): `{template_no, r2_key, url, expires_in: 60}`.
- **Excel Export (`StudentPlacementExport`):** Columns: `Profile Photo` (80px drawing overlay), `Student Name`, `Batch Name`, `Passing Year`, `Mobile`, `Email`, `Placement Status`, `Placed At (Company)`, `Designation`. Row height 85, header height 25.

---

## 8. Validations & Error Handling

| FormRequest / Method | Key Rules | Error Response |
|---|---|---|
| `StorePlacementOpportunityRequest` | `title`, `employer` required; `type` in `job,internship`; `min_attendance` 0–100; `course_ids.*` exists `courses,id` | `422` validation |
| `StaffPlacementController@updateApplicationStatus` | `status` in `applied,shortlisted,interview,offered,placed,rejected`; `remarks` max 500; `offer` pdf/jpg/jpeg/png max 5120 KB | `422` validation |
| `PlacementService@apply` | Closed / past deadline / ineligible | `422` `INELIGIBLE` |
| `StudentPlacementController@offerUrl` | Non-owner → `403 FORBIDDEN`; no offer key → `404 NOT_FOUND` | `403` / `404` |
| `PlacementController@update` / `bulkUpdate` | `student_ids` required array existing in `students`; `placement_status` required string | Redirect with validation errors |
| `PlacementAuthController@login` | `phone` required string; no matching user or unauthorized role | Redirect back with `phone` error |
| `StoreMentoringSlotRequest` | `starts_at` date; `ends_at` date `after:starts_at`; `capacity` 1–20; `mode` in `in_person,online,phone`; `notes` max 255 | `422` validation |
| `BookMentoringSlotRequest` | `slot_id` exists `mentoring_slots,id`; `topic` max 255 | `422` validation |
| `MentoringService@bookSlot` | Duplicate active booking or slot full | `422` `BOOKING_ERROR` |
| `StoreMentoringFeedbackRequest` | `rating` int 1–5; `comment` max 1000 | `422` validation |
| `MentoringService@submitFeedback` | Non-owner booking | `403` `FORBIDDEN` |
| `StaffMentoringController@destroy` / `updateBookingStatus` | Non-owner slot/booking → `403 FORBIDDEN`; `status` in `confirmed,completed,cancelled` | `403` / `422` |
| `StoreOjtLogRequest` | `hotel` max 255, `department` max 120, `log_date` date, `activities` max 4000 | `422` validation |
| `UploadOjtSignoffPhotoRequest` | `photo` required file `jpg,jpeg,png,webp,pdf`, max 5120 KB | `422` validation |
| `StudentOjtController@uploadSignoffPhoto` | Non-owner log | `403` `FORBIDDEN` |
| `UpdateResumeRequest` | `profile` required array; `template_no` int 1–12 | `422` validation |
| `ResumeService@polishWithAi` | Missing key / OpenRouter HTTP failure / empty summary | `503` `AI_UNAVAILABLE` |

---

## 9. Roles & Permissions

| Surface | Guard / Token | Roles / Permissions Checked |
|---|---|---|
| Web `/placement-login`, `/placement-logout` | Public web | None on form/submit; `login()` matches `Placement Officer`, `super-admin`, `college-admin`, `admin` — **auto-assigns `Placement Officer`** to any `staff` role or `view students` permission user |
| Web `/placement-portal/*` | `auth` session | Constructor closure: `hasRole('super-admin') \|\| hasRole('admin') \|\| hasRole('college-admin') \|\| hasRole('Placement Officer') \|\| can('view students')` (else `403`) |
| Staff API: Mentoring / OJT / Placements | `auth:sanctum`, `abilities:staff` | `role:faculty\|staff\|super-admin\|admin\|college-admin` (plus ownership check on mentoring slot delete & booking status update) |
| Staff API: Placement Portal | `auth:sanctum`, `abilities:staff` | `role:staff\|faculty\|super-admin\|admin\|college-admin` *(broader than web portal — no `Placement Officer` / `view students` check)* |
| Student API (all Module 11 routes) | `auth:sanctum`, `abilities:student` | Authenticated `Student` model; ownership checks on `offerUrl`, `storeFeedback`, `uploadSignoffPhoto` |

No dedicated granular Spatie permission (e.g. `manage placements`, `approve ojt`) is defined or enforced on these routes.

---

## 10. Dependencies & Integrations

- **Internal services:**
  - `App\Services\NotificationService` (dispatches queued `App\Jobs\SendPush` for `placement_opportunity`, `mentoring_booked`, `mentoring_reminder`).
  - `App\Services\ReadinessScoreService` & `App\Services\AiPracticeService` (readiness score computation).
  - `App\Support\SignedFile` (60-second signed URLs for R2 objects).
  - `App\Traits\StudentPhotoHelper::hasRealPhoto()` (photo check in `StudentPlacementExport`).
- **Internal models (cross-module):** `Student`, `User`, `Course`, `Batch`, `Attendance`, `StudentFee`, `Setting`, `InterviewSession`.
- **External services & packages:**
  - **Cloudflare R2** (`Storage::disk('r2')`): offer letters, OJT sign-off photos, rendered resume PDFs.
  - **OpenRouter API** (`Illuminate\Support\Facades\Http`): AI career summary generation.
  - **DomPDF** (`Barryvdh\DomPDF\Facade\Pdf`): ATS resume PDF rendering from Blade template.
  - **Maatwebsite Excel + PhpSpreadsheet**: `.xlsx` placement report export with embedded `Drawing` images.
  - **Laravel Sanctum & Spatie Laravel Permission**: Auth tokens and role/permission checks.

---

## 11. Database & Data Flow

| Table | Migration | Key Columns & Constraints |
|---|---|---|
| `students` (extended) | `2026_07_14_150431_add_placement_fields_to_students_table.php` | `placement_status` (string, nullable, default `'Not Placed'`), `placed_at` (string, nullable), `placement_designation` (string, nullable). Also `current_employer` from `2025_06_23_132550_add_alumni_fields_to_students_table.php` and `needs_escalation`/`escalated_at`/`escalated_by` from `2026_09_15_170000_add_mentoring_enhancements.php`. |
| `users` (extended) | `2026_07_14_151306_add_placement_pin_to_users_table.php`, `2026_09_15_170000_add_mentoring_enhancements.php` | `placement_pin` (string(4), nullable), `is_available` (boolean, default `true`). |
| `placement_opportunities` | `2026_12_06_000020_create_placement_tables.php` | `title`, `employer`, `country` (default `'India'`), `type` (`job\|internship`), `description`, `eligibility` (JSON), `deadline` (date), `is_active` (bool), `created_by` (FK `users`, nullOnDelete). Index `(is_active, deadline)`. |
| `placement_applications` | `2026_12_06_000020_create_placement_tables.php` | `opportunity_id` (FK cascade), `student_id` (FK cascade), `status` (default `'applied'`), `offer_r2_key`, `remarks`. Unique `(opportunity_id, student_id)`. Index `(student_id, status)`. |
| `mentoring_slots` | `2026_12_06_000016_create_mentoring_tables.php` | `mentor_id` (FK `users` cascade), `starts_at`, `ends_at`, `capacity` (default `1`), `mode` (default `'in_person'`), `notes`. Index `(mentor_id, starts_at)`. |
| `mentoring_bookings` | `2026_12_06_000016_create_mentoring_tables.php` | `slot_id` (FK cascade), `student_id` (FK cascade), `status` (default `'confirmed'`), `topic`, `reminded_at`. Unique `(slot_id, student_id)`. Index `(student_id, status)`. |
| `mentoring_feedback` | `2026_12_06_000016_create_mentoring_tables.php` | `booking_id` (unique FK cascade), `rating` (unsignedTinyInteger), `comment` (text). |
| `ojt_logbooks` | `2026_12_06_000017_create_ojt_logbooks_table.php` | `student_id` (FK cascade), `hotel`, `department`, `log_date`, `activities` (text), `supervisor_photo_r2_key`, `approved_by` (FK `users` nullOnDelete), `approved_at`. Index `(student_id, log_date)`. |
| `student_resumes` | `2026_12_06_000021_create_student_resumes_table.php` | `student_id` (unique FK cascade), `profile` (JSON), `ai_summary` (text), `ai_generated_at`, `template_no` (default `1`), `r2_key`. |

---

## 12. Edge Cases

- **Student with 0 attendance rows:** Treated as `100.0%` attendance in both `PlacementService::checkEligibility()` and `ReadinessScoreService::attendanceScore()`.
- **Student re-applying to same opportunity:** `firstOrCreate()` silently returns the existing application with HTTP `201` without resetting status or returning `409 Conflict`.
- **Student re-booking a cancelled mentoring slot:** Unique constraint `(slot_id, student_id)` is respected by updating the existing cancelled row back to `confirmed` and clearing `reminded_at` so a fresh reminder fires.
- **Concurrent mentoring slot booking:** Prevented by `DB::transaction()` + `MentoringSlot::lockForUpdate()`.
- **Overwriting OJT sign-off photo:** Old R2 object is deleted after uploading the new one; if `r2` delete fails or if offer letter is replaced in `PlacementService`, old offer letter R2 key is **not** deleted (orphan file).
- **Excel photo resolution:** `StudentPlacementExport::drawings()` tries `storage/app/public/{photo}`, then falls back to `student_photos/`, `students/`, and `student-photos/` prefixes; silently skips missing files.
- **One-shot AI resume polish:** Even if the student updates `profile` after calling `/resume/polish`, subsequent calls return the previously saved `ai_summary` without calling OpenRouter.
- **Deleting a mentoring slot with bookings:** Foreign key `cascadeOnDelete()` permanently removes all `mentoring_bookings` and `mentoring_feedback` rows without notifying affected students.
- **Academic year global scope:** Web `PlacementController` explicitly calls `withoutGlobalScope('academic_year')` on `Student`, `Batch`, and `Course`, whereas `StaffPlacementPortalController`, `PlacementService`, and `ResumeService` do not.

---

## 13. Existing Functionality Verification

### Feature Checklist (Verified by Automated Tests & Code Inspection)

- [x] Placement opportunity creation + push notification (`PlacementsTest`)
- [x] Eligibility check (`zero_dues`, `course_ids`) blocks ineligible student with `422` (`PlacementsTest`)
- [x] Student application + staff status update to `placed` with offer PDF upload to R2 (`PlacementsTest`)
- [x] Student signed offer URL retrieval (`PlacementsTest`)
- [x] Staff placement portal listing + single-student update (`StaffPlacementPortalTest`)
- [x] Mentoring slot creation, mentor listing, booking, feedback, capacity enforcement (`422`), and reminder command (`MentoringTest`)
- [x] OJT log creation, sign-off photo upload to R2, staff approval, and student readback (`OjtLogbookTest`)
- [x] Resume autofill (including OJT experience), update, one-shot OpenRouter polish, and PDF render to R2 (`ResumeBuilderTest`)
- [ ] Web `PlacementController` & `PlacementAuthController` (no automated feature tests found)
- [ ] `StudentPlacementExport` (no automated test found)

### Discrepancies, Security Issues & Gaps

1. **Critical — Phone-only login without PIN/password/OTP (`PlacementAuthController::login()`):** `users.placement_pin` exists in the DB and `StaffPlacementPortalController::showLoginForm()` returns `['pin_required' => true]`, yet neither `PlacementAuthController::login()` nor `resources/views/placement_officer/login.blade.php` accepts or checks a PIN, password, or OTP. Any user with `staff` role or `view students` permission is also **automatically granted the `Placement Officer` role** on login.
2. **Critical — `students.placed_at` type/meaning collision:** The migration defines `placed_at` as a nullable `string` used for **company name** by `PlacementController` and `StudentPlacementExport` (`'Placed At (Company)'`). However, `PlacementService::updateApplicationStatus()` writes `now()` (a timestamp) into `placed_at`, and `StaffPlacementPortalController::update()` validates `placed_at` as `'nullable|date'` while storing the company in `current_employer` (originally an alumni column).
3. **High — Incompatible `placement_status` values:** Web `PlacementController::index()` counts `Job`, `Internship`, `Training`, and `Not Placed`, and calculates `placement_rate` from `Job + Internship`. `PlacementService::updateApplicationStatus()` writes `'Placed'` or `'Offered'`, which are **excluded from all web KPI cards and placement rates**.
4. **High — Web redirects & binary stream leaked into Staff JSON API:** `StaffPlacementPortalController::login()`, `logout()`, and `bulkUpdate()` directly return `Admin\PlacementAuthController` / `Admin\PlacementController` responses (Blade redirects, session `Auth::login()` instead of Sanctum token). `export()` streams `.xlsx`.
5. **Medium — Orphaned `OjtService::signedPhotoUrl()`:** Exists in `OjtService` but has no controller route; staff cannot view uploaded supervisor sign-off photos via the API (`StaffOjtController::index()` returns raw Eloquent models, not `formatLog()`).
6. **Medium — Missing API endpoints:**
   - No staff endpoint to list individual applications for a specific placement opportunity (only `applications_count`).
   - No student endpoint to cancel a mentoring booking or withdraw a placement application.
   - No staff endpoint to reject/unapprove an OJT logbook entry.
   - No option to regenerate `ai_summary` on `/api/v1/resume/polish` after profile edits.
7. **Medium — Broad Staff API role gating:** `StaffPlacementPortalController` allows any `staff` or `faculty` role user (unlike web `PlacementController`, which requires `super-admin|admin|college-admin|Placement Officer` or `can('view students')`).
8. **Low — Hard `limit(50)` without pagination:** `StaffPlacementController::index()`, `StaffMentoringController::index()`, and `StaffOjtController::index()` return at most 50 records with no pagination metadata.
9. **Low — Slot validation gaps:** `StaffMentoringController::store()` does not validate that `starts_at` is in the future or check for overlapping slots for the same mentor.
10. **Low — Offer letter R2 cleanup:** Replacing an offer letter in `PlacementService::updateApplicationStatus()` does not delete the previous R2 object.
