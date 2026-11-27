# UVCHM Digital Campus Platform — Master Overview

**Project:** UVCHM Student App, Faculty Portal, Placement Cell & Alumni Platform  
**Organization:** UV College of Hotel Management (UVCHM), Nizamabad  
**Scale:** ~200–300 active students  
**Version:** 1.1 (Unified PRD + ERP Audit + Security & Budget Plan — corrected against the codebase 2026-11-27)

---

## 1. Product Vision & Core Principle
Build a unified digital campus connecting UVCHM's **existing Laravel 11 ERP** (`uvchm-college-app` on cPanel) with a **React.js + TypeScript** web portal and **Capacitor Android** mobile app (Google Play).

* **Single Source of Truth:** Retain the existing Laravel ERP for student records, admissions, attendance (`ETimeOffice`), fees, courses, and roles (`spatie/laravel-permission`). Do not duplicate ERP tables or rebuild financial logic.
* **Android-First Security:** Instead of a plain browser PWA (which cannot block screenshots), wrap the React app in **Capacitor (Android)** to enforce `FLAG_SECURE`, 1-device session locks, and in-memory decryption for paid learning content. Paid content plays **only in the Android app**. These controls deter casual sharing but are not full DRM — see [Known Limitations](./02-tech-stack-and-security.md#known-limitations-state-these-to-management-before-pricing-courses).

---

## 2. Detailed Documentation Index

| Document | Contents |
| :--- | :--- |
| [01-erp-audit-what-we-have.md](./01-erp-audit-what-we-have.md) | Installed Laravel packages, existing `app/Models/` to reuse, missing tables/APIs to build, and redundant PRD tables to skip |
| [02-tech-stack-and-security.md](./02-tech-stack-and-security.md) | Locked-in stack, cPanel hosting plan, Cloudflare R2 folder structure, AES-128 HLS video, AES-256 in-memory PDFs, `FLAG_SECURE`, 1-device lock |
| [03-features-and-enhancements.md](./03-features-and-enhancements.md) | Full 10 PRD modules + Udemy-style progress/certificates, 10–15 ATS resume templates, Faculty Daily Updates, OJT logbook, and compliance |
| [04-budget-roadmap-and-decisions.md](./04-budget-roadmap-and-decisions.md) | One-time build budget, ₹0–₹1,500/mo running costs (+ items not yet costed), 6-phase 16-week roadmap with exit criteria, and management sign-off checklist |
| [05-api-auth-and-data-model.md](./05-api-auth-and-data-model.md) | Student/parent/staff auth design (Sanctum polymorphic tokens + OTP), `/api/v1/` conventions & response envelope, endpoint map per module, new table columns |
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
| **09** | **Communication** | **WhatsApp** (templates for critical/parent alerts — Meta Cloud API today, Watxio proposed) + **FCM** (free Android push for daily updates & learning nudges) |
| **10** | **Admin & Ops** | Management analytics, uniform/chef-kit tracking, offline-first caching, `/api/v1/app-config` force-update, Play Store account-deletion flow, automated R2 DB backups (`spatie/laravel-backup`) |

---

## 5. Locked-In Tech Stack

| Layer | Technology |
| :--- | :--- |
| **Frontend & Mobile** | **React.js + TypeScript + Tailwind CSS** (TanStack Query, React Router, Axios, Zod) + **Capacitor (Android Play Store)** |
| **Backend** | **Existing Laravel 11 (`uvchm-college-app`) on cPanel** (`Sanctum`, `/api/v1/`, `dompdf`, Redis + Horizon queue as currently configured — `database` queue + Cron only if production lacks Redis) |
| **Storage & Media** | **Cloudflare R2** (needs `league/flysystem-aws-s3-v3` installed; Private buckets, AES-128 HLS video, AES-256 in-memory PDFs, audio, resumes, certificates, DB backups) |
| **AI** | **OpenRouter (Free Tier)** called server-side from Laravel |
| **Notifications** | **WhatsApp** (existing Meta Cloud API via `WhatsAppService`, or Watxio — Decision #6) + **Firebase Cloud Messaging (FCM)** (Android Push) |

---

## 6. Budget, Timeline & Next Steps

* **One-Time Build Cost:** **₹2.8L – ₹4.8L** ($3,300 – $5,700) over **12–16 weeks** *(reduced by ₹60k–₹1L if your existing Laravel developer builds the `/api/v1/` APIs)* + **$25 (~₹2,100)** one-time Google Play Console fee.
* **Monthly Running Cost (200–300 students):** **₹0 – ₹1,500/mo extra** (existing cPanel + existing Meta WhatsApp charges; Cloudflare R2 10 GB free / ₹1.25/GB after; OpenRouter Free; FCM Free). *A switch to Watxio would add its plan cost, not yet included.*
* **Immediate Next Steps:**
  1. Confirm the **6 Management Decisions** in [04-budget-roadmap-and-decisions.md](./04-budget-roadmap-and-decisions.md#3-management-decisions-required-before-kickoff).
  2. Verify production has **PHP 8.2+**, **Cron**, and a working queue: the code is configured for `QUEUE_CONNECTION=redis` + Horizon — confirm Redis exists on the host, or switch to `database`.
  3. Submit **Meta WhatsApp templates** for approval 2 weeks prior to Phase 2 launch.
  4. Agree the API contract in [05](./05-api-auth-and-data-model.md) so frontend and backend can work in parallel.
  5. Begin **Phase 1**: Laravel `/api/v1/` Sanctum endpoints, R2 setup, and React + Capacitor shell.
