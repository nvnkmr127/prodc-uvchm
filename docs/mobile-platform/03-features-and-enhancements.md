# 03. Features, Enhancements & Missing Gaps

Combines the **10 PRD Modules** with UVCHM's **custom requirements** and **hospitality-specific enhancements**.

---

## 1. Core PRD Modules + Required Enhancements

### Module 1: Student Management & Digital ID
* Full A–Z student profile synced from ERP (no duplicate student IDs).
* Document uploads (10th, Intermediate, KYC) to **Cloudflare R2** with Admin verification workflow.
* **Enhancement — QR Digital ID:** Render existing `IdCardTemplate` in-app with a scannable QR code for campus events, lab/kitchen entry, and placement drive check-in.

### Module 2: Academics, Syllabus & Faculty Daily Updates
* Course/term/subject syllabus for all UVCHM programmes (Diploma, Advanced Diploma, Master Diploma, Craft Courses, Bartending & Mixology).
* **Enhancement — Faculty Daily Updates:** Dedicated batch/subject daily feed where faculty post class summaries, homework, recipes, and R2 PDFs, triggering **FCM Push** + optional **WhatsApp** alerts.
* **Enhancement — Practical & Internal Marks:** Display theory vs. practical internal assessment scores alongside syllabus progress.

### Module 3: Attendance & Leave
* Synced with biometric (`ETimeOffice`) + faculty theory/practical entry.
* Configurable shortage threshold, managed by Admin. **Today the ERP hard-codes 75%** in ~8 places (see [01](./01-erp-audit-what-we-have.md)); these must be moved to one setting first. Management's proposed target is **90%**.
* **Enhancement — Smart Holiday-Aware Alerts:** Cross-check `Holiday.php` before firing automated 11:00 AM WhatsApp absent alerts to parents.

### Module 4: Fee Management (Read-Only ERP Sync)
* Term-wise installments, paid history, late fines, outstanding balance, and instant PDF receipts (`dompdf`).
* Automated **WhatsApp + FCM** reminders (extends the existing `PaymentReminder` + `WhatsAppService` flow) 3 days before due date and on overdue.
* **Parent Edge Case:** If one parent phone number has multiple siblings at UVCHM, provide a **"Switch Student"** selector after OTP login. Parent phones already live in `parent_contacts` (and `students.father_mobile`); parents have no `User` account, so this needs its own OTP auth path.

### Module 5: Faculty Mentoring System
* Directory of hospitality experts (Front Office, Executive Chefs, Housekeeping, F&B, Bartending, Communication) with industry background.
* Slot availability, 1-click booking, WhatsApp confirmation, session history, and feedback.

### Module 6: Paid Learning Centre (Udemy-Style + Encrypted)
* **Content Types:** Encrypted Video lessons, Audio courses, and Encrypted Digital Textbooks (no PDF download/share).
* **Udemy UX:** Course → Modules → Lessons, resume-where-you-left-off (`watched_seconds`), % progress bar, sequential lesson unlock, 1st-lesson free preview, lesson Q&A & bookmarks.
* **Offline Purchase Flow (No Online Payment):** Student taps *"Request / Buy Course"* → opens a pre-filled **WhatsApp** message → pays at counter/UPI-QR → Admin toggles **Unlock** in Laravel (supports course bundles, coupon codes, and expiry reminders).
* **Online Learners — Option A (agreed):** People who aren't UVCHM students can buy individual courses. They find a course on a public web catalog and enquire on WhatsApp, then pay by UPI. Admin creates a learner account (name, mobile, email) and unlocks the course. The learner logs in with mobile + OTP and sees only the Learn and Profile tabs. The player, watermark and 1-device lock are the same as for students. The certificate reads "Online course completion", not a college certificate. Learners never appear in attendance, fee, placement or college reports. Self sign-up with online payment (Option B) is deferred until demand is proven and Play billing rules are confirmed.
* **Auto Completion Certificate:** At 100% completion, Laravel generates a PDF using existing `CertificateTemplate` + `dompdf`, stores it in R2, adds a public QR verification link (`/verify/{code}`), and auto-adds the course to the student's Resume Builder.

### Module 7: Placement Cell, ATS Resume Builder & OJT
* **Already exists:** a staff Placement Portal (`/placement-portal`, PIN login) and `students.placement_status` / `placed_at` / `placement_designation`. Build opportunities/applications on top of these.
* **Automated ATS Resume Builder (10–15 Free Templates):**
  * Auto-fills student profile, attendance %, completed courses, certificates, and internships from ERP.
  * **OpenRouter (Free AI)** rewrites bullet points and career summary once and saves to DB.
  * Renders 10–15 clean, single-column ATS Blade templates via `dompdf` → saves PDF to R2.
* **Enhancement — Placement Readiness Score:** Home-screen % gauge combining Attendance + Fee Clearance + Completed Courses + Resume Completeness.
* **Enhancement — AI Mock Interviewer:** Text-based hospitality interview practice powered by OpenRouter Free.
* **Enhancement — 6-Month Industrial Training (OJT) Logbook:** Daily/weekly hotel training logs + supervisor sign-off photo upload (R2) → auto-feeds into Placements & Resume.
* **Eligibility-Filtered Drives:** Notify only eligible students (e.g., attendance ≥ threshold, zero dues) when Indian or international hotel/cruise opportunities open.

### Module 8: Alumni Network
* Alumni directory (by batch, hotel/employer, city, country), career milestones, testimonials, and alumni mentoring/job referrals.
* **Already exists:** admin `AlumniController` and `students.current_employer` / `job_title`. Extend these instead of creating a separate alumni profile table.

### Module 9: Communication (WhatsApp + FCM)
* **WhatsApp:** Critical/parent alerts (absent, fee due, mentoring booking, placement interview, admission welcome). The ERP currently sends through the **Meta WhatsApp Cloud API** (`WhatsAppService`); switching to **Watxio** is an open management decision. Either way, requires **Meta template pre-approval 2 weeks before launch**.
* **FCM (Free Push):** Daily updates, new video/audio lessons, timetable changes, course progress nudges.

### Module 10: Administration & Operations
* Management analytics (strength, below-threshold attendance list, fee collection, placement conversion, course unlocks, alumni map).
* **Enhancement — Uniform, Chef Kit & Breakage Tracking:** Track issued kits and lab breakage dues synced with Accounts.
* **Enhancement — Offline-First Cache:** Cache Timetable, Digital ID, Certificates, and Resumes locally on the phone for zero-network areas.
* **Play Store & Ops Essentials:** In-app *"Request Account Deletion"* flow (Google Play requirement) + `/api/v1/app-config` force-update/maintenance endpoint.
