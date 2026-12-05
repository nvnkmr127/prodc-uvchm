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
* **Enhancement — Telugu Subtitles & Dubbed Audio:** One English video, with Telugu subtitles and a Telugu voice track the student can switch to in the player, OTT-style. Specified in [Module 12](#module-12-telugu-subtitles--dubbed-audio).
* **Auto Completion Certificate:** At 100% completion, Laravel generates a PDF using existing `CertificateTemplate` + `dompdf`, stores it in R2, adds a public QR verification link (`/verify/{code}`), and auto-adds the course to the student's Resume Builder.

### Module 7: Placement Cell, ATS Resume Builder & OJT
* **Already exists:** a staff Placement Portal (`/placement-portal`, PIN login) and `students.placement_status` / `placed_at` / `placement_designation`. Build opportunities/applications on top of these.
* **Automated ATS Resume Builder (10–15 Free Templates):**
  * Auto-fills student profile, attendance %, completed courses, certificates, and internships from ERP.
  * **OpenRouter (Free AI)** rewrites bullet points and career summary once and saves to DB.
  * Renders 10–15 clean, single-column ATS Blade templates via `dompdf` → saves PDF to R2.
* **Enhancement — Placement Readiness Score:** Home-screen % gauge combining Attendance + Fee Clearance + Completed Courses + Resume Completeness, plus a Practice score from quizzes and mock interviews once Module 11 ships.
* **Enhancement — AI Mock Interviewer:** Hospitality interview practice that also asks about the subjects the student has watched. Specified in [Module 11](#module-11-ai-interview-coach--subject-quizzes).
* **Enhancement — 6-Month Industrial Training (OJT) Logbook:** Daily/weekly hotel training logs + supervisor sign-off photo upload (R2) → auto-feeds into Placements & Resume.
* **Eligibility-Filtered Drives:** Notify only eligible students (e.g., attendance ≥ threshold, zero dues) when Indian or international hotel/cruise opportunities open.

### Module 8: Alumni Network
* Alumni directory (by batch, hotel/employer, city, country), career milestones, testimonials, and alumni mentoring/job referrals.
* **Already exists:** admin `AlumniController` and `students.current_employer` / `job_title`. Extend these instead of creating a separate alumni profile table.

### Module 9: Communication (WhatsApp + FCM)
* **WhatsApp:** Critical/parent alerts (absent, fee due, mentoring booking, placement interview, admission welcome). The ERP currently sends through the **Meta WhatsApp Cloud API** (`WhatsAppService`); switching to **Watxio** is an open management decision. Either way, requires **Meta template pre-approval 2 weeks before launch**.
* **FCM (Free Push):** Daily updates, new video/audio lessons, timetable changes, course progress nudges. Full event list, quiet hours and preferences for students, parents and staff in [09](./09-push-notifications.md).

### Module 10: Administration & Operations
* Management analytics (strength, below-threshold attendance list, fee collection, placement conversion, course unlocks, alumni map).
* **Enhancement — Uniform, Chef Kit & Breakage Tracking:** Track issued kits and lab breakage dues synced with Accounts.
* **Enhancement — Offline-First Cache:** Cache Timetable, Digital ID, Certificates, and Resumes locally on the phone for zero-network areas.
* **Play Store & Ops Essentials:** In-app *"Request Account Deletion"* flow (Google Play requirement) + `/api/v1/app-config` force-update/maintenance endpoint.

### Module 11: AI Interview Coach & Subject Quizzes
Students practise on what they have actually watched. Built in **Phase 7**, after the Learning Centre (Phase 5) and Placements (Phase 4) exist. See [05](./05-api-auth-and-data-model.md#3-endpoint-map-by-module) for endpoints and tables.

**Where the knowledge comes from**
* The AI cannot watch the videos, and they are encrypted anyway. Each lesson needs a **text transcript**.
* While transcoding a video with `ffmpeg`, staff also run **Whisper** (free, open-source speech-to-text) on the same PC. The transcript is uploaded with the lesson and stored **server-side only**. It is never sent to the app, because it is a text copy of paid content. (Telugu subtitles in [Module 12](#module-12-telugu-subtitles--dubbed-audio) are the one controlled exception.)
* Textbook lessons use the extracted PDF text the same way. Audio lessons get a transcript like video.

**Question bank (made once per lesson, not live per student)**
* When a transcript is saved, a queued job asks the AI for 10–15 questions per lesson: multiple-choice plus short-answer, each with a model answer, difficulty (easy/medium/hard) and topic tags.
* **Faculty approve questions before students see them.** Admin screen: approve, edit, or reject. Only approved questions are used.
* Generating once keeps AI cost near ₹0 and means quizzes still work when the AI provider is down.

**Subject quizzes**
* Questions come **only from lessons the student has watched**: `learning_progress.completed_at` set, or at least 80% of `duration_seconds` watched.
* 10 questions per quiz, mixed across recent lessons, weighted towards lessons with low past scores.
* Multiple-choice is marked instantly from the bank. Short answers are marked by the AI against the model answer, and the student sees the model answer after submitting.
* Students and online learners can both take quizzes. Results show per subject and per lesson.

**AI mock interview**
* Student picks a role (Front Office, F&B Service, Food Production, Housekeeping, Bartending, Cruise/International) and a length (10 or 20 minutes).
* The interviewer mixes **role and HR questions** with **subject questions drawn from the student's watched lessons and approved question bank**. It asks follow-ups based on each answer.
* The AI's live answer checking is limited to the matching lesson transcripts, so it marks against what UVCHM taught, not general internet knowledge.
* At the end, each answer is scored against a fixed rubric: **subject accuracy, clarity, professionalism/communication, confidence**, each 1–5, with one improvement tip per answer and an overall summary.
* **Text answers first.** Voice is a later upgrade using the phone's built-in speech-to-text (free) before any paid voice AI.
* College students only (not online learners). Limit: **4 interviews per student per month** to keep AI cost inside the cap.

**Where results go**
* Quiz and interview scores feed the **Placement Readiness Score** (Module 7) as a new "Practice" component.
* Faculty see a batch view: weakest topics across the class, so they can revise those in class.
* Placement officers see each student's latest interview summary when shortlisting.

### Module 12: Telugu Subtitles & Dubbed Audio
Faculty record each lesson once in English. Students choose **English or Telugu audio** and **Telugu subtitles on/off** in the player, the way OTT apps offer audio languages. Built in **Phase 8**, reusing the Whisper transcripts from Phase 7.

**How it works (one video, extra tracks)**
* The video is **not** duplicated. Telugu is added as an extra **audio track** and a **subtitle track** inside the same HLS package (`#EXT-X-MEDIA` renditions). A Telugu audio track adds only ~30–60 MB per hour of video.
* The same AES-128 encryption covers the Telugu audio. Android's player (Media3/ExoPlayer) and hls.js both support switching audio tracks.
* The app remembers the student's language choice on the phone and opens every lesson in that language.
* **No lip-sync.** AI lip-sync is costly and unreliable on side-on cooking shots and long lectures. Matching speech to on-screen actions is enough for teaching videos.

**Dubbing pipeline (on the transcoding PC, extends the [content pipeline](./06-quality-compliance-and-risks.md#4-operations))**
1. **Transcript:** Whisper English transcript with timestamps (already made in Phase 7).
2. **Translate:** AI translates each timed segment into Telugu. A glossary keeps hospitality terms in English (`mise en place`, `check-in`, `FIFO`, dish names), the way students actually speak in class.
3. **Faculty check:** a Telugu-speaking faculty member reviews and edits the script in an admin screen (~30–45 min per hour of video). **Nothing is published until it is approved.**
4. **Subtitles:** the approved script becomes a Telugu WebVTT subtitle track. This step alone can ship first.
5. **Separate voice from background:** Demucs (free, open-source) removes the English voice and keeps kitchen sounds and music.
6. **Telugu voice:** text-to-speech for each segment. Telugu usually runs longer than English, so translations are kept short and speech is sped up slightly (up to ~1.15×) to fit each segment's time slot.
7. **Combine:** `ffmpeg` mixes the Telugu voice over the background, packages it as an encrypted HLS audio track, and uploads it next to the video on R2.
8. **Listen check:** faculty spot-check the dubbed lesson (~15–30 min per hour of video) before publishing.

**Voice options (Management Decision #8)**
* **Stock Telugu AI voice** (Google Cloud, Azure, or Sarvam AI; or the free AI4Bharat open-source voices): cheapest, no consent needed. Recommended to start.
* **Faculty voice clone:** students hear their own teacher in Telugu. Needs the faculty member's **written consent**, which they can withdraw, and a provider that supports Telugu cloning.
* **Human voice artist:** best quality, highest cost. Only for flagship courses.

**Rollout**
1. Telugu subtitles on all lessons that already have transcripts.
2. Telugu audio for the **3–5 most-watched courses** as a pilot.
3. Track how often students pick Telugu audio. If it is well used, dubbing becomes a standard pipeline step for new videos.
