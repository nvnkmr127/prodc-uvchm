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
| **AI Practice** | PHPUnit with a faked AI client (no real API calls in tests) | Quizzes use only approved questions from watched lessons; transcripts never appear in any response; learners and parents cannot start interviews; monthly limit and spending-cap pause; AI timeout returns a friendly error | ≥ 80% on new practice services and controllers |
| **Language tracks** (Phase 8) | PHPUnit + device checklist | Only `published` tracks appear in `playback`; subtitle URLs expire after 60 s and need an enrolled token; voice-clone tracks cannot publish without a consent file; audio switch keeps position; Telugu audio stays in sync to within ~0.5 s across a full lesson | Checked on the 3 release devices for every pilot course |
| **Staff app — before extraction** | PHPUnit feature tests on the **current web routes** | Pin down today's web behaviour for each module before moving its logic into services (fees, payments, salary first) | Tests written and passing before any logic moves |
| **Staff app — parity** | PHPUnit | The web route and its `/api/v1/staff/` twin return the same totals and records for the same input; every staff endpoint enforces the same Spatie permission as its web route; web-only actions have no API route | Every module, before its phase exits |
| **Call logs** | PHPUnit + device checklist | Port Ridhzo's call-sync test cases; recording upload rejected for non-ERP calls; recordings deleted after 6 months; only `listen call recordings` or the caller can play, and plays are logged; only matched numbers are accepted; exact match beats last-8 match; status rules (answered, no answer, missed, answer rate "—" at 0 calls) and Asia/Kolkata day boundaries; unmatched numbers are rejected server-side as a second check; duplicate uploads stored once; sibling parent call appears on every sibling; `view call logs` / own / mentee visibility rules; on devices: sync after reboot, with battery saver on, dual-SIM work-SIM filter | Checked on Xiaomi, Samsung and one Oppo/Vivo/Realme phone |
| **Push notifications** | PHPUnit (`Http::fake()` for FCM) + device checklist | Right audience for every event in [09 §4](./09-push-notifications.md#4-notification-catalogue) (parent, every sibling, mentor, approver); quiet hours; collapsing; unmutable categories; dead tokens removed; no amounts in push text; failed FCM never rolls back the save; on devices: arrives with app closed, tap opens the right screen on cold start, nothing after sign-out or for a second account on the same phone | Every event in 09 §4 has a test |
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
| **AI interviews & quizzes** | Tell students before the first interview that answers are recorded and scored by AI, and who can see them (student, faculty, placement officer). Send only the answer text and lesson content to the AI provider — no name, phone or ERP ID. Retention: interview turns 12 months, then keep scores only. AI scores are practice feedback, **never used for marks, attendance or eligibility decisions**. | Management + Laravel dev |
| **Faculty voice cloning** (Phase 8, only if chosen) | Written consent from each faculty member before their voice is cloned, stored with the track; consent can be withdrawn, and their cloned tracks are then unpublished and replaced with a stock voice. Never clone a voice for anything other than their own lessons. | Management |
| **Staff call logs & recordings** | Written notice signed by each staff member before install (call history and recording files are read; only ERP calls and their recordings are uploaded); admission form and student-app privacy notice say calls with staff may be recorded; recordings kept 6 months; only calls with student, parent and enquiry numbers leave the phone; work-SIM-only option for personal phones; retention course + 1 year; deletion only by admin with a reason. Call logs are staff-internal and never shown to students or parents. | Management |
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
* **Content pipeline (manual, budget staff time):** faculty records → staff transcodes on a PC with a checked-in `ffmpeg` script → uploads HLS folder to R2 → creates the lesson in the admin screen. Allow roughly **30 min of staff time per hour of video**. Nominate an owner. **From Phase 7:** the same script also runs Whisper to make the transcript, which is uploaded with the lesson; it runs unattended. Faculty then review that lesson's AI questions (~20 min per lesson, once). **From Phase 8:** for Telugu courses, the script also translates, separates voice from background (Demucs), generates the Telugu voice and packages the audio track; faculty check the Telugu script and listen through before publishing (~45–75 min per hour of video). Staff time is the main cost, so dub only courses students use.
* **Release process:** Play Console internal testing → closed testing (10–20 students, 1 week) → staged production rollout (20% → 100%). Raise `min_version` only for breaking API changes.
* **Device-reset support:** Admin screen with reset history. Expect a few requests per week after launch.
* **AI fallback:** if the OpenRouter free model is rate-limited or retired, resume generation still works without AI polish, and the mock interviewer shows a "temporarily unavailable" message. Optional paid-model budget: ≈ ₹500/mo cap. Quizzes keep working without AI because questions are pre-generated; only short-answer marking falls back to showing the model answer.

---

## 5. Risk Register

| # | Risk | Likelihood | Impact | Mitigation |
| :--- | :--- | :--- | :--- | :--- |
| 1 | Paid content leaked (rooted device, key extraction, camera) | Medium | High | Play Integrity check, per-user watermark, short-lived keys; DRM provider as upgrade path ([02](./02-tech-stack-and-security.md)) |
| 2 | Production cPanel has no Redis → queued WhatsApp/FCM jobs never run | Medium | High | Verify in Phase 1; fall back to `database` queue + cron worker; health check alerts on queue backlog |
| 3 | WhatsApp templates rejected or delayed by Meta | Medium | Medium | Submit 2 weeks early; FCM + SMS fallback for OTP |
| 4 | OpenRouter free model removed or throttled | High | Low | Feature works without AI; model fallback list; optional paid cap |
| 5 | Play Store rejection (data safety, deletion flow, offline payment wording) | Medium | Medium | Compliance checklist above; closed-testing track first |
| 6 | Parent logs in as student (existing portal accepts `father_mobile`) | **Exists today** | Medium | Separate parent tokens in v1 (`student_mobile` only for student API tokens); keep existing web portal allowing `father_mobile` as today |
| 7 | Single Laravel developer becomes a bottleneck | Medium | High | API contract ([05](./05-api-auth-and-data-model.md)) agreed up front so frontend can work against mocks |
| 8 | Device-lock support load annoys students | Medium | Low | 1 self-service change per 30 days; admin reset screen |
| 9 | Hard-coded 75% threshold missed in one place → inconsistent reports | Medium | Medium | Replace all ~8 occurrences with `Setting::get()` in Phase 1, covered by tests |
| 10 | DPDP non-compliance for minor students | Low–Medium | High | Parental consent capture at parent login; erasure workflow |
| 11 | Google Play flags course sales outside Play billing (in-app "Request course → WhatsApp/UPI" for online learners and students) | Medium | High | Confirm current Play payments policy and India alternative-billing options before Phase 5 release; if needed, remove the in-app purchase prompt and sell only via web/office |
| 12 | Online learners leak into college data (attendance, fees, reports) | Low | Medium | Separate `learners` table + `learner` token ability; tests assert learners never appear in ERP reports |
| 13 | AI makes up a wrong question or model answer | Medium | Medium | Questions generated from the lesson transcript only; faculty approval before use; "report this question" button sends it back to draft |
| 14 | AI interview cost overruns | Low | Medium | Hard spending cap in OpenRouter, 4 interviews per student per month, tokens logged per session, admin usage view |
| 15 | Transcripts leak paid content as text | Low | High | Transcripts stay server-side; tests assert no API returns them |
| 16 | Telugu translation wrong or awkward (technical terms, safety steps in cooking) | Medium | Medium | Glossary keeps trade terms in English; faculty approve every script; "report audio problem" button in the player |
| 17 | Telugu audio drifts out of sync with on-screen actions | Medium | Medium | Segment-by-segment timing from Whisper, shorter translations, max ~1.15× speed-up; listen check before publishing |
| 18 | Dubbing staff time not sustained, so tracks fall behind new videos | Medium | Low | Pilot 3–5 courses first; dub only courses with proven demand; subtitles alone as the fallback |
| 19 | Web and app logic drift apart (for example fee totals differ) | Medium | High | Move logic into shared services before building the API; parity tests; payment phase exits only when totals match web on a full month of data |
| 20 | Staff app scope too large for the team (85 admin areas) | High | High | Second frontend developer; order phases by Laravel Pulse usage; contingency weeks; web admin stays live so nothing is blocked if a module is late |
| 21 | Lost or stolen staff phone exposes fees, salaries and personal data | Medium | High | App PIN/fingerprint, 5-minute idle lock, OTP for sensitive roles, remote sign-out, no sensitive data cached on disk, backup download web-only |
| 22 | Personal calls of staff uploaded by mistake | Low | High | Match-list filter on the phone + server-side match check; work-SIM filter; staff can see everything uploaded from their phone |
| 23 | Calls missing (battery saver kills sync, staff use a second phone) | High | Low | Sync on every app open; battery-optimisation prompt; dashboard flags staff with no synced calls for 3 days |
| 24 | APK signing key lost, so updates can't be installed | Low | High | Key in password manager + offline backup, two named custodians |
| 25 | Recording of a call with a minor student is misused or leaks | Low | High | Separate `listen call recordings` permission for few people, signed short-lived URLs, no download, every play logged, 6-month deletion |
| 26 | Too many pushes, so students, parents or staff mute the app and miss real alerts | Medium | Medium | Only events listed in 09 §4 send a push; quiet hours; collapsing; 1 learning nudge a week; per-category settings |
| 27 | A push reaches the wrong parent or account (shared or reused number, shared phone) | Low | High | Audience tests on sibling and shared numbers; payload is a pointer only; tap ignored if the signed-in person differs; nothing private on the lock screen |
| 28 | FCM service-account key leaked | Low | Medium | `.env` only, never in the apps or repo; rotate yearly and on staff exit |
