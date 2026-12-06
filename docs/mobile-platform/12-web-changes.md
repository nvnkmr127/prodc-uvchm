# 12. Web Changes: What the Web ERP Needs for the Apps

The web admin **stays live** alongside the Staff app ([07 §1](./07-staff-app.md#1-decisions)). Both use the same business logic. This page lists everything that changes on the **web side** (Laravel Blade admin, public pages, server) so the apps can work.

**Status:** *Planned* = already a task in [11-build-plan.md](./11-build-plan.md). *Added* = was missing and is now a task there (task IDs below).

**Constraints (do not touch):**
* **Student portal login (`StudentPortalController::authenticate`):** Keep allowing **both** `student_mobile` and `father_mobile` on the web student portal.
* **Student & parent finance and attendance:** Do **not** touch the existing finance (fees, payments, receipts) or attendance logic/calculations for students and parents. Mobile APIs only read/expose the existing behaviour as-is.

**Where each screen lives:**
* **Web only:** bulk and content work (lesson uploads, question bank, learner accounts, announcements), settings, and the areas that stay web-only on purpose ([08 §7](./08-api-catalogue.md#7-web-only-on-purpose-no-api)).
* **Web and Staff app:** approvals and day-to-day work (documents, leave, profile changes, daily updates, mentoring slots).
* **Staff app only:** call sync, the one thing that has to run on the phone.

---

## 1. Fix first: security (Stage 0)

| Change | Where | Task | Status |
| :--- | :--- | :--- | :--- |
| Add login + dashboard role to the 5 open `api/college-admin/*` and `api/dashboard/*` routes (or delete if unused) | `routes/web.php` `api` prefix group | T0.2 | Planned |
| Delete `/csrf-debug`, `/test-route-conflict`, `/api/debug-realtime`, `/api/test`, `Api\TestController` routes | `routes/web.php`, `routes/api.php` | T0.3 | Planned |
| Remove `POST /api/attendance` and `/api/webhooks/attendance` (point to a missing method) | `routes/api.php` | T0.4 | Planned |
| Move `/api/v1/students/*` and `/api/v1/admin/students` under `/api/v1/staff/` | `routes/api.php` | T0.5 | Planned |
| Student portal continues allowing `father_mobile` alongside `student_mobile` (no change to web portal login; mobile API separates student and parent tokens in T1.7/T1.8) | `StudentPortalController::authenticate` | T0.6 | Skipped (No change) |

Details: [08 §3](./08-api-catalogue.md#3-fix-before-building-any-api-found-while-building-this-list).

## 2. Changes to existing web screens

| Screen | Change | Task | Status |
| :--- | :--- | :--- | :--- |
| **Settings** (`admin/settings`) | New "Mobile apps" section: attendance threshold, min/latest version per app, maintenance mode, staff APK link, push quiet hours | T1.2, T1.4, T1.10 | Planned |
| **Roles & permissions** | New roles (`principal`, `management`, `hod`, `placement-officer`, `alumni`) and permissions (`view call logs`, `listen call recordings`, `send announcements`) appear automatically after the seeder | T1.3 | Planned |
| **Users** (`admin/users/{user}`) | "Phones" panel: each signed-in staff phone (name, app version, last seen, notifications on/off) with **Sign out this phone**. From S-C: call sync on/off and last sync time | T1.18 | Added |
| **Student profile** (`admin/students/{student}`): **App** tab | Student's phone, last app login, notifications on/off, **Reset device** (lets them move to a new phone), parent accounts linked to this student | T2.9 | Added |
| **Student profile: Documents** tab | Uploaded documents with Verify / Reject + reason | T2.2 | Planned |
| **Student profile: Calls** tab | Timeline of calls with the student and parents, recordings player | T5.6 | Planned |
| **Enquiry and admission profiles** | Calls appear in the follow-up history | T5.6 | Planned |
| **Student requests** (`admin/student-requests`) | Requests from the app show up here as today; app user gets a push on decision | T3.3 | Planned |
| **Placement portal** (`placement-portal`) | Opportunities, eligibility rules, applications, offers | T6.1 | Planned |
| **Every module** | Logic moved from web controllers into services, web controller calls the service. **No visible change**; tests pin today's behaviour first (**do not alter existing student/parent finance or attendance logic**) | T1.12, T3.1, T5.1, T5.2, T7.1, T9.1–T9.8 | Planned |
| **Old student portal** (`/student/*`) | Kept until the Play launch, then shows a "Get the UVCHM app" page with the Play link (login disabled) | T10.4 | Added |

## 3. New web admin screens

| Screen | What it does | Task | Status |
| :--- | :--- | :--- | :--- |
| **Calls** (`admin/calls`) | KPIs, day-grouped feed, filters, recording player, delete with reason (Ridhzo `/calls` layout) | T5.6 | Planned |
| **Learning content** (`admin/learning`) | Courses → modules → lessons; upload video, audio, textbook PDF; start encryption/HLS packaging and see its progress; free-preview flag; publish | T8.5 | Added |
| **Course unlocks & learners** | Unlock a course for a student or learner (payment reference required), bundles, expiry; create learner accounts | T8.3 | Planned |
| **Daily updates** | Faculty can post from the web too (same as the Staff app) | T3.2 | Planned |
| **Mentoring slots** | Faculty availability, bookings, feedback | T4.3 | Planned |
| **OJT logbooks** | Review entries and supervisor sign-off photos | T4.4 | Planned |
| **Alumni approvals** | Approve or reject alumni sign-ups (Decision #5) | T10.1 | Planned |
| **Announcements & push stats** | Write a push to batches, courses, roles or everyone; schedule; see sent/failed and phones with notifications off | T9.9 | Added (web side) |
| **Account deletion requests** | Queue of requests from the app and the web page; complete within the published time | T10.2 | Planned |
| **AI question bank** (Phase 7) | Approve, edit, reject generated questions; upload transcripts | T11 | Planned |
| **Telugu script review** (Phase 8) | Edit and approve translations, upload dubbed audio, publish tracks | T12 | Planned |

## 4. New public pages (no login)

| Page | Why | Task | Status |
| :--- | :--- | :--- | :--- |
| `/verify/{code}` | Anyone scanning a certificate's QR sees it is genuine | T8.4 | Planned |
| `/courses` catalog | Online learners find courses and enquire on WhatsApp | T8.3 | Planned |
| `/privacy` | Google Play needs a public privacy policy URL; also linked from both apps (DPDP notice) | T2.10 | Added |
| `/delete-account` | Google Play also requires a way to request account deletion **from the web**, not only in the app. Mobile + OTP → creates a deletion request | T2.10 | Added |
| `/.well-known/assetlinks.json` | Android App Links: links in pushes, WhatsApp and emails open the app directly | T2.10 | Added |
| `/staff-app` download page | Staff download the signed APK; behind staff login (or a signed link sent to the staff member), never public; shows version and install steps | T1.19 | Added |

## 5. Server (cPanel)

| Change | Why | Task |
| :--- | :--- | :--- |
| Confirm Redis + Horizon in production, or switch to the `database` queue with a cron-run worker | Without a running worker, pushes, WhatsApp and OTPs never send ([06 risk 2](./06-quality-compliance-and-risks.md#5-risk-register)) | Phase 1 dependency ([10 §9](./10-prd.md#9-dependencies)) |
| Cloudflare R2 bucket and `.env` keys | Documents, receipts, recordings, course content | T1.5 |
| Firebase service-account values in `.env` | Push | T1.10 |
| Outbound HTTPS to `oauth2.googleapis.com`, `fcm.googleapis.com`, R2, OpenRouter | Push, storage, AI | T1.5, T1.10 |
| Cron entries for new jobs (push retries, token clean-up, call-key cache, recording deletion, quiet-hours release) | Scheduled work | With each task |
| `ffmpeg` on the machine that packages video (may not be the cPanel server) | HLS encryption | T8.1 |
