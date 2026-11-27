# 06. Quality, Compliance, Operations & Risks

What has to be true, besides features, before the app goes on the Play Store.

---

## 1. Testing Strategy

| Layer | Tooling | Scope | Gate |
| :--- | :--- | :--- | :--- |
| **Laravel API** | PHPUnit feature tests (existing `tests/Feature`, 10 files today) | Every `/api/v1/` endpoint: happy path, 401/403 (wrong role, parent reading another student's data), 422 validation, rate limits | ≥ 80% line coverage on new `Api/V1` controllers, services, and requests |
| **Auth & content keys** | PHPUnit | OTP expiry/attempt limits, 1-device revocation, key endpoint refuses non-enrolled or inactive-device tokens | 100% of these paths — they protect revenue and student data |
| **React** | Vitest + React Testing Library | Hooks, forms (Zod schemas), progress/lock logic, offline cache | ≥ 80% on `src/features/*` |
| **E2E (web)** | Playwright | Login → attendance → fees → receipt; parent sibling switch; course request flow | Runs in CI on every PR |
| **Android device** | Manual checklist, run every release | `FLAG_SECURE` on video/audio/textbook screens, screen recorder shows black, offline cache, force-update, FCM receipt, deep links | Signed off on 3 real devices (low-end Android, mid-range, latest) |

**Notes**
* `phpunit.xml` already sets `PERMISSION_CACHE_STORE=array`. Keep it, or Spatie role tests fail when Redis is down.
* Every phase in the roadmap ends with its tests passing. QA isn't saved up for Phase 6.

---

## 2. Compliance Checklist

| Area | Requirement | Owner |
| :--- | :--- | :--- |
| **India DPDP Act 2023 (+ Rules)** | Privacy notice at first login, consent record per user, purpose limitation, data-erasure on request, breach notification process. **Students under 18 are children under the Act** → verifiable parental consent before processing their data. Confirm current compliance deadlines with counsel. | Management + Laravel dev |
| **Google Play** | Privacy policy URL, **Data Safety form** (lists phone, name, photos, documents, device ID), in-app + web account-deletion request, target API level per current Play policy, no hidden paid features (offline unlock must be described in the listing) | Frontend dev |
| **WhatsApp** | Recorded opt-in for every number messaged, approved templates only for business-initiated messages, honour STOP. `parent_contacts.notification_preferences` already stores per-channel preferences — reuse it. | Admin staff |
| **Data retention** | Define retention for OTP codes (24 h), device tokens (revoked + 90 days), uploaded KYC documents (course duration + N years), activity logs | Management |
| **Accessibility** | Supports system font scaling, TalkBack labels on all controls, 4.5:1 contrast, touch targets ≥ 48dp | Frontend dev |
| **Language** | English first; `parent_contacts.preferred_language` already supports `en`/`hi`/`regional`. Parent-facing WhatsApp templates in Telugu/Hindi are a later phase. | — |

---

## 3. Non-Functional Targets

| Metric | Target (200–300 students, cPanel) |
| :--- | :--- |
| API p95 latency (reads) | < 500 ms |
| App cold start to dashboard (cached) | < 3 s on a low-end Android |
| Offline availability | Timetable, Digital ID, certificates, resume, last-synced attendance/fees readable with no network |
| Video start time | < 3 s on 4G |
| Uptime | Best-effort shared hosting; `spatie/laravel-health` + external uptime ping alerts admin |
| Backup | Daily DB backup to R2 (`spatie/laravel-backup`), 30-day retention, **restore tested once per quarter** |

---

## 4. Operations

* **Monitoring:** Laravel Pulse (installed) for slow queries/endpoints, `spatie/laravel-health` (installed) for queue/disk/DB, `opcodesio/log-viewer` (installed) for errors. Add Sentry or Firebase Crashlytics (free tier) for app crashes.
* **Content pipeline (manual, budget staff time):** faculty records → staff transcodes on a PC with a checked-in `ffmpeg` script → uploads HLS folder to R2 → creates the lesson in the admin screen. Allow roughly **30 min of staff time per hour of video**. Nominate an owner.
* **Release process:** Play Console internal testing → closed testing (10–20 students, 1 week) → staged production rollout (20% → 100%). Raise `min_version` only for breaking API changes.
* **Device-reset support:** Admin screen with reset history. Expect a few requests per week after launch.
* **AI fallback:** if the OpenRouter free model is rate-limited or retired, resume generation still works without AI polish, and the mock interviewer shows a "temporarily unavailable" message. Optional paid-model budget: ≈ ₹500/mo cap.

---

## 5. Risk Register

| # | Risk | Likelihood | Impact | Mitigation |
| :--- | :--- | :--- | :--- | :--- |
| 1 | Paid content leaked (rooted device, key extraction, camera) | Medium | High | Play Integrity check, per-user watermark, short-lived keys; DRM provider as upgrade path ([02](./02-tech-stack-and-security.md)) |
| 2 | Production cPanel has no Redis → queued WhatsApp/FCM jobs never run | Medium | High | Verify in Phase 1; fall back to `database` queue + cron worker; health check alerts on queue backlog |
| 3 | WhatsApp templates rejected or delayed by Meta | Medium | Medium | Submit 2 weeks early; FCM + SMS fallback for OTP |
| 4 | OpenRouter free model removed or throttled | High | Low | Feature works without AI; model fallback list; optional paid cap |
| 5 | Play Store rejection (data safety, deletion flow, offline payment wording) | Medium | Medium | Compliance checklist above; closed-testing track first |
| 6 | Parent logs in as student (existing portal accepts `father_mobile`) | **Exists today** | Medium | Separate parent tokens in v1; restrict portal login to `student_mobile` |
| 7 | Single Laravel developer becomes a bottleneck | Medium | High | API contract ([05](./05-api-auth-and-data-model.md)) agreed up front so frontend can work against mocks |
| 8 | Device-lock support load annoys students | Medium | Low | 1 self-service change per 30 days; admin reset screen |
| 9 | Hard-coded 75% threshold missed in one place → inconsistent reports | Medium | Medium | Replace all ~8 occurrences with `Setting::get()` in Phase 1, covered by tests |
| 10 | DPDP non-compliance for minor students | Low–Medium | High | Parental consent capture at parent login; erasure workflow |
| 11 | Google Play flags course sales outside Play billing (in-app "Request course → WhatsApp/UPI" for online learners and students) | Medium | High | Confirm current Play payments policy and India alternative-billing options before Phase 5 release; if needed, remove the in-app purchase prompt and sell only via web/office |
| 12 | Online learners leak into college data (attendance, fees, reports) | Low | Medium | Separate `learners` table + `learner` token ability; tests assert learners never appear in ERP reports |
