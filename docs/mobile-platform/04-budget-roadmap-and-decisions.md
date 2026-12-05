# 04. Budget, Expenses, Roadmap & Management Decisions

## 1. Budget & Operating Expenses (200–300 Students)

### One-Time Build Cost
| Component | Timeline | Estimated Cost |
| :--- | :--- | :--- |
| **Laravel `/api/v1/` Extensions** (Sanctum student/parent token auth, missing roles, configurable attendance threshold, R2 + `flysystem-aws-s3-v3`, AES key server, OpenRouter AI, 10–15 ATS Blade templates, WhatsApp/FCM jobs, new module migrations) | 3–4 weeks | ₹60,000 – ₹1,00,000 *(₹0 if built by existing Laravel dev)* |
| **React.js + TypeScript + Capacitor Android App** (All 10 modules, Udemy video/audio player, in-memory encrypted PDF reader, `FLAG_SECURE`, offline cache, Play Store release) | 9–12 weeks | ₹2,20,000 – ₹3,80,000 |
| **Google Play Console** | One-time | $25 (~₹2,100) |
| **AI Interview Coach & Quizzes** *(Phase 7, optional — not in the total below)* | 2–3 weeks | ₹50,000 – ₹90,000 *(estimate)* |
| **Telugu Subtitles & Dubbed Audio** *(Phase 8, optional — not in the total below)* | ~2 weeks | ₹40,000 – ₹70,000 *(estimate: translation review screen, track upload/publish, player language switch, pipeline script)* |
| **Total One-Time Build** | **12–16 weeks** | **₹2.8L – ₹4.8L** *($3,300 – $5,700)* |
| **Staff App** *(faculty + admin, full rebuild of all web services — separate track, not in the total above)* | ~26 weeks, in parallel | ₹4.8L – ₹8.5L *(estimate, includes call logs; breakdown in [07 §8](./07-staff-app.md#8-budget-estimates))* |

### Monthly Running Expenses
| Service | Monthly Cost | Notes |
| :--- | :--- | :--- |
| **cPanel Hosting (Laravel + DB)** | Existing cost | No migration needed for 200–300 students, **provided** the current Redis/Horizon queue runs on it (verify) |
| **Cloudflare R2** | **₹0 – ₹1,500/mo** | First 10 GB free; ₹1.25/GB/mo after; ₹0 bandwidth egress |
| **OpenRouter AI** | **₹0/mo** until Phase 7 | Free-tier models + DB response caching for resume polish and question generation |
| **AI interviews (Phase 7)** | **≈ ₹500 – ₹1,000/mo**, hard cap | Low-cost paid model. Assumes 300 students × 4 interviews/month × ~15 turns × ~2k tokens ≈ 36M tokens. Spending cap set in OpenRouter; interviews pause when it is reached |
| **Firebase Cloud Messaging (FCM)** | **₹0/mo** | Unlimited Android push notifications |
| **WhatsApp** | Existing Meta Cloud API charges *(or Watxio plan if adopted — not yet costed)* | ERP currently sends via Meta Cloud API directly; Watxio is **not** in use today, so a switch adds a vendor plan |
| **Payment Gateway / Apple Store** | **₹0** | Offline course unlock + Android-only |
| **Total New Monthly Expense** | **₹0 – ₹1,500/mo** | |

### Not Included in the Figures Above
| Item | Estimate | When it applies |
| :--- | :--- | :--- |
| Watxio plan | Vendor quote needed | Only if Decision #6 = migrate to Watxio |
| Paid AI fallback (OpenRouter paid model) | ≈ ₹500/mo cap | If free models are throttled or retired (separate from the Phase 7 interview cap) |
| Faculty time reviewing AI questions | ~20 min per lesson, once | Phase 7; questions are not shown until approved |
| Telugu translation + voice (Phase 8) | per hour of video: subtitles ≈ ₹10–50; stock AI voice ≈ ₹100–500 (₹0 with AI4Bharat open-source voices); managed dubbing service ≈ ₹1,000–5,000 | Estimates — confirm current provider pricing. One-time per video, not monthly |
| Faculty time checking Telugu (Phase 8) | ~45–75 min per hour of video, once | Script check + listening check |
| SMS OTP fallback | ≈ ₹0.15–0.25 per SMS | If WhatsApp OTP delivery fails |
| Managed video DRM | Per-minute pricing | Only if piracy is observed ([02](./02-tech-stack-and-security.md#known-limitations-state-these-to-management-before-pricing-courses)) |
| Content transcoding staff time | ~30 min per hour of video | Ongoing, internal staff |
| Crash reporting (Sentry/Crashlytics) | Free tier | — |

---

## 2. Implementation Roadmap (6 launch phases + Phases 7–8)

1. **Phase 1 — Foundation & ERP Sync (Weeks 1–3):** ERP DB audit, queue driver confirmed on production, `Sanctum` `/api/v1/` student & parent auth (reusing `StudentPortalController` lookup) + 1-device lock, seed missing roles (`principal`, `management`, `hod`, `placement-officer`, `alumni`), replace hard-coded 75% attendance checks with one setting, Cloudflare R2 setup (`flysystem-aws-s3-v3`), `/api/v1/app-config`, React + Capacitor shell, push notification foundation (FCM sender, device tokens, in-app inbox — [09](./09-push-notifications.md)).
2. **Phase 2 — Core Student Operations (Weeks 4–6):** Student profile, QR Digital ID, Documents Vault (R2), Attendance (configurable threshold), Fee dashboard & receipts, Parent view (with sibling switcher), WhatsApp + FCM integration.
3. **Phase 3 — Academics, Daily Updates & Mentoring (Weeks 7–9):** Course syllabus, Faculty Daily Updates feed, Faculty directory, Mentoring slot booking & feedback, OJT/Industrial Training logbook.
4. **Phase 4 — Placements & AI ATS Resume Builder (Weeks 10–11):** Extend existing Placement Portal + `students.placement_*` fields, 10–15 ATS Blade templates + OpenRouter AI bullet polishing, Placement Readiness Score, India/Abroad jobs & internships, Offer tracking.
5. **Phase 5 — Encrypted Learning Centre (Weeks 12–14):** AES-128 HLS video player, Audio course player, AES-256 in-memory Textbook reader, `FLAG_SECURE` + moving watermark, Udemy progress & sequential lock, Admin manual unlock, Auto Certificates (`CertificateTemplate`).
6. **Phase 6 — Alumni, Analytics & Play Store Launch (Weeks 15–16):** Alumni directory & achievements, Management analytics, Play Store account-deletion flow, Data Safety form, closed testing track & staged release.

7. **Phase 7 — AI Interview Coach & Subject Quizzes (after launch, ~3 weeks):** Whisper transcripts added to the content pipeline (backfill existing lessons), question-bank generation job + faculty approval screen, quizzes from watched lessons, text mock interviews with rubric scoring, Practice score in the Readiness gauge, faculty weak-topics view. Starts after the Play Store launch and contingency weeks (around weeks 19–21). See [03 Module 11](./03-features-and-enhancements.md#module-11-ai-interview-coach--subject-quizzes).
8. **Phase 8 — Telugu Subtitles & Dubbed Audio (~2 weeks, after Phase 7):** translation job with glossary, faculty translation review screen, Telugu WebVTT subtitles on all transcribed lessons, Demucs + text-to-speech + `ffmpeg` dubbing script, multi-audio HLS packaging, player language switch, dubbed audio for a 3–5 course pilot, usage tracking. See [03 Module 12](./03-features-and-enhancements.md#module-12-telugu-subtitles--dubbed-audio).

**Staff app track:** runs in parallel with Phases 1–6 on its own schedule (S-A to S-F, ~26 weeks with contingency) with a second frontend developer. See [07 §5](./07-staff-app.md#5-roadmap-staff-track). Phase S-B (faculty attendance and daily updates) must be ready before student Phase 3, because students only see daily updates once faculty can post them.

**Phase exit criteria (every phase):** feature tests pass with ≥ 80% coverage on new code, a staging deploy is done, and the device checklist passes for the screens shipped in that phase (see [06](./06-quality-compliance-and-risks.md#1-testing-strategy)). The 16 weeks has **no buffer**. Plan for **+2 weeks contingency** (weeks 17–18) for Play Store review and WhatsApp template delays.

---

## 3. Management Decisions Required Before Kickoff

Confirm these 9 items with UVCHM management (#7 and #8 can wait until Phases 7 and 8):
1. **Student Login Method:** Keep the existing portal method (Enrollment Number + registered mobile, no password/OTP), add a WhatsApp OTP on top, or switch to Student ID + Password? (Note: the current portal also accepts the father's mobile, so a parent can log in as the student today.)
2. **Parent Access:** Separate parent login via mobile OTP, or shared view? (Recommend: Separate OTP login against `parent_contacts` with sibling switcher.)
3. **Learning Centre Pricing:** One-time course purchase, annual subscription (e.g., ₹30,000), or bundle-wise?
4. **Faculty Mentoring:** Free for enrolled students, or paid sessions?
5. **Alumni Registration:** Auto-approved for ERP graduates, or manual Admin approval?
6. **WhatsApp Provider:** Keep the existing Meta WhatsApp Cloud API integration (`WhatsAppService`), or migrate to Watxio? (Migration adds a vendor plan and rework of existing payment-reminder sends.)
7. **AI Interview Budget (Phase 7 only):** Approve a monthly paid-model cap for live interviews (recommend ₹1,000/mo) and the per-student limit (recommend 4 interviews/month)? Without it, interviews run on free models and will often be unavailable.
8. **Telugu Voice (Phase 8 only):** Stock Telugu AI voice (recommended to start, no consent needed), faculty voice clone (needs each faculty member's written, withdrawable consent), or a human voice artist for flagship courses? Also: who on the faculty owns Telugu script review?
9. **Staff App:** *(Decided: Expo app like Ridhzo, distributed as an APK, not on Google Play, so call logs and recordings can be read.)* (a) Approve the staff notice on call-log and recording capture, add the "calls may be recorded" line to the admission form, agree recording retention (recommend 6 months) and who gets `listen call recordings`, and decide whether staff phones are college-owned or personal (personal phones: work-SIM-only sync is required). Call-log retention: course + 1 year? (b) Require OTP at login for finance, HR, user, permission and settings roles? (Recommend: yes.) (c) Agree the web-only list (backup download/restore, API tokens, webhook secrets). (d) Budget for a second frontend developer so the staff track runs in parallel.

### Pre-Launch Task (not a decision)
* Submit Meta WhatsApp templates for approval at least 2 weeks before Phase 2 launch (required with either provider).

### Decided
* **Online learners (non-students):** Option A. Admin creates a learner account after offline/UPI payment, and learners get Learning Centre access only. Built in **Phase 5**: `learners` table, learner OTP login, public catalog page, admin create-and-unlock screen, online certificate template. Still open: learner pricing vs student pricing, certificate wording, GST invoicing, and a check of Google Play billing rules before launch.
