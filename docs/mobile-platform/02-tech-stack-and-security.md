# 02. Tech Stack, Hosting & Content Security

## 1. Locked-In Technology Stack

| Layer | Choice | Notes |
| :--- | :--- | :--- |
| **Web / Portal UI** | **React.js + TypeScript + Tailwind CSS** | React Router, TanStack Query, Axios, React Hook Form + Zod |
| **Staff App** | **Expo (React Native) Android app** in the same repository (`apps/staff`), sharing the API client and Zod schemas with the student app | Faculty + all admin roles; full rebuild of every web admin service; distributed as an APK (not Play); call logs, caller ID and call recordings via the native module copied from the Ridhzo app — see [07](./07-staff-app.md) |
| **Android App** | **Capacitor (wrapping the React app)** | Compiles the same React codebase into an Android `.aab`/`.apk` for Play Store with native `FLAG_SECURE` & offline cache |
| **Backend & Admin** | **Existing Laravel 11 on cPanel** | `Sanctum` token auth, `/api/v1/` REST JSON, `dompdf`, queue currently configured as **Redis + Horizon** (`QUEUE_CONNECTION=redis`); fall back to `database` queue + cPanel Cron only if production has no Redis |
| **Storage & Media** | **Cloudflare R2** | Private buckets via S3-compatible Flysystem (`league/flysystem-aws-s3-v3` — **must be added to `composer.json`**, not installed today); 10 GB free, ₹0 egress |
| **AI Assistant** | **OpenRouter** — free models for one-off jobs, a low-cost paid model for live interviews | Called server-side from Laravel for ATS resume polishing, question-bank generation (once per lesson, cached) and live mock interviews (paid model under a monthly cap; free models are rate-limited and can be withdrawn) |
| **Speech-to-text** | **Whisper** (open-source, run on the transcoding PC) | Makes lesson transcripts for AI quizzes, interviews and Telugu translation; ₹0, no cloud upload of raw video |
| **Telugu Dubbing** (Phase 8) | **Demucs** (voice/background separation, open-source) + **Telugu text-to-speech** (Google Cloud / Azure / Sarvam AI, or free AI4Bharat voices) + `ffmpeg` | Runs on the transcoding PC. Output is an extra encrypted HLS audio track and a WebVTT subtitle track per lesson; the video itself is not duplicated |
| **WhatsApp** | **Meta WhatsApp Cloud API (current)** or **Watxio (proposed)** | The ERP already sends WhatsApp via `app/Services/WhatsAppService.php` → `graph.facebook.com`. Moving to Watxio is a provider migration, not a reuse — see Management Decision #6 in [04](./04-budget-roadmap-and-decisions.md#3-management-decisions-required-before-kickoff). Delivery logging reuses `Attendance/NotificationLog` / `PaymentReminderLog` |
| **Push Notifications** | **Firebase Cloud Messaging (FCM HTTP v1)** | Free push for both apps; Laravel sender ported from Ridhzo (no Firebase SDK), `@capacitor/push-notifications` in the student app, `expo-notifications` in the staff app — see [09](./09-push-notifications.md) |
| **Payments** | **None (Offline / Manual Unlock)** | No Razorpay/IAP; Admin unlocks paid courses in Laravel after counter/UPI-QR confirmation |

---

## 2. Hosting Decision: Stay on cPanel
For **200–300 students**, **stay on existing cPanel hosting** (do not migrate to a VPS yet).
* **Requirements to verify on cPanel:**
  1. PHP `8.2+` enabled.
  2. **Queue driver:** the codebase is configured for `QUEUE_CONNECTION=redis` with `laravel/horizon` + `predis`. Confirm whether production actually runs Redis and a persistent Horizon worker. If yes, keep it. If the host is plain shared cPanel with no Redis/Supervisor, switch to `QUEUE_CONNECTION=database` and run `php artisan queue:work --stop-when-empty` from cron. Either way, cPanel Cron `* * * * * php artisan schedule:run` is required for WhatsApp, FCM, and attendance alerts.
  3. Outbound HTTPS allowed to Cloudflare R2, OpenRouter, the WhatsApp provider (Meta Graph API today, Watxio if adopted), and FCM.
* **When to move to a VPS (~₹600–₹1,000/mo):** Only if cPanel lacks PHP 8.2+, blocks cron/outbound APIs, cannot run the queue reliably, or student count exceeds ~1,500 active users.

---

## 3. Content Security & Anti-Piracy Architecture

> **Why not a plain React PWA or YouTube Unlisted?**  
> Browsers (Chrome/Safari) cannot block screenshots or screen recording, and YouTube Unlisted links can be extracted/shared. Wrapping React in **Capacitor (Android)** + hosting encrypted media on **Cloudflare R2** solves both at near-₹0/mo cost.

| Threat / Requirement | Implementation |
| :--- | :--- |
| **No Screenshots / Screen Recording** | Enable Android `FLAG_SECURE` (`capacitor-privacy-screen` or native `WindowManager.LayoutParams.FLAG_SECURE`) on all video, audio, and textbook screens. Blocks screenshots, screen recorders, and recent-app thumbnails. |
| **Deter External Camera Recording** | Render a subtle moving watermark overlay (Student Name + ERP ID + Phone) over video players and textbook pages. |
| **Encrypted Video (No Sharing)** | Transcode videos locally on a PC/laptop (not on cPanel) using `ffmpeg` into **AES-128 encrypted HLS** (`.m3u8` + `.ts` segments) → upload to private **Cloudflare R2**. Laravel serves the AES key **only** to authenticated, enrolled students. |
| **Encrypted Textbooks (No PDF Download/Share)** | Store **AES-256 encrypted PDFs** on private **Cloudflare R2**. App fetches via 60-second signed URL → decrypts **in-memory** → renders in a custom in-app viewer with **no Save, Share, Export, or Print buttons**. Never write unencrypted PDFs to `Downloads/`. **Key handling:** each textbook has its own key, stored server-side only. Laravel returns it per request, over TLS, only to a token that is enrolled **and** on the active device. Keys are never bundled in the APK or cached on disk. |
| **Audio Courses** | Store `.aac`/`.mp3` (or encrypted HLS audio) on **Cloudflare R2**. Stream via native background-audio plugin with lock-screen controls, `1x–2x` speed, and progress sync. |
| **Lesson Transcripts** | Used only by Laravel to make questions and check interview answers. Stored in the database, **never returned by any API or cached in the app**, because a transcript is a text copy of paid content. |
| **Telugu Subtitles** | Subtitles are a text copy of the lesson, so they are the one place lesson text reaches the app. Served only through `playback` as **60-second signed WebVTT URLs** to enrolled, active-device tokens; the app holds them in memory and never saves them to disk. Accepted risk: an enrolled user could capture the text. |
| **Telugu Audio Tracks** | Packaged as HLS audio renditions under the **same AES-128 key** as the video, so they get the same key server and device checks. |
| **Prevent Account Sharing** | **1-Device Session Lock:** On login, Sanctum revokes previous mobile tokens for that student (or requires Admin device-reset) so ₹30,000 course accounts cannot be shared across phones. |
| **Device Reset Policy** | Student self-service: **1 device change per 30 days** (old token revoked automatically). Further changes need an Admin reset from an ERP screen, logged via `spatie/laravel-activitylog` with reason. Web portal sessions are separate and **cannot** play paid learning content. |

### Known Limitations (state these to management before pricing courses)
These controls **deter casual sharing**. They are not studio-grade DRM (Widevine L1).

| Gap | Why | Mitigation |
| :--- | :--- | :--- |
| Rooted / modified phones can bypass `FLAG_SECURE` | The OS flag is enforced by Android itself, and root removes it | Play Integrity API check before playing content; refuse to play on failed devices |
| AES-128 HLS key can be extracted by a determined, enrolled user | Standard HLS sends the key to the player | Short-lived key URLs bound to the token + device; per-user moving watermark makes leaks traceable |
| Phone-camera recording of the screen | Can't be blocked by any software | Visible watermark with Name + ERP ID + Phone |
| Web portal (React in browser) | Browsers can't block screenshots | Paid content is **Android-app only**; web shows free/preview content |

Upgrade path if piracy is observed: move video to a managed DRM provider (e.g., VdoCipher / Cloudflare Stream with signed URLs). This adds a per-minute cost that isn't in the current budget.

---

## 4. Cloudflare R2 Bucket Structure

```text
uvchm-private/
├── students/{student_id}/
│   ├── profile/
│   ├── documents/          # 10th, 12th, KYC scans
│   ├── resumes/            # Generated ATS PDFs
│   ├── certificates/       # Course completion PDFs
│   └── offer-letters/
├── academics/
│   ├── syllabus/
│   ├── notes/
│   └── daily-updates/
├── learning/
│   ├── videos/{course_id}/{lesson_id}/   # AES-128 .m3u8 + .ts (+ audio_te/, subs_te.vtt from Phase 8)
│   ├── audio/{course_id}/{lesson_id}/
│   ├── textbooks/{course_id}/            # AES-256 encrypted PDFs
│   └── thumbnails/
├── faculty/{faculty_id}/
├── alumni/{alumni_id}/
├── staff-calls/{user_id}/                # call recordings matched to ERP calls; deleted after 6 months
└── backups/                              # spatie/laravel-backup daily DB dumps
```
