# 07. Staff App (Faculty & Administration)

A second Android app for UVCHM staff, separate from the student app. Faculty and administration staff can do **everything they do in the web ERP today** from their phones.

---

## 1. Decisions

| Decision | Choice |
| :--- | :--- |
| **Number of apps** | **Two apps in total:** the Student app (students, parents, alumni, online learners) and **one Staff app** (faculty and all admin roles). Faculty and admin share the Staff app; their Spatie role and permissions decide which screens they see. |
| **Scope** | **Full rebuild:** every service in the web admin (85 admin controllers today) gets a `/api/v1/staff/` API and a real mobile screen. Nothing is embedded as a web page. |
| **Framework** | **Expo (React Native)**, the same as the Ridhzo app, so its proven call-log module and sync code are copied rather than rewritten. The student app stays on Capacitor. |
| **Distribution** | **APK given directly to staff, not on Google Play.** This allows reading the phone's call history and call recordings (§6), which Play does not allow. |
| **Call logs** | Calls between staff phones and **students and parents** are logged automatically, with the phone's own call recordings attached where the phone makes them, and shown on the student's profile (web and app). Same design as Ridhzo. See §6. |
| **Web admin** | **Stays live.** It is not retired. Web and app run side by side and call the same business logic, so they always show the same data. Desktop stays better for bulk work. |

---

## 2. Architecture

* **Expo (React Native) + TypeScript**, TanStack Query, React Hook Form + Zod: the Ridhzo app's stack. Android only (iOS does not allow reading call history).
* **Needs a native build** (`npx expo run:android` / an EAS build with an APK profile), not Expo Go, because the call-log module is custom native code.
* **One repository, two apps,** inside this ERP repo under `mobile/` ([11](./11-build-plan.md#where-code-goes)): `apps/student` (React + Capacitor) and `apps/staff` (Expo). They share `packages/api-client` (typed API calls) and `packages/schemas` (Zod), so API types and validation are written once. **UI components are not shared**: the student app renders web components and the staff app renders React Native components. Reuse Ridhzo app screens and components where they fit.
* **Distributed as an APK, not through Google Play.** See [§7](#7-apk-distribution-and-updates) for signing, installing and updates.
* **Backend:** a new `routes/api_v1_staff.php` under `/api/v1/staff/`, same response envelope and conventions as [05](./05-api-auth-and-data-model.md#2-api-conventions). Staff authenticate as `User` (already has `HasApiTokens`). Every route keeps the **same Spatie permission** as its web route today (for example `permission:manage financials`), so access rules are not redefined. **The full endpoint list (508 from web routes plus new ones) is in [08](./08-api-catalogue.md).**

### The rule: move logic out of controllers before exposing it
The web admin keeps most business logic inside controllers: **~33,000 lines in `app/Http/Controllers/Admin`**. The largest are `AttendanceSettingsController` (3,341 lines), `SettingController` (2,426), `DashboardController` (2,012), `StudentController` (1,993) and `ComponentPaymentController` (1,838). There are 29 existing services in `app/Services` to build on.

If API controllers copy this logic, web and app will drift apart, which is dangerous for fees and payments. So for each module:
1. Write **feature tests against the current web behaviour** first (what it does today, right or wrong).
2. Move the logic into a service or action class (reuse an existing one such as `ComponentPaymentService`, `EnrollmentService`, `SalaryCalculationService` where it exists).
3. Point the **web controller** at the service; the tests must still pass.
4. Add a thin **API controller** that calls the same service and returns an API Resource.

This extraction is about **40% of the backend effort** and the main reason the staff app takes longer than the student app.

---

## 3. Module Map (all current web services)

Grouped from the existing controllers. **Phone notes** say how desktop-heavy screens work on a phone.

| # | Module | Covers (existing controllers) | Phone notes |
| :--- | :--- | :--- | :--- |
| **S1** | **Dashboard, Search & Notifications** | `Admin/DashboardController`, `Faculty/DashboardController`, `Accountant/DashboardController`, `GlobalSearchController`, `UnifiedCalendarController`, `NotificationController` | Role-based home with widgets (`WidgetService`); global student search on every screen; push via FCM, copied from Ridhzo's `push.ts` + `PushHandler.tsx` ([09](./09-push-notifications.md)) |
| **S2** | **Faculty Daily Work** | `Faculty/AttendanceController`, `Faculty/StudentController`, `MenteeController`, `LeaveApplicationController`, timetable view, Daily Updates and mentoring from [03](./03-features-and-enhancements.md) | Mark attendance with a fast tick list; works offline and syncs later; camera upload for daily-update photos |
| **S3** | **Admissions & Enquiries** | `EnquiryController`, `AdmissionController`, `FollowUpCalendarController`, `VisitorController`, `PublicEnquiryController`, `ReferralReportController`, `LeadDistributionService` | Tap-to-call and WhatsApp a lead; follow-up reminders as push notifications; capture documents with the camera |
| **S4** | **Students** | `StudentController`, `StudentImportController`, `StudentRequestController`, `DropoutController`, `AlumniController`, `StudentPortalLogsController`, `MentorAllocationController`, document verification | Student profile as tabs (details, fees, attendance, documents); import: pick an Excel file from the phone, preview rows, confirm |
| **S5** | **Academics** | `AcademicYearController`, `CourseController`, `CourseStructureController`, `CourseSubjectController`, `SubjectController`, `BatchController`, `ClassroomController`, `TimetableController`, `TimeSlotController`, `LabAllocationController`, `FacultySubjectController`, `HolidayController`, `EventController` | Timetable editing is day-by-day on a phone instead of a full week grid; full grid on tablets |
| **S6** | **Attendance Admin** | `DailyAttendanceController`, `Attendance/SingleAttendanceController`, `AttendanceImportController`, `AttendanceReportController`, `AttendanceSettingsController`, `FacultyAttendanceController`, `FacultyAttendanceReportController`, eTimeOffice settings | Settings (3,341-line controller) split into several short settings screens |
| **S7** | **Fees & Payments** | `StudentFeeController`, `FeeStructureController`, `FeeCategoryController`, `FeeCategoryAnalysisController`, `PaymentController`, `PaymentEditController`, `ComponentPaymentController`, `PaymentReminderController`, `PaymentReminderSettingsController` | Record a payment → receipt PDF → share via WhatsApp from the phone; payment edits need re-authentication (see §4) |
| **S8** | **HR & Payroll** | `FacultyController`, `UserSalaryController`, `SalaryComponentController`, `SalaryTemplateController`, `PayslipController`, `LeaveTypeController`, `StaffActivityController` | Payslip run as a step-by-step flow with a review screen before confirming; staff see their own payslips |
| **S9** | **Finance & Assets** | `ExpenseController`, `ExpenseCategoryController`, `FinancialReportController`, `AssetController`, `AssetCategoryController`, `AssetReportController`, inventory | Photograph bills when adding an expense; scan an asset tag (QR) to open the asset |
| **S10** | **Certificates & ID Cards** | `CertificateGeneratorController`, `CertificateTemplateController`, `CertificateReportController`, `IdCardController`, `IdCardTemplateController` | Generate and share PDFs; print through Android's print service. **Template designers are the hardest screens on a phone**: form-based editing with live preview, best used on a tablet |
| **S11** | **Reports & Analytics** | `StudentReportController`, `AdmissionReportController`, `AgeReportController`, `AddressReportController`, `StudentAnalyticsController`, analytics routes, 19 Excel exports in `app/Exports` | Reports as filter screen → summary cards → list; **Excel export runs on the server** and the file opens in the phone's share sheet; column picker kept |
| **S12** | **Placement** | `PlacementController`, `PlacementAuthController` | Replace the shared placement PIN with a `placement-officer` role login (already planned in [README](./README.md#3-user-roles--permissions-managed-via-spatielaravel-permission)) |
| **S13** | **System Administration** | `UserController`, `RoleController`, `PermissionController`, `PermissionManagementController`, `SettingController`, `NotificationSettingsController`, `NotificationManagementController`, `WebhookController`, `InboundWebhookController`, `ApiTokenController`, `BackupController`, `SystemHealthController`, `ActivityLogController`, `AuditController` | Super-admin only. Backups: view status and start a backup from the phone; **download and restore stay web-only** (see §4) |
| **S14** | **New Platform Admin** | Admin screens added by this plan: course unlock and learner accounts, device resets, document approvals, AI question approval (Module 11), Telugu script review (Module 12), app-config | Built mobile-first from the start, alongside the student app phases |
| **S15** | **Call Logs** | New (see §6); builds on the existing `follow_ups` table (`FollowUp` model: notes, outcome, interaction type, next date) | Copied from Ridhzo: automatic call capture, caller ID, recordings, note sheet after each call, Calls tab on the student profile |

---

## 4. Security (staff accounts see fees, salaries and personal data)

| Control | Implementation |
| :--- | :--- |
| **Login** | Existing email + password, then a **6-digit app PIN or fingerprint** to open the app every time. |
| **Two-step login for sensitive roles** | WhatsApp/SMS OTP at login for roles with `manage financials`, `manage hr`, `manage users`, `manage permissions` or `manage settings` (Management Decision #9). |
| **Sessions** | Token ability `staff`, 30-day expiry, app locks after 5 minutes idle. Unlike the student app, staff can use more than one device, but each device is listed. |
| **Lost phone** | Admin screen (web and app) to see a staff member's devices and **sign out one or all**; revokes their tokens immediately. |
| **Sensitive actions** | Payment edits, deletions, salary changes, role/permission changes and settings changes ask for the PIN again, and are recorded with `spatie/laravel-activitylog` (already installed), including the device. |
| **Web-only actions** | Backup download and restore, API token creation and webhook secrets stay on web. A lost phone must never be able to export the whole database. *(Recommendation; reverse only with super-admin sign-off.)* |
| **Screenshots** | Not blocked by default (staff need to share screens). Optional `FLAG_SECURE` on payslip and salary screens. |
| **Data on the phone** | Offline cache only for timetable, attendance lists and today's dashboard; fee, salary and personal documents are never cached to disk. |

---

## 5. Roadmap (Staff Track)

Runs **alongside** the student app with a second frontend developer; the Laravel developer serves both. Order follows real usage: check **Laravel Pulse** (already installed) for the most-used staff pages before Phase S-A and adjust the order.

| Phase | Weeks | Scope | Exit criteria |
| :--- | :--- | :--- | :--- |
| **S-A Foundation** | 1–3 | Fix the open and debug routes in [08 §3](./08-api-catalogue.md#3-fix-before-building-any-api-found-while-building-this-list), staff login + PIN/biometric + OTP for sensitive roles, device list & remote sign-out, app shell, S1 Dashboard/Search/Notifications (push foundation, [09 §9](./09-push-notifications.md#9-build-plan-and-cost)) | Staff can log in and search any student |
| **S-B Faculty** | 4–7 | S2 Faculty Daily Work, S14 approvals needed by student Phases 2–3 | Faculty mark attendance and post updates from the app only, for 2 weeks |
| **S-C Students, Admissions & Call Logs** | 8–12 | S3, S4 (with logic extraction from `StudentController`, `EnquiryController`), S15 Call Logs | Office staff run one full admission on the app; a week of real staff calls (and recordings, on phones that make them) appears correctly on student profiles |
| **S-D Fees & Payments** | 13–16 | S7 (extraction from `ComponentPaymentController`, `PaymentReminderController`) | Payment totals match web to the rupee on a full month of real data |
| **S-E Academics, Attendance Admin, HR** | 17–20 | S5, S6, S8 | One payslip run done on the app and checked against web |
| **S-F Finance, Certificates, Reports, Placement, System** | 21–24 | S9, S10, S11, S12, S13 | Every web route has an app screen or is on the agreed web-only list |
| **Contingency** | 25–26 | Bugs, tablet layouts, testing on staff phone brands | — |

Every phase also meets the normal exit criteria in [04](./04-budget-roadmap-and-decisions.md#2-implementation-roadmap-6-launch-phases--phases-78): tests ≥ 80% on new code, staging deploy, device checklist.

---

## 6. Call Logs (Students & Parents)

Every call between a staff phone and a **student or parent** is logged automatically and shown on that student's profile, with the phone's call recording attached when the phone makes one. Possible because the APK is not on Google Play, which bans apps from reading call history and recordings.

**This is a copy of Ridhzo's call-log system**, which already runs in production: the Ridhzo Expo app (`~/Documents/ridhzo app`) on the phone, and Ridhzo's server code (`~/Documents/ridhzo`) ported to Laravel.

### What to copy
| Ridhzo file | What it does | UVCHM destination |
| :--- | :--- | :--- |
| `ridhzo app/modules/call-log/` (`CallLogModule.kt`, `CallerIdReceiver.kt`, `DirectoryCrypto.kt`, `AndroidManifest.xml`, `index.ts`) | Native Android module: reads call history, finds call recordings, plays audio, caller-ID overlay, missed-call notification; caller directory sealed with an AES-256-GCM Android Keystore key and hashed lookup keys | `apps/staff/modules/call-log/`, **copied as-is**, renaming `ridhzo_*` storage keys |
| `ridhzo app/lib/callMatch.ts` | Number matching (`phoneKey`), call-type mapping, `externalRef`, privacy filter, recording file names | `apps/staff/lib/callMatch.ts`, copied |
| `ridhzo app/lib/callLog.ts` | Permissions, opt-in, cursor sync, background task, one-prompt-per-call, recording upload, player hook | `apps/staff/lib/callLog.ts`, copied; API calls pointed at `/api/v1/staff/calls/*` |
| `ridhzo app/app/call-logs.tsx` | Calls screen: Device tab and Team tab | `apps/staff/app/call-logs.tsx`, adapted to students and parents |
| `ridhzo/src/domains/leads/callSync.ts` | Server: match keys, caller directory, sync, missed-call alerts | Laravel `CallSyncService` |
| `ridhzo/src/domains/leads/callStats.ts` | Server: call status rules, filters, answer rate | Laravel `CallStats` query class |
| `ridhzo/src/app/api/v1/calls/sync/route.ts` | Server: validation, error handling | Form Request + API controller |
| `ridhzo/src/app/(dashboard)/calls/page.tsx`, `CallsFeed.tsx` | Calls page with KPIs and day-grouped feed | Calls page in the web admin (Blade) |
| `ridhzo/src/domains/leads/__tests__/callSync.test.ts`, `callStats.test.ts` | Server tests | Port to PHPUnit **first** |

### Changes for a college (the only differences from Ridhzo)
| Ridhzo | UVCHM | Why |
| :--- | :--- | :--- |
| A call lands on **one** lead (most recently active) | A parent's call links to **every sibling's** profile | Parents with two children at UVCHM |
| Direction and outcome read from text (`content LIKE 'Called — %'`) | Stored as columns: `direction`, `duration_seconds` | Text matching breaks when wording changes |
| Calls written into the general `activities` table | Own `call_logs` table, with a link to a `follow_ups` note when one is added | `follow_ups.notes` is required text, and most calls have no note |
| Call sync is opt-in on the phone | On by default once the staff member has signed the notice; admins see who has it off | Calls with parents are college records |

### On the phone (native module, copied from Ridhzo)
* **Permissions:** `READ_CALL_LOG` (call history), `READ_PHONE_STATE` (call starting and ending), `READ_MEDIA_AUDIO` (`READ_EXTERNAL_STORAGE` on older Android, for recordings), `SYSTEM_ALERT_WINDOW` (caller-ID overlay), `POST_NOTIFICATIONS`. `CallerIdReceiver` listens for `android.intent.action.PHONE_STATE`.
* **Call history:** `getCallsSince(sinceMs, limit)` and `getRecentCalls(limit)` query `CallLog.Calls`, returning `id`, `number`, `type`, `date`, `duration`, `name`.
* **Call types** (`toDeviceCall`): `2` → outgoing; `1` incoming, `3` missed, `7` answered elsewhere → incoming. Voicemail (`4`), declined (`5`) and blocked (`6`) are ignored.
* **Caller ID:** when the phone **rings**, the receiver looks up the last 8 digits in the local caller directory (encrypted by `DirectoryCrypto`, wiped on sign-out) and draws an overlay if it matches, e.g. *"Ravi Kumar's father · Diploma Yr 2 · ₹12,000 due"*.
* **Call ends:** the receiver reads the newest call-history row. **Missed** → a "Missed call from Ravi Kumar's father" notification, remembered so the server doesn't push a second one. **Answered** → a notification and the note sheet.
* **One prompt per call:** handled calls are remembered (`claimCall`), so the note sheet opens once even when several triggers fire for the same call.

### Matching and privacy
* **Match keys:** the app downloads the last 8 digits (`phoneKey`, minimum 6 digits) of every student, parent and enquiry number this staff member may see. Last 8 digits make `+91 98765 43210`, `098765 43210` and `+971 50 123 4567` / `050 123 4567` agree.
* **Only ERP contacts leave the phone:** `leadCallsOnly` drops every call whose key is not in the list **before** anything is sent. Personal calls never leave the phone.
* **Server re-check:** Laravel matches the full number again (an exact match beats a last-8 match) and drops anything that doesn't match, without storing it. Numbers are stored as a keyed hash plus the last 4 digits (same scheme as `parent_contacts`).
* **Linking:** a call links to the student, parent contact or enquiry; a parent number shared by siblings links to **every sibling's profile**. Calls up to **30 days before** an enquiry was created are attached to it.
* **Server key list:** parent numbers in `parent_contacts` are encrypted, so the server builds their keys in a cached background job by decrypting them, not on each request.

### Sync (copied from Ridhzo's `callLog.ts`)
* **Background task:** `expo-background-task` + `expo-task-manager` (Android WorkManager), every **15 minutes**, plus every time the app opens and a manual "Sync now".
* **First run:** backfills the last **7 days**.
* **Later runs:** start from the saved cursor **minus 24 hours**, so long calls and newly added students or enquiries are not missed. Reads oldest-first in pages of **200**.
* **No duplicates:** each call's `externalRef` is `${callHistoryId}@${date}`; the server stores each ref once per staff member, so overlaps are harmless.
* **Response:** `received`, `matched`, `logged`, plus sync status (last sync time, calls logged today, counted from midnight Asia/Kolkata).
* **Never log request bodies** of the sync endpoint: they contain the staff member's call history. Errors log a reference only.

### Call recordings (only on phones that record calls themselves)
Ordinary apps cannot record calls on Android 10+. But many phones' **built-in dialers** can (Samsung, Xiaomi, OnePlus, Oppo/Realme, and Google's Phone app where enabled) and save the file on the phone. The app finds that file and attaches it to the call.
* **Finding the file** (`matchCallsWithRecordings`): scans known recording folders (e.g. `Call Recordings`, `com.oplus.callrecorder`, `com.google.android.dialer`) and `MediaStore`, skipping WhatsApp audio (`aud-`, `ptt-`), ringtones and music. Each file is matched to **one** call only, in this order:
  1. The phone number appears in the file name, within 24 hours of the call ending.
  2. The student's or parent's name appears in the file name, within 12 hours.
  3. A file in a call-recording folder created between 30 s before the call started and 90 s after it ended.
  4. A general sound-recorder file created between 10 s before and 20 s after the call, whose length is within ±15 s of the call.
* **Manual attach:** staff can pick a file themselves if it wasn't found.
* **Upload:** only recordings matched to an **ERP call** are uploaded (other recordings never leave the phone), named `call_<externalRef>__<original name>` so the server links it to that exact call. Stored in the private R2 bucket under `staff-calls/{user_id}/`.
* **Playback:** inline player on the call (web admin and staff app), streamed through a short-lived signed URL; not downloadable.
* **Phones without a built-in recorder** simply have no recordings; the call log still works.

### Call statuses (one definition everywhere)
Every count, filter and chart uses the same rules, kept in one PHP class (like Ridhzo's `callStats.ts`):
* **Outgoing / incoming:** the `direction` column.
* **Answered:** `duration_seconds > 0`.
* **No answer:** outgoing and not answered.
* **Missed:** incoming and not answered.
* **Answer rate:** answered outgoing ÷ outgoing, rounded; shown as "—" when there were no outgoing calls, never a fake 0%.

### Follow-ups and alerts
* **Note sheet:** after a call with an ERP contact, a short form (outcome, note, next follow-up date) saved as a `follow_up` with `interaction_type = call`, linked to the call.
* **Follow-ups complete themselves:** a connected call to an enquiry whose `next_follow_up_date` is today or earlier counts as that follow-up: the enquiry leaves the due list, and the note sheet asks for the next date.
* **Missed calls:** an unanswered incoming call from a parent or student, less than 24 hours old, notifies the staff member whose phone rang (unless the phone already alerted them) and the student's mentor (via `MentorAllocation`), so someone calls back.
* **Work SIM only (dual-SIM phones):** staff pick their work SIM in settings; calls on the other SIM are ignored entirely.

### Where it shows
* **Student profile → Calls tab** (web admin and staff app): one timeline of calls with the student **and** their parents: who called, direction, duration, recording, outcome and note. Filters: student/parent, staff member, date range, missed only.
* **Enquiry and admission profiles:** calls appear in the existing follow-up history.
* **Staff app → Calls screen** (Ridhzo's `call-logs.tsx`):
  * **Device tab:** this phone's last 500 calls and 300 recordings, joined with the caller directory. Filters: all / incoming / outgoing / missed, ERP contacts only, date range, search. Inline recording player; quick actions: call, WhatsApp, add as enquiry.
  * **Team tab** (`view call logs` only): team-wide stats and call list from the server.
  * Sync status: last synced time, calls logged today, calls waiting for a note.
* **Calls page in the web admin** (Ridhzo's `/calls`): KPI cards (calls, answered, answer rate, missed), calls grouped by day, 50 at a time. Filters: today, yesterday, 7, 30, 90 days, all, or custom from/to; status chips (all, outgoing, incoming, answered, no answer, missed); staff member (admins only); search across student, parent, phone, staff name and note. Days start at midnight **Asia/Kolkata** (`APP_TIMEZONE`).
* **Dashboard widgets:** calls per staff member per day, missed parent calls not returned within 24 hours, enquiries not called in 3 days, staff with no synced calls for 3 days.
* **Not shown** to students or parents in the student app.

### Who can see call logs and recordings
* Every staff member sees **their own** calls and recordings.
* New Spatie permission **`view call logs`** sees all calls (recommend: super-admin, principal, management, admin, counsellor).
* New permission **`listen call recordings`**, given separately and to fewer people (recommend: super-admin, principal). Every playback is recorded in the activity log.
* Faculty see calls for their **mentees** only (via `MentorAllocation`), without recordings unless they made the call.

### Privacy and consent
* **Staff:** sign a short written notice before install: the app reads call history and call-recording files, and uploads **only calls and recordings with student, parent and enquiry numbers**. Record the acknowledgement with the device (Management Decision #9).
* **Students and parents:** the admission form and the student app's privacy notice say that calls with college staff may be recorded and stored (DPDP Act). Some phones (e.g. Google's Phone app) also announce the recording on the call.
* The app shows a clear **"Call sync on"** status and a list of everything uploaded from this phone.
* Staff can't delete uploaded calls or recordings; admins can, with a reason, recorded in the activity log.
* Retention: call logs for the student's course plus 1 year; **recordings 6 months**, then deleted automatically (Management Decision #9).

### Android limits to plan for
* **Battery savers** on Xiaomi, Oppo, Vivo, Realme and Samsung can stop background jobs. The app asks staff to turn off battery optimisation for it, and also syncs every time it opens.
* Some phones keep only the last ~500 calls in history, so a phone left unsynced for weeks can lose old calls.
* Recording folders differ by brand and Android version; new phones may need a folder added to the list.
* If staff call from a second phone without the app, those calls are not logged.

---

## 7. APK Distribution and Updates

* **Signing key:** create one release signing key and store it safely (password manager plus an offline backup). **If it is lost, no update can be installed over the old app**, and every phone has to uninstall and reinstall.
* **Install:** staff download the APK from a login-protected page on the ERP (not WhatsApp forwards), allow "Install unknown apps" once, and install. Android may show a Play Protect warning for apps not on Play; IT shows staff what to expect.
* **Updates:** no automatic Play updates. **JavaScript-only changes** (most screens and fixes) ship over the air with `expo-updates`, without reinstalling. **Native changes** (the call-log module, permissions, Expo SDK upgrades) need a new APK: the app checks `GET /api/v1/app-config` for the latest staff version; if newer, it downloads the APK from the ERP and asks the staff member to install it. Below `min_staff_version`, the app blocks use until updated.
* **Builds:** an EAS build profile with `buildType: apk` (or a local `npx expo run:android --variant release`). Check current EAS Build/Update free-tier limits; ~50 staff fits comfortably in small tiers, and both can be self-hosted.
* **Optional later:** a device-management (MDM) tool can install and update the APK silently on college-owned phones.
* **Leaving staff:** deactivating the user in the ERP revokes their tokens; the app wipes its local data on the next sign-in failure.

---

## 8. Budget (estimates)

| Item | Time | Cost |
| :--- | :--- | :--- |
| Laravel: logic extraction + `/api/v1/staff/` for 15 modules | 12–16 weeks | ₹1,50,000 – ₹3,00,000 *(lower if the existing Laravel developer does it)* |
| Staff app frontend (Expo / React Native) | 21–24 weeks | ₹3,00,000 – ₹5,00,000 |
| Call logs: copy Ridhzo's native module, sync and screens; port server code; recordings upload and player; Calls tab and page on web + app | ~1 week (inside S-C) | ₹30,000 – ₹50,000 *(low because the code is copied from Ridhzo)* |
| **Total Staff App** | **~26 weeks with contingency** | **₹4.8L – ₹8.5L** |
| Monthly running cost | — | ₹0 extra (same hosting; FCM free; OTP SMS fallback a few paise each; no Play fees) |

These are on top of the student app budget in [04](./04-budget-roadmap-and-decisions.md#1-budget--operating-expenses-200300-students).
