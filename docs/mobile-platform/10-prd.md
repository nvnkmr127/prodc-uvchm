# 10. PRD: UVCHM Student App, Staff App & Mobile API

| | |
| :--- | :--- |
| **Version** | 1.0, 2026-12-05 |
| **Status** | Ready for build. Open management decisions are listed in §10; each one blocks only the requirements named there |
| **Builds** | (1) `/api/v1` mobile API inside the existing Laravel ERP, (2) **Student app** (students, parents, alumni, online learners), (3) **Staff app** (faculty and administration) |
| **Build plan** | [11-build-plan.md](./11-build-plan.md): the ordered task list an AI coding agent (Antigravity) works through |
| **Detail docs** | This PRD says **what** and **why**. The **how** stays in docs 01–09, linked from every requirement. When this PRD and a detail doc disagree, the detail doc wins and this PRD is corrected |

---

## 1. Problem

UVCHM runs on a Laravel 11 ERP that only works in a desktop browser:
* **Students** can't see their attendance, fees, timetable or class updates on their phones (note: the web student portal continues accepting both `student_mobile` and `father_mobile`, and existing student/parent finance and attendance logic must not be modified).
* **Parents** hear about absences and dues only through WhatsApp messages, and can't check anything themselves.
* **Faculty and office staff** must be at a computer to mark attendance, follow up on enquiries, approve leave or take payments. Calls with parents and enquiries leave no record in the ERP.
* **Paid course content** (videos, textbooks) has no protected way to reach students.
* **Security:** three dashboard endpoints and a debug page are open without login today ([08 §3](./08-api-catalogue.md#3-fix-before-building-any-api-found-while-building-this-list)).

## 2. Goals and success metrics

| # | Goal | Metric | Target |
| :--- | :--- | :--- | :--- |
| G1 | Students use the app every day | Students active in the last 7 days ÷ enrolled students | ≥ 70% by 8 weeks after launch |
| G2 | Parents are informed without calling the college | Parent accounts with at least one login | ≥ 60% of students have one, 8 weeks after launch |
| G3 | Faculty work from their phones | Classes whose attendance is marked in the Staff app | ≥ 80% by the end of staff phase S-B |
| G4 | Every staff call with a student, parent or enquiry is on record | Staff with call sync on, among those who signed the notice | ≥ 95% |
| G5 | App and web always agree | Fee and payment totals: Staff app vs web admin on the same month | **100% match** (release blocker) |
| G6 | Apps are stable | Crash-free sessions (Firebase Crashlytics) | ≥ 99.5% |
| G7 | Apps are fast on cheap phones | API p95 for reads; cold start to dashboard | < 500 ms; < 3 s ([06 §3](./06-quality-compliance-and-risks.md#3-non-functional-targets)) |
| G8 | Paid content is not casually shared | Screens with video, audio or textbooks capture as black in screen recording | 100% (device checklist) |

## 3. Users

| User | Logs in with | Uses | Main jobs |
| :--- | :--- | :--- | :--- |
| **Student** | Enrollment number + mobile → OTP | Student app | Check attendance, fees, timetable, class updates; carry digital ID; learn; build a resume; apply to placements |
| **Parent** | Mobile → OTP; switch between children | Student app (read-only) | See each child's attendance, fees, timetable, daily updates; get alerts |
| **Alumni** | Same as student (`alumni` ability) | Student app | Directory, career updates, job referrals |
| **Online learner** (not a student) | Mobile → OTP | Student app (Learn + Profile only) | Watch purchased courses, get certificates |
| **Faculty** | Email + password → app PIN / fingerprint | Staff app | Mark attendance, post daily updates, mentor, approve requests, call parents |
| **Office staff / counsellor** | Same | Staff app | Enquiries, admissions, follow-up calls, student records, certificates |
| **Accountant** | Same + OTP (sensitive role) | Staff app | Payments, receipts, reminders, expenses |
| **Principal / management / HOD** | Same (+ OTP where sensitive) | Staff app | Dashboards, approvals, reports, call oversight |
| **Super-admin** | Same + OTP | Staff app + web | Users, roles, settings, system health |

Full auth design: [05 §1](./05-api-auth-and-data-model.md#1-authentication-design), staff security: [07 §4](./07-staff-app.md#4-security-staff-accounts-see-fees-salaries-and-personal-data).

## 4. Scope

**In scope**
1. Security fixes to the live ERP routes, before any new API ([08 §3](./08-api-catalogue.md#3-fix-before-building-any-api-found-while-building-this-list)).
2. `/api/v1/` (student, parent, learner) and `/api/v1/staff/` (staff) inside the existing Laravel repo.
3. **Student app:** React + TypeScript + Capacitor, Android, Google Play.
4. **Staff app:** Expo (React Native) + TypeScript, Android, distributed as an APK, covering every web admin service ([08](./08-api-catalogue.md)) plus call logs.
5. Push notifications for both apps ([09](./09-push-notifications.md)).
6. After launch: Phase 7 AI interview coach and quizzes, Phase 8 Telugu subtitles and dubbed audio.

**Out of scope**
* Online payments in either app (fees stay offline; the app shows dues and receipts only).
* iOS (Android only; the Staff app's call logs are impossible on iOS).
* Replacing the web admin: it stays live, and some areas stay web-only on purpose ([08 §7](./08-api-catalogue.md#7-web-only-on-purpose-no-api)).
* Moving off Laravel / MySQL / cPanel.
* Creating `User` rows for students or parents.
* Chat between students and staff, live classes, lip-sync dubbing.

## 5. Principles (constraints every requirement follows)

1. **The ERP is the single source of truth.** No copies of ERP tables; new tables only for new things ([01 §3](./01-erp-audit-what-we-have.md#3-prd-tables-to-skip-avoid-duplication)).
2. **Same rules as the web.** Every staff API uses the web route's exact Spatie permission. Every staff API calls the same service as its web controller. Logic is moved out of controllers (with tests on today's behaviour first) before it is exposed ([07 §2](./07-staff-app.md#the-rule-move-logic-out-of-controllers-before-exposing-it)).
3. **One API shape:** `{success, data, error, meta}` envelope, Form Requests, API Resources, cursor or page pagination ([05 §2](./05-api-auth-and-data-model.md#2-api-conventions)).
4. **Secrets only on the server:** AI keys, Firebase service account, R2 keys and content keys never ship in an app.
5. **Reuse before building:** Ridhzo's call-log and push code are copied, not rewritten ([07 §6](./07-staff-app.md#6-call-logs-students--parents), [09 §2](./09-push-notifications.md#2-how-it-works)); existing ERP services, models and jobs are reused ([01](./01-erp-audit-what-we-have.md)).
6. **Asia/Kolkata** for every date boundary, schedule and "today".

---

## 6. Functional requirements

**Priority:** P0 = needed for that phase's release; P1 = in the phase if time allows, else the next; P2 = after launch. **Phase** = student phases 1–8 or staff phases S-A to S-F ([04 §2](./04-budget-roadmap-and-decisions.md#2-implementation-roadmap-6-launch-phases--phases-78), [07 §5](./07-staff-app.md#5-roadmap-staff-track)).

### 6.1 Backend (Laravel)
| ID | Requirement | Pri | Phase | Detail |
| :--- | :--- | :---: | :---: | :--- |
| BE-01 | Close the open dashboard endpoints, delete debug routes, fix the broken attendance webhook routes, free the `/api/v1/` namespace | P0 | 0 | [08 §3](./08-api-catalogue.md#3-fix-before-building-any-api-found-while-building-this-list) |
| BE-02 | `routes/api_v1.php` and `routes/api_v1_staff.php` with the envelope, error codes, rate limits and OpenAPI annotations | P0 | 1 | [05 §2](./05-api-auth-and-data-model.md#2-api-conventions) |
| BE-03 | Student OTP login (`student_mobile` only, never `father_mobile`), 90-day token, 1-device lock | P0 | 1 | [05 §1](./05-api-auth-and-data-model.md#login-flows) |
| BE-04 | Parent OTP login via `primary_phone_hash` or `father_mobile`; `X-Student-Id` checked on every request; read-only | P0 | 1 | [05 §1](./05-api-auth-and-data-model.md#login-flows) |
| BE-05 | Staff login: password, OTP for sensitive roles, `staff` ability, device list and remote sign-out | P0 | S-A | [07 §4](./07-staff-app.md#4-security-staff-accounts-see-fees-salaries-and-personal-data), [08 §5](./08-api-catalogue.md#5-new-apis-that-dont-come-from-a-web-route) |
| BE-06 | `GET app-config`: min/latest version per app, maintenance mode, attendance threshold, staff APK URL | P0 | 1 | [05 §2](./05-api-auth-and-data-model.md#2-api-conventions) |
| BE-07 | Seed `principal`, `management`, `hod`, `placement-officer`, `alumni` roles | P0 | 1 | [01 §1](./01-erp-audit-what-we-have.md#existing-roles-databaseseedersrolesandpermissionsseederphp) |
| BE-08 | Replace the 8 hard-coded `75` attendance checks with `Setting::get('attendance_threshold', 75)` | P0 | 1 | [01 §1](./01-erp-audit-what-we-have.md#existing-student-facing-features) |
| BE-09 | Cloudflare R2 disk; private files served only through short-lived signed URLs | P0 | 1 | [02](./02-tech-stack-and-security.md) |
| BE-10 | Push foundation: FCM sender, `NotificationService::notify()`, device tokens, inbox, preferences | P0 | 1 / S-A | [09](./09-push-notifications.md) |
| BE-11 | Lookups endpoint replacing the 72 web form pages | P0 | S-A | [08 §5](./08-api-catalogue.md#5-new-apis-that-dont-come-from-a-web-route) |
| BE-12 | For each staff module S1–S13: tests on web behaviour → logic into services → web uses the service → API endpoints for every row in 08 §8 | P0 | S-A…S-F | [08 §8](./08-api-catalogue.md#8-staff-api-by-module-generated-from-the-route-table) |
| BE-13 | Student endpoints for every module in 05 §3 | P0 | 2–6 | [05 §3](./05-api-auth-and-data-model.md#3-endpoint-map-by-module) |
| BE-14 | Call log sync, matching, sibling linking, missed-call alerts, recordings, statuses | P0 | S-C | [07 §6](./07-staff-app.md#6-call-logs-students--parents) |
| BE-15 | Content key server for encrypted HLS and textbooks, watermark data, 1-device check | P0 | 5 | [02](./02-tech-stack-and-security.md) |
| BE-16 | Account deletion request flow (Play requirement) | P0 | 6 | [03 Module 10](./03-features-and-enhancements.md#module-10-administration--operations) |

### 6.2 Student app: students
| ID | Requirement | Pri | Phase | Detail |
| :--- | :--- | :---: | :---: | :--- |
| STU-01 | OTP login, 1-device lock message, sign out, force update and maintenance screens | P0 | 1 | [05 §1](./05-api-auth-and-data-model.md#login-flows) |
| STU-02 | Home: attendance %, dues, today's timetable, latest updates, readiness score (from Phase 4) | P0 | 2 | [03](./03-features-and-enhancements.md) |
| STU-03 | Profile from the ERP; change requests go to admin approval | P0 | 2 | [03 Module 1](./03-features-and-enhancements.md#module-1-student-management--digital-id) |
| STU-04 | QR digital ID from `IdCardTemplate`, available offline | P0 | 2 | [03 Module 1](./03-features-and-enhancements.md#module-1-student-management--digital-id) |
| STU-05 | Documents vault: upload 10th, Intermediate, KYC to R2; see verification status | P0 | 2 | [03 Module 1](./03-features-and-enhancements.md#module-1-student-management--digital-id) |
| STU-06 | Attendance: overall and subject-wise %, daily list, below-threshold warning | P0 | 2 | [03 Module 3](./03-features-and-enhancements.md#module-3-attendance--leave) |
| STU-07 | Fees: installments, paid history, fines, balance, PDF receipts | P0 | 2 | [03 Module 4](./03-features-and-enhancements.md#module-4-fee-management-read-only-erp-sync) |
| STU-08 | Timetable, cached offline | P0 | 2 | [06 §3](./06-quality-compliance-and-risks.md#3-non-functional-targets) |
| STU-09 | Syllabus, internal marks, faculty directory | P0 | 3 | [03 Module 2](./03-features-and-enhancements.md#module-2-academics-syllabus--faculty-daily-updates) |
| STU-10 | Faculty daily updates feed with attachments | P0 | 3 | [03 Module 2](./03-features-and-enhancements.md#module-2-academics-syllabus--faculty-daily-updates) |
| STU-11 | Mentoring: slots, booking, history, feedback | P0 | 3 | [03 Module 5](./03-features-and-enhancements.md#module-5-faculty-mentoring-system) |
| STU-12 | OJT logbook with supervisor sign-off photo | P1 | 3 | [03 Module 7](./03-features-and-enhancements.md#module-7-placement-cell-ats-resume-builder--ojt) |
| STU-13 | Placements: eligible opportunities, apply, status, offers | P0 | 4 | [03 Module 7](./03-features-and-enhancements.md#module-7-placement-cell-ats-resume-builder--ojt) |
| STU-14 | ATS resume builder: 10–15 templates, AI-polished bullets (server-side), PDF | P0 | 4 | [03 Module 7](./03-features-and-enhancements.md#module-7-placement-cell-ats-resume-builder--ojt) |
| STU-15 | Placement readiness score | P1 | 4 | [03 Module 7](./03-features-and-enhancements.md#module-7-placement-cell-ats-resume-builder--ojt) |
| STU-16 | Learning centre: courses, modules, lessons; encrypted HLS video, audio, encrypted textbook; `FLAG_SECURE`; moving watermark; resume position; sequential unlock; free first lesson; "Request / Buy" via WhatsApp | P0 | 5 | [03 Module 6](./03-features-and-enhancements.md#module-6-paid-learning-centre-udemy-style--encrypted), [02](./02-tech-stack-and-security.md) |
| STU-17 | Completion certificate with QR verification, added to the resume | P0 | 5 | [03 Module 6](./03-features-and-enhancements.md#module-6-paid-learning-centre-udemy-style--encrypted) |
| STU-18 | Alumni directory and career updates | P1 | 6 | [03 Module 8](./03-features-and-enhancements.md#module-8-alumni-network) |
| STU-19 | Notifications inbox, push, per-category settings, language (English / Telugu) | P0 | 1–2 | [09](./09-push-notifications.md) |
| STU-20 | Request account deletion | P0 | 6 | [03 Module 10](./03-features-and-enhancements.md#module-10-administration--operations) |
| STU-21 | AI quizzes from watched lessons; text mock interviews with scores | P2 | 7 | [03 Module 11](./03-features-and-enhancements.md#module-11-ai-interview-coach--subject-quizzes) |
| STU-22 | Telugu subtitles and dubbed audio switch in the player | P2 | 8 | [03 Module 12](./03-features-and-enhancements.md#module-12-telugu-subtitles--dubbed-audio) |

### 6.3 Student app: parents and online learners
| ID | Requirement | Pri | Phase | Detail |
| :--- | :--- | :---: | :---: | :--- |
| PAR-01 | Parent OTP login; child switcher when one number has several children | P0 | 2 | [05 §1](./05-api-auth-and-data-model.md#login-flows) |
| PAR-02 | Read-only profile, attendance, fees and receipts, timetable, daily updates, notifications for the selected child; no learning content, no edits | P0 | 2 | [05 §3](./05-api-auth-and-data-model.md#3-endpoint-map-by-module) |
| PAR-03 | Alerts: absent today, low attendance, fee due or overdue, emergencies (push + WhatsApp) | P0 | 2 | [09 §4](./09-push-notifications.md#4-notification-catalogue) |
| LRN-01 | Learner OTP login; only Learn and Profile tabs; same player protections as students | P0 | 5 | [05 §3](./05-api-auth-and-data-model.md#3-endpoint-map-by-module) |

### 6.4 Staff app
| ID | Requirement | Pri | Phase | Detail |
| :--- | :--- | :---: | :---: | :--- |
| STF-01 | Login, app PIN / fingerprint, 5-minute idle lock, OTP for sensitive roles, my devices | P0 | S-A | [07 §4](./07-staff-app.md#4-security-staff-accounts-see-fees-salaries-and-personal-data) |
| STF-02 | Screens shown only for the permissions in `GET staff/me` | P0 | S-A | [08 §5](./08-api-catalogue.md#5-new-apis-that-dont-come-from-a-web-route) |
| STF-03 | S1 role-based dashboard, global student search on every screen, notifications | P0 | S-A | [07 §3](./07-staff-app.md#3-module-map-all-current-web-services) |
| STF-04 | S2 faculty daily work: mark attendance, my students and mentees, leave; S14 daily updates and approvals | P0 | S-B | [07 §3](./07-staff-app.md#3-module-map-all-current-web-services) |
| STF-05 | S3 admissions and enquiries, S4 students | P0 | S-C | [08 §8](./08-api-catalogue.md#8-staff-api-by-module-generated-from-the-route-table) |
| STF-06 | S15 call logs: background sync, caller ID, missed-call alerts, note sheet, recordings, Calls screen, student Calls tab | P0 | S-C | [07 §6](./07-staff-app.md#6-call-logs-students--parents) |
| STF-07 | S7 fees and payments, with totals matching web | P0 | S-D | [08 §8](./08-api-catalogue.md#8-staff-api-by-module-generated-from-the-route-table) |
| STF-08 | S5 academics, S6 attendance admin, S8 HR and payroll | P0 | S-E | [08 §8](./08-api-catalogue.md#8-staff-api-by-module-generated-from-the-route-table) |
| STF-09 | S9 finance and assets, S10 certificates and ID cards, S11 reports, S12 placement, S13 system administration | P0 | S-F | [08 §8](./08-api-catalogue.md#8-staff-api-by-module-generated-from-the-route-table) |
| STF-10 | Excel exports and PDFs open in the phone's share sheet; salary and fee PDFs never cached | P0 | S-D…S-F | [08 §2](./08-api-catalogue.md#2-rules-for-turning-a-web-route-into-an-api) |
| STF-11 | APK install, in-app update prompt, OTA JavaScript updates | P0 | S-A | [07 §7](./07-staff-app.md#7-apk-distribution-and-updates) |
| STF-12 | Announcements to batches or the whole college (`send announcements`) | P1 | S-F | [09 §8](./09-push-notifications.md#8-apis-and-tables) |

## 7. Non-functional requirements

| ID | Area | Requirement |
| :--- | :--- | :--- |
| NFR-01 | Devices | Android 8.0 (API 26) and later; must work on a 3 GB RAM phone; tested on Xiaomi, Samsung, Oppo/Realme/Vivo and one stock Android |
| NFR-02 | Network | Works on slow 4G; every list paginates; offline read for timetable, ID, certificates, resume, last attendance and fees |
| NFR-03 | Security | Tokens in encrypted storage; no secrets in the apps; rate limits per 05 §2; `FLAG_SECURE` on content screens (student) and on salary/fee screens (staff); no sensitive data cached on disk in the Staff app |
| NFR-04 | Privacy | DPDP Act: consent at first login, purpose-limited data, deletion on request; staff call-log notice signed before install ([06 §2](./06-quality-compliance-and-risks.md#2-compliance-checklist)) |
| NFR-05 | Performance | Targets in [06 §3](./06-quality-compliance-and-risks.md#3-non-functional-targets) |
| NFR-06 | Quality | ≥ 80% coverage on new backend code; every staff endpoint has a parity test against its web route; every phase passes the device checklist ([06 §1](./06-quality-compliance-and-risks.md#1-testing-strategy)) |
| NFR-07 | Accessibility | Text scales with the phone's font size; touch targets ≥ 48 dp; colour is never the only signal (e.g. attendance below threshold also has an icon and text) |
| NFR-08 | Language | Student and parent UI in English and Telugu; staff UI in English |
| NFR-09 | Observability | Firebase Crashlytics in both apps; Laravel Pulse and `spatie/laravel-health` for the API; no request bodies logged for call sync, OTP or uploads |
| NFR-10 | Hosting | Runs on the existing cPanel server; queues on Redis/Horizon if production has it, otherwise the `database` queue with a cron worker |

## 8. Release plan

| Track | Phases | Release |
| :--- | :--- | :--- |
| **Stage 0** | Security fixes (BE-01) | Before any other work, straight to production |
| **Student app** | 1 Foundation → 2 Core → 3 Academics → 4 Placements → 5 Learning → 6 Alumni & launch (16 weeks + 2 contingency) | Play closed testing from Phase 2; staged production release in Phase 6 |
| **Staff app** | S-A → S-F (24 weeks + 2 contingency), in parallel; S-B must finish before student Phase 3 | APK to staff from S-A; each phase adds modules |
| **After launch** | Phase 7 AI practice, Phase 8 Telugu tracks | Play update |

Exit criteria for every phase: [04 §2](./04-budget-roadmap-and-decisions.md#2-implementation-roadmap-6-launch-phases--phases-78) and [07 §5](./07-staff-app.md#5-roadmap-staff-track).

## 9. Dependencies

| Dependency | Needed by | Owner |
| :--- | :--- | :--- |
| Confirm production queue (Redis/Horizon or database queue + cron) | Phase 1 | Developer + hosting |
| Cloudflare R2 account and bucket | Phase 1 | UVCHM |
| Firebase project (two Android apps) | Phase 1 / S-A | Developer |
| Google Play developer account | Phase 2 (closed testing) | UVCHM |
| WhatsApp templates approved by Meta (2 weeks lead time) | Phase 2 | UVCHM |
| APK signing key with two custodians | S-A | UVCHM |
| Access to the Ridhzo app and server source (read-only) | S-A, S-C | Developer |

## 10. Open decisions (from [04 §3](./04-budget-roadmap-and-decisions.md#3-management-decisions-required-before-kickoff))

| # | Decision | Blocks | Build default until decided |
| :--- | :--- | :--- | :--- |
| 1 | Student login method | BE-03, STU-01 | OTP (recommended) |
| 2 | Parent access | BE-04, PAR-* | Separate OTP login with child switcher (recommended) |
| 3 | Learning centre pricing | STU-16 (purchase screen copy only) | "Request / Buy" via WhatsApp, admin unlock |
| 4 | Mentoring free or paid | STU-11 | Free |
| 5 | Alumni approval | STU-18 | Manual admin approval |
| 6 | WhatsApp provider | PAR-03, OTP | Existing Meta Cloud API (`WhatsAppService`) |
| 7 | AI interview budget | STU-21 | Not built until decided |
| 8 | Telugu voice | STU-22 | Not built until decided |
| 9 | Staff call-log notice, recording retention, who can listen, OTP roles, second developer | STF-06 (recordings), BE-05 | Call sync built; recording upload off until approved |
| — | Who gets `send announcements`; quiet hours 21:00–07:00 ([09 §6](./09-push-notifications.md#6-rules)) | STF-12, BE-10 | Principal, admin, academic-coordinator; 21:00–07:00 |

## 11. Risks

Full register in [06 §5](./06-quality-compliance-and-risks.md#5-risk-register). The ones most likely to sink the project: staff app scope (risk 20), web/app logic drift on fees (19, controlled by G5 and the extraction rule), production without Redis (2), and the 16-week student timeline having no buffer.
