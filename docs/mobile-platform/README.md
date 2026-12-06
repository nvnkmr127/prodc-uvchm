# UVCHM Digital Campus Platform — Master Overview

**Project:** UVCHM Student App, Faculty Portal, Placement Cell & Alumni Platform  
**Organization:** UV College of Hotel Management (UVCHM), Nizamabad  
**Scale:** ~200–300 active students  
**Version:** 1.1 (Unified PRD + ERP Audit + Security & Budget Plan — corrected against the codebase 2026-11-27)

---

## 1. Product Vision & Core Principle
Build a unified digital campus connecting UVCHM's **existing Laravel 11 ERP** (`uvchm-college-app` on cPanel) with a **React.js + TypeScript** web portal, a **Capacitor Android Student app** on Google Play, and a **Staff app** for faculty and administration that covers every web admin service and logs calls (with recordings, on phones that record) with students and parents. The Staff app is built with Expo like the Ridhzo app and distributed as an APK rather than on Play ([07](./07-staff-app.md)).

* **Single Source of Truth:** Retain the existing Laravel ERP for student records, admissions, attendance (`ETimeOffice`), fees, courses, and roles (`spatie/laravel-permission`). Do not duplicate ERP tables or rebuild financial logic.
* **Android-First Security:** Instead of a plain browser PWA (which cannot block screenshots), wrap the React app in **Capacitor (Android)** to enforce `FLAG_SECURE`, 1-device session locks, and in-memory decryption for paid learning content. Paid content plays **only in the Android app**. These controls deter casual sharing but are not full DRM — see [Known Limitations](./02-tech-stack-and-security.md#known-limitations-state-these-to-management-before-pricing-courses).

---

## 2. Detailed Documentation Index

| Document | Contents |
| :--- | :--- |
| [01-erp-audit-what-we-have.md](./01-erp-audit-what-we-have.md) | Installed Laravel packages, existing `app/Models/` to reuse, missing tables/APIs to build, and redundant PRD tables to skip |
| [02-tech-stack-and-security.md](./02-tech-stack-and-security.md) | Locked-in stack, cPanel hosting plan, Cloudflare R2 folder structure, AES-128 HLS video, AES-256 in-memory PDFs, `FLAG_SECURE`, 1-device lock |
| [03-features-and-enhancements.md](./03-features-and-enhancements.md) | Full 10 PRD modules + Module 11 AI Interview Coach & Subject Quizzes + Module 12 Telugu Subtitles & Dubbed Audio + Udemy-style progress/certificates, 10–15 ATS resume templates, Faculty Daily Updates, OJT logbook, and compliance |
| [04-budget-roadmap-and-decisions.md](./04-budget-roadmap-and-decisions.md) | One-time build budget, ₹0–₹1,500/mo running costs (+ items not yet costed), 6-phase 16-week roadmap + post-launch Phases 7–8 (AI interviews & quizzes; Telugu subtitles & dubbing), exit criteria, and management sign-off checklist |
| [05-api-auth-and-data-model.md](./05-api-auth-and-data-model.md) | Student/parent/staff auth design (Sanctum polymorphic tokens + OTP), `/api/v1/` conventions & response envelope, endpoint map per module, new table columns |
| [07-staff-app.md](./07-staff-app.md) | Staff app for faculty + admin: one app, full rebuild of all web services, logic-extraction rule, 15-module map from the 85 admin controllers, staff security, **automatic call logs with students & parents**, APK distribution, parallel roadmap, budget |
| [08-api-catalogue.md](./08-api-catalogue.md) | **Every API the apps need**, built from the ERP's 752 routes: 508 staff endpoints by module with their web action and permission, new APIs (staff login, lookups, call logs), integrations to keep, web-only areas, and insecure/debug routes to fix first |
| [09-push-notifications.md](./09-push-notifications.md) | **Push notifications for both apps**: copy of Ridhzo's FCM sender and Expo push client, every event and who gets it, Android channels, quiet hours, preferences, push vs WhatsApp rules, endpoints, build plan |
| [10-prd.md](./10-prd.md) | **PRD**: problem, goals and metrics, users, scope, requirement IDs (BE, STU, PAR, LRN, STF, NFR) linked to the detail docs, release plan, dependencies, open decisions with build defaults |
| [11-build-plan.md](./11-build-plan.md) | **Build plan for the AI coding agent (Antigravity)**: ordered tasks from the security fixes to Phase 8, each with what to do, what it needs and when it is done. Agent rules in [`/AGENTS.md`](../../AGENTS.md), workflow `/build-task` |
| [12-web-changes.md](./12-web-changes.md) | **Web changes** needed for the apps: security fixes, changes to existing admin screens (settings, users, student profile tabs), new web admin screens (calls, learning content, announcements), public pages Play requires, server setup — each mapped to a build task |
| [06-quality-compliance-and-risks.md](./06-quality-compliance-and-risks.md) | Testing strategy & coverage gates, DPDP / Play Store / WhatsApp compliance, performance targets, operations, risk register |

---

## 3. User Roles & Permissions (Managed via `spatie/laravel-permission`)

| Role | Access Scope | Status in ERP today |
| :--- | :--- | :--- |
| **Super Admin** | Full system, roles, permissions, and app configuration | Exists (`super-admin`) |
| **Principal** | Academic overview, students, faculty, and placements | **To create** |
| **Management** | Institutional analytics, fee reports, and operations | **To create** |
| **Admin Staff** | Admissions, student records, document verification, certificates, course unlocks | Exists (`admin`, `office-staff`, `staff`, `academic-coordinator`, `counselor`) |
| **Accounts Staff** | Fee installments, receipts, fines, kit/breakage dues | Exists (`accountant`) |
| **HOD** | Department syllabus, attendance, and faculty oversight | **To create** |
| **Faculty** | Attendance entry, daily updates, mentoring slots, academic resources | Exists (`faculty`) |
| **Placement Officer** | Internships (India/Abroad), jobs, resumes, interviews, offers | **To create** (today: `placement_pin` login, no role) |
| **Student** | Personal journey, attendance, fees, learning centre, ATS resume, placements | Role exists, but the student portal logs students in by session without a `User` row |
| **Alumni** | Alumni directory, career updates, achievements, mentoring/referrals | **To create** |
| **Parent** | Read-only attendance, fees, daily updates (with multi-sibling switcher) | **Not a Spatie role** — parents live in `parent_contacts` with no `User` row; needs a separate OTP auth path |
| **Online Learner** | Paid Learning Centre only (no attendance, fees, placement) | **New** — not a college student; own `learners` table, created by admin after offline payment (Option A) |

---

## 4. Platform Modules & Enhancements Summary

| # | Module | Core PRD Scope + Agreed Enhancements |
| :--- | :--- | :--- |
| **01** | **Student Management** | Full A–Z journey synced from ERP, R2 document vault (10th/12th/KYC) with admin approval, **QR Digital ID** (`IdCardTemplate`) |
| **02** | **Academics & Syllabus** | Hotel Management programmes (Diploma, Adv. Diploma, Master Diploma, Craft Courses, Bartending), **Faculty Daily Updates** feed, practical & theory marks |
| **03** | **Attendance** | Biometric (`ETimeOffice`) + faculty entry, configurable threshold (**hard-coded 75% today**; proposed 90%), holiday-aware (`Holiday.php`) WhatsApp parent alerts |
| **04** | **Fee Management** | Read-only ERP sync for term installments, fines, balances, instant PDF receipts (`dompdf`), automated WhatsApp/FCM due reminders *(no online payment)* |
| **05** | **Faculty Mentoring** | Hospitality expert directory (Front Office, Chefs, F&B, Housekeeping, Bartending), slot booking, WhatsApp confirmation, session feedback |
| **06** | **Paid Learning Centre** | **Udemy-style** modules/lessons, progress %, sequential unlock, 1st-lesson free preview, **Audio courses**, **Encrypted Video (AES-128 HLS)**, **Encrypted Textbooks (no PDF download/share)**, `FLAG_SECURE`, offline admin unlock, **Auto Completion Certificate** (`CertificateTemplate` + QR verify) |
| **07** | **Placement Cell** | Extends existing Placement Portal, India & abroad internships/jobs, **Placement Readiness Score**, **10–15 ATS Resume Templates** (`dompdf` + **OpenRouter Free AI**), **AI Mock Interviewer**, **6-month OJT Logbook**, offer tracking |
| **08** | **Alumni Network** | Extends existing `AlumniController` + `students.current_employer`, batch/employer/country directory, career journeys, achievements, testimonials, and referral support |
| **09** | **Communication** | **WhatsApp** (templates for critical/parent alerts — Meta Cloud API today, Watxio proposed) + **FCM** (free push in both apps: attendance, fees, classes, approvals, missed calls — full list in [09](./09-push-notifications.md)) |
| **10** | **Admin & Ops** | Management analytics, uniform/chef-kit tracking, offline-first caching, `/api/v1/app-config` force-update, Play Store account-deletion flow, automated R2 DB backups (`spatie/laravel-backup`) |
| **11** | **AI Interview Coach & Quizzes** *(Phase 7)* | Quizzes built only from lessons the student has watched, AI mock interviews mixing role questions with subject questions, faculty-approved question bank from **Whisper** lesson transcripts, rubric scores feeding the Readiness Score |
| **12** | **Telugu Subtitles & Dubbed Audio** *(Phase 8)* | English videos get Telugu subtitles and a switchable Telugu voice track (OTT-style multi-audio HLS, no lip-sync), faculty-checked AI translation, stock AI voice or consented faculty voice clone |

---

## 5. Locked-In Tech Stack

| Layer | Technology |
| :--- | :--- |
| **Frontend & Mobile** | **React.js + TypeScript + Tailwind CSS** (TanStack Query, React Router, Axios, Zod) + **Capacitor (Android Play Store)** for the Student app; **Expo / React Native (APK)** for the Staff app, reusing the Ridhzo app's call-log module |
| **Backend** | **Existing Laravel 11 (`uvchm-college-app`) on cPanel** (`Sanctum`, `/api/v1/`, `dompdf`, Redis + Horizon queue as currently configured — `database` queue + Cron only if production lacks Redis) |
| **Storage & Media** | **Cloudflare R2** (needs `league/flysystem-aws-s3-v3` installed; Private buckets, AES-128 HLS video, AES-256 in-memory PDFs, audio, resumes, certificates, DB backups) |
| **AI** | **OpenRouter** called server-side from Laravel (free models; a capped paid model for live interviews in Phase 7) + **Whisper** lesson transcripts; Telugu dubbing via Demucs + Telugu text-to-speech (Phase 8) |
| **Notifications** | **WhatsApp** (existing Meta Cloud API via `WhatsAppService`, or Watxio — Decision #6) + **Firebase Cloud Messaging (FCM)** (Android Push) |

---

## 6. Budget, Timeline & Next Steps

* **One-Time Build Cost:** **₹2.8L – ₹4.8L** ($3,300 – $5,700) over **12–16 weeks** *(reduced by ₹60k–₹1L if your existing Laravel developer builds the `/api/v1/` APIs)* + **$25 (~₹2,100)** one-time Google Play Console fee.
* **Monthly Running Cost (200–300 students):** **₹0 – ₹1,500/mo extra** (existing cPanel + existing Meta WhatsApp charges; Cloudflare R2 10 GB free / ₹1.25/GB after; OpenRouter Free; FCM Free). *A switch to Watxio would add its plan cost, not yet included.* *Phase 7 AI interviews add ≈ ₹500–₹1,000/mo under a hard cap, and ₹50k–₹90k one-time. Phase 8 Telugu dubbing adds ₹40k–₹70k one-time, plus ≈ ₹10–500 per hour of video dubbed (estimates).*
* **Staff App (separate track, in parallel):** **₹4.8L – ₹8.5L** over ~26 weeks (estimate, includes call logs built on Ridhzo's call-sync design), ₹0 extra monthly — see [07](./07-staff-app.md#8-budget-estimates).
* **Immediate Next Steps:**
  1. Confirm the **Management Decisions** (6 before kickoff, #9 before the staff track starts, #7–#8 before Phases 7–8) in [04-budget-roadmap-and-decisions.md](./04-budget-roadmap-and-decisions.md#3-management-decisions-required-before-kickoff).
  2. Verify production has **PHP 8.2+**, **Cron**, and a working queue: the code is configured for `QUEUE_CONNECTION=redis` + Horizon — confirm Redis exists on the host, or switch to `database`.
  3. Submit **Meta WhatsApp templates** for approval 2 weeks prior to Phase 2 launch.
  4. Agree the API contract in [05](./05-api-auth-and-data-model.md) so frontend and backend can work in parallel.
  5. Begin **Phase 1**: Laravel `/api/v1/` Sanctum endpoints, R2 setup, and React + Capacitor shell.
