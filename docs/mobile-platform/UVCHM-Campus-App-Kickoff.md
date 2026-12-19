# UVCHM Campus App — Design & Tech Kickoff

> **Dec 8, 2026** · @Naveen Kumar · **v2.0** (supersedes Nov 27 kickoff)

**Two Android apps** and a web portal on top of the existing Laravel 11 ERP, for ~200–300 students, their parents, faculty and all administration staff. The **Student app** (React + Capacitor) covers students, parents, alumni and online learners. The **Staff app** (Expo / React Native) covers faculty and every admin role, rebuilt from the 85 web admin controllers. Design should run one phase ahead of development, starting with login, the student home screen, attendance, fees (Phase 1–2) and the staff dashboard (S-A).

---

## Meeting goals

Leave this session with an agreed screen list, design system foundation and handoff format, so design can start Phase 1 screens next week.

| # | Agree on | Owner | Output |
| :--- | :--- | :--- | :--- |
| 1 | Screen inventory and priority for Phase 1–2 (student) and S-A (staff) | Design + Product | Signed-off list (section below) |
| 2 | Navigation per role (student, parent, faculty, admin) | Design | Figma IA page |
| 3 | Design tokens → Tailwind config mapping | Design + Frontend | Token naming sheet |
| 4 | Component list and states (loading, empty, error, offline) | Design + Frontend | Figma component page |
| 5 | Handoff format (Dev Mode, naming, Zod field rules) | Frontend | Handoff checklist |
| 6 | Which screens are secure (no screenshots) and Android-only | Tech | Flag on every frame |
| 7 | Open management decisions that block design | Product | Owners + dates |

---

## Product at a glance

| Item | Value |
| :--- | :--- |
| **Users** | ~200–300 active students, their parents, faculty, office staff, counsellors, accountants, principals, HODs, placement officers, alumni, online learners |
| **Apps** | **Student app** (Android + web portal, same React codebase) and **Staff app** (Android APK only, not on Play) |
| **Student app tech** | Vite + React + TypeScript + Tailwind CSS + Capacitor; React Router, TanStack Query, React Hook Form + Zod |
| **Staff app tech** | Expo (React Native) + TypeScript, TanStack Query, React Hook Form + Zod; native call-log module copied from Ridhzo app |
| **Shared code** | `packages/api-client` (typed fetch), `packages/schemas` (Zod). UI components are NOT shared between the two apps |
| **Backend** | Existing Laravel 11 on cPanel; `/api/v1/` (student) and `/api/v1/staff/` (staff); Sanctum tokens; `{success, data, error, meta}` envelope |
| **Platforms** | Android app (primary), web portal (same React code). No iOS (staff call logs are impossible on iOS) |
| **Programmes** | Diploma, Advanced Diploma, Master Diploma, Craft Courses, Bartending & Mixology |
| **Modules** | 10 student + 15 staff: Student & Digital ID, Academics & Daily Updates, Attendance, Fees, Mentoring, Paid Learning Centre, Placement & Resume & OJT, Alumni, Communication, Admin & Ops, plus Dashboard & Search, Admissions & Enquiries, HR & Payroll, Finance & Assets, Call Logs |
| **Already in the ERP** | Student portal (attendance, fees, profile requests), placement portal, alumni list, parent contacts, WhatsApp payment reminders, ID card and certificate templates, 85 admin controllers (~33,000 lines), 29 services |
| **Payments** | None in-app. Courses are unlocked by admin after payment at the counter or by UPI QR |
| **Languages** | Student and parent UI: English + Telugu. Staff UI: English only |
| **Storage** | Cloudflare R2 (10 GB free, ₹0 egress) for videos, PDFs, documents |
| **Push** | Firebase Cloud Messaging (free, unlimited Android push) |
| **WhatsApp** | Meta Cloud API (existing) or Watxio (Decision #6) |
| **AI** | OpenRouter (free tier for resume polish, question generation; paid for live interviews Phase 7) |

Full background: `docs/mobile-platform/` in the ERP repo (README and docs 01–12).

---

## Roles and navigation

**Two apps, seven role groups.** The Student app serves students, parents, alumni and online learners. The Staff app serves faculty and all admin roles — their Spatie permissions decide which screens they see.

| Role | App | Login method | Bottom tabs (proposal) | Notes |
| :--- | :--- | :--- | :--- | :--- |
| **Student** | Student (Android + web) | Enrollment no. + mobile → OTP | Home · Academics · Learn · Placement · Profile | Home = attendance %, fee due, today's timetable, daily updates, readiness score |
| **Parent** | Student (Android + web) | Mobile → OTP; child switcher | Home · Attendance · Fees · Updates | Read-only. Student switcher in the header when one phone has siblings |
| **Alumni** | Student (Android + web) | Same as student (`alumni` ability) | Directory · Profile · Referrals | Same login as student after graduation |
| **Online learner** | Student (Android + web lessons) | Mobile → OTP | Learn · Profile | Not a college student. Account created by admin after payment |
| **Faculty** | Staff (Android APK) | Email + password → app PIN / fingerprint | Today · Attendance · Updates · Mentoring · More | Post daily updates, mark attendance, manage mentoring, call parents |
| **Office staff / Counsellor** | Staff (Android APK) | Email + password → PIN / fingerprint | Dashboard · Enquiries · Students · More | Admissions, follow-up calls, student records, certificates |
| **Accountant** | Staff (Android APK) | Email + password + OTP → PIN | Dashboard · Payments · Expenses · More | Payments, receipts, reminders, expenses. OTP required (sensitive role) |
| **Principal / Management / HOD** | Staff (Android APK) | Email + password (+ OTP where sensitive) → PIN | Dashboard · Reports · Approvals · More | Dashboards, approvals, reports, call oversight |
| **Super-admin** | Staff (Android APK) + web | Email + password + OTP → PIN | Full menu | Users, roles, settings, system health |
| **Placement officer** | Web only | Existing placement portal | — | Desktop layout only; + new Opportunities and Applications pages |

**Staff app distribution:** APK given directly to staff, NOT on Google Play. This allows reading the phone's call history and recordings, which Play does not allow.

Design question: should Learn be a tab for students who have bought no course, or appear only after a first unlock?

---

## Screen inventory

About **55+ screens** across six student phases and six staff phases. Design should finish each phase's screens before development of that phase starts. "Secure" means the screen blocks screenshots and recording on Android.

### Student App Screens

| Phase | Screen | Role | Secure | Notes |
| :--- | :--- | :--- | :---: | :--- |
| 1 | Splash, force-update, maintenance | All | – | Driven by app-config |
| 1 | Login: enrollment no. + mobile → OTP | Student | – | 6-digit OTP, resend timer, attempt limit |
| 1 | Login: mobile → OTP → student switcher | Parent | – | Switcher only if siblings |
| 1 | "Logged in on another device" | Student | – | Explains 1-device lock, request reset |
| 1 | Privacy notice + consent | All | – | DPDP Act; parent consent for under-18s |
| 2 | Student Home dashboard | Student | – | Cards: attendance, fees, timetable, updates, readiness |
| 2 | Profile + update request | Student | – | Reuses ERP update-request flow |
| 2 | QR Digital ID | Student | – | Works offline, brightness boost |
| 2 | Documents vault: list, upload, status | Student | – | Pending / approved / rejected |
| 2 | Attendance: summary, month calendar, leave apply | Student, Parent | – | Threshold line on summary (configurable, not hard-coded) |
| 2 | Fees: summary, installments, payments, receipt PDF | Student, Parent | – | Overdue state; no "Pay now" button |
| 2 | Notifications inbox | All | – | Per-category settings, language (English / Telugu) |
| 2 | Parent Home | Parent | – | Student switcher in header |
| 2 | Timetable (week) | Student | – | Offline cached |
| 3 | Syllabus, internal marks, faculty directory | Student | – | |
| 3 | Daily updates feed + detail | Student, Parent | – | Attachments |
| 3 | Mentor directory, slots, booking, feedback | Student | – | |
| 3 | OJT logbook: list, add entry, sign-off photo | Student | – | |
| 4 | Opportunities list + detail + apply | Student | – | Eligibility reason when blocked |
| 4 | Applications + offer status | Student | – | |
| 4 | Placement readiness score | Student | – | Gauge + what to improve |
| 4 | Resume builder: profile form, AI polish, template picker (10–15), preview | Student | – | AI-unavailable fallback state |
| 4 | Mock interview chat | Student | – | Text only |
| 5 | Course catalog + course detail | Student | – | Locked / requested / unlocked / expired states |
| 5 | "Request course" → WhatsApp handoff | Student | – | Explains offline payment |
| 5 | Video lesson player | Student | **Yes** | Moving watermark, speed, resume position |
| 5 | Audio lesson player | Student | **Yes** | Lock-screen controls |
| 5 | Textbook reader | Student | **Yes** | No save/share/print, watermark |
| 5 | Course progress + certificate | Student | – | Certificate QR verify page (public web) |
| 5 | Public course catalog + detail + free preview (no login) | Online learner (web) | – | "Enquire on WhatsApp" button |
| 5 | Learner login (mobile → OTP) + learner home | Online learner | – | Only Learn and Profile tabs |
| 6 | Alumni directory, profile, achievements | Alumni | – | Filters: batch, employer, country |
| 6 | Delete account request | All | – | Google Play requirement |
| All | Global states: loading, empty, error, offline, no permission | All | – | One pattern each, reused everywhere |

### Staff App Screens

| Phase | Screen | Role | Notes |
| :--- | :--- | :--- | :--- |
| S-A | Login: email + password | All staff | PIN/fingerprint setup after first login |
| S-A | OTP verification | Sensitive roles | Finance, HR, users, permissions, settings |
| S-A | PIN / fingerprint lock | All staff | 5-minute idle lock |
| S-A | Role-based dashboard | All staff | Widgets per role (WidgetService) |
| S-A | Global student search | All staff | Available on every screen |
| S-A | Notifications inbox | All staff | Push via FCM |
| S-A | My devices | All staff | List devices, sign out remotely |
| S-B | Mark attendance (tick list) | Faculty | Fast tick list, works offline and syncs |
| S-B | My students and mentees | Faculty | Notes, escalation |
| S-B | Leave management | Faculty | Apply and approve |
| S-B | Post daily update | Faculty | Batch/subject picker, attachments, push to students |
| S-B | Approvals inbox | Approvers | Leave, profile changes, documents |
| S-C | Admissions & enquiries | Office staff | Tap-to-call, WhatsApp leads, follow-up reminders |
| S-C | Student management | Admin | Profile tabs: details, fees, attendance, documents |
| S-C | Call logs: sync, caller ID, note sheet | All staff | Auto-capture, recordings, Calls tab on student profile |
| S-D | Fees & payments | Accountant | Record payment → receipt PDF → WhatsApp share |
| S-D | Payment reminders | Accountant | Batch and individual reminders |
| S-E | Academics management | Admin | Timetable, courses, subjects, batches |
| S-E | Attendance admin | Admin | Settings, reports, imports |
| S-E | HR & payroll | HR | Payslip run, staff records, salary components |
| S-F | Finance & assets | Finance | Expenses, asset tracking, reports |
| S-F | Certificates & ID cards | Admin | Generate, preview, share PDFs |
| S-F | Reports & analytics | Management | Filter → summary → list → Excel export |
| S-F | Placement admin | Placement officer | Opportunities, applications, tracking |
| S-F | System administration | Super-admin | Users, roles, settings, system health |
| S-F | Announcements | Admin | Compose, audience, schedule, push stats |

### Web Admin New Pages

| Phase | Screen | Notes |
| :--- | :--- | :--- |
| 1 | Staff phones panel (Users page) | Devices, sign out, call-sync status |
| 1 | Staff APK download page | Current version, download, install steps |
| 2 | Student App tab (admin/students) | Phone, last login, device reset, parent accounts |
| 2 | Privacy policy page (`/privacy`) | DPDP Act content |
| 2 | Delete account page (`/delete-account`) | Mobile + OTP → deletion request |
| 5 | Learning content admin | Courses → modules → lessons, upload, packaging |
| 5 | Admin: course unlock, learner accounts, device reset | Payment reference required |
| S-C | Calls page, student Calls tab | Ridhzo layout |
| 6 | Management analytics | Principal, management |

---

## Key user flows

These flows carry the most risk; prototype them in Figma before the rest.

### Student OTP login and device lock

1. Student enters enrollment number and mobile number.
2. Receives a 6-digit OTP on WhatsApp (SMS fallback if WhatsApp fails).
3. OTP is valid 5 minutes, 5 attempts, with a resend timer.
4. If the device is new, the old phone is signed out automatically (1 device change per 30 days self-service; more needs admin reset).
5. Token lasts 90 days.

Error states needed: wrong OTP, expired OTP, unknown number, too many attempts, already logged in on another device.

### Parent with two children

1. Parent enters mobile number and receives an OTP on WhatsApp.
2. After verifying, sees a "Choose student" list (name, course, photo).
3. Lands on Parent Home for that child; the header shows the child's name with a switch control.
4. Switching reloads every tab for the other child; nothing from the first child stays on screen.
5. Parent access is entirely read-only; no edit endpoints return 403.

### Staff login and security

1. Staff enters email + password.
2. If the role has `manage financials`, `manage hr`, `manage users`, `manage permissions` or `manage settings` → WhatsApp/SMS OTP step.
3. Sets up a 6-digit app PIN or fingerprint on first login.
4. App locks after 5 minutes idle; PIN/fingerprint to unlock.
5. Staff can use more than one device (unlike students), but each device is listed and admin can sign out any device remotely.
6. Sensitive actions (payment edits, salary changes, role changes) ask for PIN again.

### Course purchase (no online payment)

1. Student opens a locked course and plays the free first lesson.
2. Taps "Request course"; the app opens WhatsApp with a pre-filled message to the office.
3. Course card shows "Requested — pay at office or UPI QR".
4. Admin unlocks it in the ERP; the student gets a push notification and the course shows "Unlocked" with an expiry date.

### Lesson playback

1. Student opens an unlocked lesson; the app checks the device is the active one.
2. Player starts where they left off, with a moving watermark (name, ERP ID, phone).
3. Next lesson unlocks only when the current one is complete.
4. At 100% the certificate appears and is added to the resume automatically.

### Resume builder

1. Profile fields arrive pre-filled from the ERP (course, attendance, certificates, OJT).
2. Student taps "Polish with AI" once; if AI is unavailable, the flow continues with their own text.
3. Student picks one of 10–15 templates, previews, and downloads the PDF.

### Faculty daily update

1. Faculty picks batch and subject, writes a summary, attaches files.
2. Publishing sends a push to students (and optionally WhatsApp to parents).
3. Faculty sees read counts per post.

### Staff call logs (new — copied from Ridhzo)

1. Staff installs the app and signs the call-log notice (one-time, before first sync).
2. Phone calls to students and parents are automatically captured from the call history.
3. After each call, a note sheet appears: add notes, outcome, next follow-up date.
4. If the phone records calls, recordings are uploaded and playable via signed URL.
5. Calls appear on the student's profile (web and app), with matching to student/parent contacts.
6. Faculty see their own calls; managers see team calls; `listen call recordings` permission required for playback.

### Online learners (Option A)

1. The learner finds a course on the public web catalog and taps "Enquire on WhatsApp".
2. They pay by UPI; admin creates a learner account (name, mobile, email) in the ERP and unlocks the course.
3. They get a WhatsApp message with the app link and log in with mobile + OTP.
4. The app shows only Learn and Profile tabs, with the same player, watermark and one-device lock as students.
5. On completion they get an "Online course completion" certificate, worded differently from college certificates.

**For design:** a public catalog page (no login) with course detail and free preview; a learner home that is just their courses; a learner certificate template; no attendance, fees or placement anywhere in the learner app.

**For tech:** learners live in their own `learners` table, never in the ERP `students` table, so they stay out of attendance, fee and college reports.

**Check before launch:** Google Play billing rules for selling digital courses outside Play billing, and GST invoicing for each sale.

---

## Design rules from tech constraints

Each of these changes what a screen can show, so designers should apply them from the first frame.

| Constraint | Design impact |
| :--- | :--- |
| Secure screens block screenshots and recording (Android) | No "share" or "save" actions on video, audio and textbook screens. Show a moving watermark. The recent-apps preview is blank, so don't put key info on those screens only |
| Paid content plays only in the Android app | Web shows course catalog and free preview; locked lessons on web say "Open in the app" |
| One active device per student | Design the "Logged in on another device" screen and a self-service device change (1 per 30 days) |
| Staff can use multiple devices | Staff app lists devices; admin can sign out any. No device lock screen for staff |
| Offline cache | Timetable, Digital ID, certificates, resume and last-synced attendance/fees must render with no network, with a "Last updated 10:42 AM" label. Staff: timetable, attendance lists and today's dashboard cached; fee/salary data never cached |
| No online payment | Never show a "Pay now" button. Fees show balance and receipt only |
| AI is free-tier and can fail | Every AI action needs a fallback state that lets the user continue |
| Force update | A blocking "Update required" screen with a Play Store button (student) or APK download link (staff) |
| Low-end Android phones, 4G | Keep the home screen light: no auto-playing video, compressed images, skeleton loaders |
| Accessibility | Font scaling to 200% without clipping, 48 dp touch targets, 4.5:1 text contrast, labels for TalkBack; colour is never the only signal (e.g. attendance below threshold also has an icon and text) |
| Attendance threshold is configurable (75% today, 90% proposed) | Show the threshold as a value, not baked into copy or illustrations |
| Staff app screenshots not blocked by default | Staff need to share screens. Optional `FLAG_SECURE` only on payslip and salary screens |
| Staff sensitive actions | Payment edits, salary changes, role changes ask for PIN re-entry |
| DPDP Act compliance | Privacy notice at first login; parent consent for under-18s; purpose-limited data; account deletion on request |

---

## Design system and handoff contract

Figma variables map one-to-one to Tailwind theme keys (student app) and React Native style tokens (staff app), so frontend can copy tokens instead of eyeballing values.

### Tokens (Figma variable → Tailwind key)

| Group | Figma naming | Tailwind / RN | Notes |
| :--- | :--- | :--- | :--- |
| Colour | `color/primary/600`, `color/surface/default`, `color/text/muted` | `colors.primary.600`, `colors.surface`, `colors.muted` | Light and dark modes as Figma modes |
| Status colour | `color/status/success` · `warning` · `danger` · `info` | `colors.success` etc. | Attendance below threshold = warning, fee overdue = danger |
| Type | `type/heading-lg`, `type/body`, `type/caption` | `fontSize` + `lineHeight` pairs | One font family with Devanagari/Telugu support for later |
| Spacing | 4px scale: `space/1` = 4, `space/4` = 16 | Tailwind default scale | No off-scale values |
| Radius, shadow | `radius/sm` · `md` · `lg`, `elevation/1` · `2` | `borderRadius`, `boxShadow` | |

### Components to design first

**Shared patterns:** app bar with student switcher (student app) / role-based header (staff app), bottom tab bar, stat card, list row, status chip, OTP input, form field (label, hint, error), primary/secondary/text buttons, empty state, error state, offline banner, skeleton loader, bottom sheet, toast, PDF/receipt preview, video player chrome with watermark.

**Staff app only:** call note sheet, approval card, PIN entry, search overlay, attendance tick-list row.

### Every screen in handoff includes

- [ ] Loading, empty, error, offline and no-permission states
- [ ] Field rules beside each input (required, length, format) so frontend can write the matching Zod schema
- [ ] Copy final, not lorem ipsum; dates in DD MMM YYYY, money as ₹1,23,456
- [ ] Secure-screen flag and Android-only flag where they apply
- [ ] Frame names `Phase/Module/Screen/State` (e.g., `P2/Fees/Summary/Overdue`, `SA/Login/OTP`)
- [ ] Ready-for-dev status set in Dev Mode

---

## Tech architecture at a glance

**Two clients, one API layer, six external services.**

```
┌─────────────────────────┐  ┌──────────────────────────┐
│  Student app (Capacitor) │  │  Staff app (Expo/RN)     │
│  React + TS + Tailwind   │  │  React Native + TS       │
│  Secure screens, offline │  │  Call logs, PIN lock      │
│  1 active device         │  │  Multi-device, APK dist   │
└───────────┬─────────────┘  └────────────┬─────────────┘
            │   HTTPS /api/v1 bearer      │   HTTPS /api/v1/staff bearer
            └───────────┬─────────────────┘
                        ▼
     ┌──────────────────────────────────────┐
     │  Laravel 11 ERP (existing, on cPanel) │
     │  /api/v1 JSON · Sanctum tokens       │
     │  OTP login · lesson keys             │
     │  Queue jobs for WhatsApp, push, alerts│
     │  Staff: same service as web controller│
     └──────────────────┬───────────────────┘
                        │ reads, writes, sends
     ┌──────────────────┴───────────────────┐
     │        Data and external services     │
     ├───────────────┬──────────────────────┤
     │ MySQL (ERP DB) │ Cloudflare R2       │
     │ Source of truth│ Videos, PDFs, docs  │
     │ unchanged      │ Signed URLs         │
     ├───────────────┼──────────────────────┤
     │ ETimeOffice    │ Firebase Cloud Msg  │
     │ Biometric      │ Free Android push   │
     │ Existing       │ Both apps           │
     ├───────────────┼──────────────────────┤
     │ WhatsApp       │ OpenRouter AI (free)│
     │ Meta Cloud API │ Resume, interviews  │
     │ OTP, alerts    │ Server-side only    │
     └───────────────┴──────────────────────┘
```

The apps hold no third-party secrets: Laravel issues short-lived signed URLs for media and per-request lesson keys. Full endpoint list and auth details are in doc 05 and doc 08.

**Staff app architecture rule:** every staff API calls the same service as its web controller. Logic is moved out of controllers (with tests pinning today's behaviour first) before it is exposed as an API. This is ~40% of the backend effort and the main reason the staff track takes longer.

---

## Login and device-lock flow

### Student path
```
Login screen
    │
    ▼
Enrollment no.    OTP on          New          ┌──────────────┐
 + mobile  ───► WhatsApp  ───► device? ──no──► │ Student Home │
                                  │            └──────────────┘
                                 yes
                                  │
                                  ▼
                           Device change
                           Old phone signed out
                           Limit 1 per 30 days,
                           then admin
                                  │ confirmed
                                  ▼
                           ┌──────────────┐
                           │ Student Home │
                           └──────────────┘
```

### Parent path
```
Mobile      OTP on       More than       ┌─────────────┐
number ───► WhatsApp ───► one child? ──no──► │ Parent Home │
                            │            └─────────────┘
                           yes
                            │
                            ▼
                      Choose student ──picked──► Parent Home
```

### Staff path
```
Email +       Sensitive    OTP on         Set PIN /      ┌────────────────┐
password ───► role? ──yes──► WhatsApp ───► fingerprint ──► │ Staff Dashboard │
                │                                        └────────────────┘
               no ───────────────────────► Set PIN / fingerprint
```

OTP is 6 digits, valid 5 minutes, with 5 attempts and a resend timer. Design needs error states for wrong OTP, expired OTP, unknown number and too many attempts.

---

## Timeline

### Student app: 16 weeks + 2 contingency

| Phase | Weeks | What |
| :--- | :--- | :--- |
| **Stage 0** | Before W1 | Security fixes (ship to production on its own) |
| **P1 Foundation & login** | W1–3 | API skeleton, OTP login, device lock, push foundation, app shells |
| **P2 Core student ops** | W4–6 | Home, profile, QR ID, documents, attendance, fees, parent view, Play closed testing |
| **P3 Academics & mentoring** | W7–9 | Timetable, daily updates, mentoring, OJT logbook |
| **P4 Placements & resume** | W10–11 | Opportunities, ATS resume builder, readiness score |
| **P5 Encrypted learning** | W12–14 | HLS video, audio, textbook reader, `FLAG_SECURE`, watermark, certificates |
| **P6 Alumni & launch** | W15–16 | Alumni, analytics, account deletion, Play Store staged release |
| **Buffer** | W17–18 | Play Store review and WhatsApp template delays |

### Staff app: 24 weeks + 2 contingency (in parallel)

| Phase | Weeks | What |
| :--- | :--- | :--- |
| **S-A Foundation** | W1–3 | Login, PIN, dashboard, search, notifications, lookups |
| **S-B Faculty** | W4–7 | Attendance marking, mentees, leave, daily updates. **Must finish before student Phase 3** |
| **S-C Students & calls** | W8–12 | Admissions, enquiries, students, call logs, recordings |
| **S-D Fees** | W13–16 | Fees and payments. **Release blocker: totals match web** |
| **S-E Academics & HR** | W17–20 | Academics admin, attendance admin, HR & payroll |
| **S-F Everything else** | W21–24 | Finance, certificates, reports, placement, system admin, announcements |
| **Buffer** | W25–26 | |

### After launch
- **Phase 7** — AI interview coach & subject quizzes (~3 weeks, after Decision #7)
- **Phase 8** — Telugu subtitles & dubbed audio (~2 weeks, after Decision #8)

**Phase exit criteria (every phase):** feature tests pass with ≥ 80% coverage on new code, staging deploy done, device checklist passes for screens shipped in that phase.

---

## Build progress

| Task | Status |
| :--- | :--- |
| T1.12a Global search & server time | ✅ Complete |
| T1.12b Dashboard & metrics | ✅ Complete |
| T1.12c Calendar & profile | ✅ Complete |
| T3.1a Mentees & availability | ✅ Complete |
| T3.1b Faculty leave & HR approvals | ✅ Complete |
| All other tasks | ⬜ Not started |

---

## Success metrics

| # | Goal | Metric | Target |
| :--- | :--- | :--- | :--- |
| G1 | Students use the app daily | 7-day active ÷ enrolled | ≥ 70% by 8 weeks |
| G2 | Parents informed without calling | Parent accounts with ≥ 1 login | ≥ 60% of students have one |
| G3 | Faculty work from phones | Classes marked in Staff app | ≥ 80% by end of S-B |
| G4 | Every staff call on record | Staff with call sync on | ≥ 95% |
| G5 | App and web always agree | Fee totals: Staff app vs web | **100% match** (release blocker) |
| G6 | Apps are stable | Crash-free sessions (Crashlytics) | ≥ 99.5% |
| G7 | Apps are fast | API p95 reads; cold start | < 500 ms; < 3 s |
| G8 | Content not casually shared | Screen recording captures black | 100% |

---

## Budget summary

### One-time build

| Component | Timeline | Estimated cost |
| :--- | :--- | :--- |
| Laravel API extensions | 3–4 weeks | ₹60,000 – ₹1,00,000 |
| Student app (all modules) | 9–12 weeks | ₹2,20,000 – ₹3,80,000 |
| Google Play Console | One-time | $25 (~₹2,100) |
| **Total student track** | **12–16 weeks** | **₹2.8L – ₹4.8L** |
| Staff app (full rebuild of web admin + call logs) | ~26 weeks, parallel | ₹4.8L – ₹8.5L |

### Monthly running

| Service | Cost | Notes |
| :--- | :--- | :--- |
| Cloudflare R2 | ₹0 – ₹1,500/mo | 10 GB free |
| Firebase (push) | ₹0 | Unlimited |
| OpenRouter AI | ₹0 until Phase 7 | Resume polish, questions |
| **Total new monthly** | **₹0 – ₹1,500/mo** | |

---

## Open questions

Items 1–4 block Phase 1 design; close them in this meeting or name an owner and date.

1. **Student login:** keep enrollment no. + mobile, add OTP on top, or switch to password? (Management) — *Build default: OTP (recommended)*
2. **Parent login:** separate OTP login with switcher (recommended) or shared view? (Management) — *Build default: separate OTP with switcher*
3. **WhatsApp provider:** keep existing Meta Cloud API or move to Watxio? Affects OTP and alert templates. (Management) — *Build default: existing Meta Cloud API*
4. **Brand:** do we have UVCHM logo files, colours and a font, or does design propose them? (Design)
5. **Learn tab:** always visible, or only after a first course unlock? (Design + Product)
6. **Learning Centre pricing model:** per course, annual, or bundles? Changes the catalog layout. (Management) — *Build default: "Request/Buy" via WhatsApp, admin unlock*
7. **Faculty mentoring:** free or paid sessions? (Management) — *Build default: free*
8. **Alumni sign-up:** auto-approved or admin approval? (Management) — *Build default: manual admin approval*
9. **Staff call logs and recordings:** approve staff notice, "calls may be recorded" on admission form, recording retention (recommend 6 months), who gets `listen call recordings`, college-owned vs personal phones (personal: work-SIM-only sync required). (Management) — *Build default: call sync built; recording upload off until approved*
10. **Dark mode in v1**, or light only? (Design)
11. **Who writes in-app copy** and WhatsApp template text? (Product)
12. **Online learner pricing** vs student pricing, and the certificate wording for learners (Management)
13. **Confirm Google Play billing rules** for courses sold outside Play billing, and GST on online course sales (Management + accountant)
14. **AI interview budget (Phase 7):** approve ₹1,000/mo cap and 4 interviews/month per student? (Management)
15. **Telugu voice (Phase 8):** stock AI, faculty voice clone, or human voice artist? (Management)
16. **Who gets `send announcements`?** Quiet hours 21:00–07:00. (Management) — *Build default: principal, admin, academic-coordinator*

---

## Dependencies

| Dependency | Needed by | Owner |
| :--- | :--- | :--- |
| Confirm production queue (Redis/Horizon or database + cron) | Phase 1 | Developer + hosting |
| Cloudflare R2 account and bucket | Phase 1 | UVCHM |
| Firebase project (two Android apps: student + staff) | Phase 1 / S-A | Developer |
| Google Play developer account | Phase 2 (closed testing) | UVCHM |
| WhatsApp templates approved by Meta (2 weeks lead time) | Phase 2 | UVCHM |
| APK signing key with two custodians | S-A | UVCHM |
| Access to Ridhzo app and server source (read-only) | S-A, S-C | Developer |

---

## Changelog from Nov 27 kickoff (v1.0)

| Area | v1.0 (Nov 27) | v2.0 (Dec 8) |
| :--- | :--- | :--- |
| Apps | One React + Capacitor app | Two apps: Student (Capacitor) + Staff (Expo/RN) |
| Staff coverage | Only new admin screens | Full rebuild of all 85 web controllers |
| Staff login | Same as student | Email + password → PIN/fingerprint, OTP for sensitive roles |
| Call logs | Not mentioned | Major feature: auto-capture, recordings, note sheet |
| Screen count | ~45 | ~55+ |
| Timeline | 18 weeks | Student 16+2, Staff 24+2 (parallel) |
| Languages | English first, Hindi/Telugu later | English + Telugu (student/parent), English only (staff) |
| Open questions | 12 items | 16 items (more specificity, build defaults added) |
| Roles | 7 | 9+ (expanded staff roles with security tiers) |
| NFRs | Mentioned in constraints | Full table: Android 8.0+, 3 GB RAM, DPDP Act, 80% coverage |
| Build progress | None | 5 tasks complete (T1.12, T3.1) |
| Budget | Student only | Student ₹2.8–4.8L + Staff ₹4.8–8.5L |
